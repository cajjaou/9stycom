<?php
declare(strict_types=1);

function push_b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function push_b64url_decode(string $data): string
{
    $pad = strlen($data) % 4;
    if ($pad) {
        $data .= str_repeat('=', 4 - $pad);
    }
    return base64_decode(strtr($data, '-_', '+/')) ?: '';
}

function push_get_vapid_keys(PDO $pdo): ?array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('vapid_public_key_b64', 'vapid_private_key_pem')");
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['setting_key']] = $row['setting_value'];
        }
        if (!empty($map['vapid_public_key_b64']) && !empty($map['vapid_private_key_pem'])) {
            $cached = [
                'public' => $map['vapid_public_key_b64'],
                'private_pem' => $map['vapid_private_key_pem'],
            ];
            return $cached;
        }

        $res = @openssl_pkey_new([
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);
        if (!$res) {
            return null;
        }
        $details = openssl_pkey_get_details($res);
        $pem = '';
        if (!openssl_pkey_export($res, $pem) || empty($details['ec']['x']) || empty($details['ec']['y'])) {
            return null;
        }
        $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
        $pubRaw = "\x04" . $x . $y;
        $pubB64 = push_b64url_encode($pubRaw);

        $ins = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $ins->execute(['vapid_public_key_b64', $pubB64]);
        $ins->execute(['vapid_private_key_pem', $pem]);

        $cached = ['public' => $pubB64, 'private_pem' => $pem];
        return $cached;
    } catch (Throwable $e) {
        error_log('[push-vapid] ' . $e->getMessage());
        return null;
    }
}

function push_der_to_raw_ecdsa(string $der): string
{
    $offset = 0;
    if (ord($der[$offset] ?? '') !== 0x30) {
        return '';
    }
    $offset += 2;
    if (ord($der[$offset] ?? '') === 0x81) {
        $offset++;
    }
    if (ord($der[$offset] ?? '') !== 0x02) {
        return '';
    }
    $rLen = ord($der[$offset + 1] ?? '');
    $r = substr($der, $offset + 2, $rLen);
    $offset += 2 + $rLen;
    if (ord($der[$offset] ?? '') !== 0x02) {
        return '';
    }
    $sLen = ord($der[$offset + 1] ?? '');
    $s = substr($der, $offset + 2, $sLen);
    $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
    return substr($r, -32) . substr($s, -32);
}

function push_create_vapid_jwt(string $audience, string $subject, string $privatePem): string
{
    $header = push_b64url_encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']) ?: '{}');
    $claims = push_b64url_encode(json_encode([
        'aud' => $audience,
        'exp' => time() + 43200,
        'sub' => $subject,
    ]) ?: '{}');
    $signingInput = $header . '.' . $claims;
    $sig = '';
    if (!openssl_sign($signingInput, $sig, $privatePem, OPENSSL_ALGO_SHA256)) {
        return '';
    }
    $rawSig = push_der_to_raw_ecdsa($sig);
    return $rawSig !== '' ? ($signingInput . '.' . push_b64url_encode($rawSig)) : '';
}

function push_ec_public_to_pem(string $rawKey): string
{
    // ASN.1 SubjectPublicKeyInfo header for P-256 uncompressed EC point (65 bytes)
    $derHeader = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200');
    $der = $derHeader . $rawKey;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function push_encrypt_payload(string $payload, string $userPublicB64, string $userAuthB64): ?array
{
    $userPublic = push_b64url_decode($userPublicB64);
    $userAuth = push_b64url_decode($userAuthB64);
    if (strlen($userPublic) !== 65 || strlen($userAuth) !== 16) {
        return null;
    }

    $localKey = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$localKey) {
        return null;
    }
    $details = openssl_pkey_get_details($localKey);
    if (empty($details['ec']['x']) || empty($details['ec']['y'])) {
        return null;
    }
    $localPublic = "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

    $peerPem = push_ec_public_to_pem($userPublic);
    $peerKey = openssl_pkey_get_public($peerPem);
    if (!$peerKey) {
        return null;
    }
    $sharedSecret = @openssl_pkey_derive($peerKey, $localKey, 32);
    if ($sharedSecret === false || strlen($sharedSecret) !== 32) {
        return null;
    }

    $salt = random_bytes(16);
    $ikmInfo = "WebPush: info\x00" . $userPublic . $localPublic;
    $ikm = hash_hkdf('sha256', $sharedSecret, 32, $ikmInfo, $userAuth);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

    $padded = $payload . "\x02";
    $tag = '';
    $ciphertext = openssl_encrypt($padded, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($ciphertext === false) {
        return null;
    }

    $rs = pack('N', 4096);
    $idLen = chr(strlen($localPublic));
    $body = $salt . $rs . $idLen . $localPublic . $ciphertext . $tag;
    return ['body' => $body];
}

function push_notify_new_post(PDO $pdo, array $post): int
{
    try {
        $vapid = push_get_vapid_keys($pdo);
        if (!$vapid) {
            return 0;
        }
        $subs = $pdo->query("SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE is_active = 1 LIMIT 500")->fetchAll();
        if (!$subs) {
            return 0;
        }

        $title = trim((string) ($post['title'] ?? 'خبر جديد على 9sty'));
        $slug = trim((string) ($post['slug'] ?? ''));
        $url = $slug !== '' ? ('https://9sty.com/' . ltrim($slug, '/')) : 'https://9sty.com/';
        $icon = !empty($post['image']) ? (str_starts_with((string) $post['image'], 'http') ? $post['image'] : ('https://cdn.9sty.com/uploads/' . ltrim((string) $post['image'], '/'))) : 'https://cdn.9sty.com/uploads/logo_akhbaralmghrib.svg';

        $payload = json_encode([
            'title' => 'خبر جديد — أخبار المغرب',
            'body' => $title,
            'icon' => $icon,
            'url' => $url,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $sent = 0;
        $mh = curl_multi_init();
        $handles = [];

        foreach ($subs as $sub) {
            $enc = push_encrypt_payload($payload, (string) $sub['p256dh'], (string) $sub['auth']);
            if (!$enc) {
                continue;
            }
            $parts = parse_url((string) $sub['endpoint']);
            if (empty($parts['scheme']) || empty($parts['host'])) {
                continue;
            }
            $aud = $parts['scheme'] . '://' . $parts['host'] . (!empty($parts['port']) ? ':' . $parts['port'] : '');
            $jwt = push_create_vapid_jwt($aud, 'mailto:contact@9sty.com', $vapid['private_pem']);
            if ($jwt === '') {
                continue;
            }

            $ch = curl_init((string) $sub['endpoint']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $enc['body'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/octet-stream',
                    'Content-Encoding: aes128gcm',
                    'TTL: 86400',
                    'Authorization: vapid t=' . $jwt . ', k=' . $vapid['public'],
                ],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[(int) $sub['id']] = $ch;
        }

        if ($handles) {
            do {
                $status = curl_multi_exec($mh, $active);
                if ($active) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($active && $status === CURLM_OK);

            $deactivate = $pdo->prepare("UPDATE push_subscriptions SET is_active = 0 WHERE id = ?");
            foreach ($handles as $subId => $ch) {
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($code >= 200 && $code < 300) {
                    $sent++;
                } elseif ($code === 404 || $code === 410) {
                    $deactivate->execute([$subId]);
                }
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }
        }
        curl_multi_close($mh);
        return $sent;
    } catch (Throwable $e) {
        error_log('[push-notify] ' . $e->getMessage());
        return 0;
    }
}
