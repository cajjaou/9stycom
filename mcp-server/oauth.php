<?php
/**
 * mcp/oauth.php — OAuth 2.0 Discovery, Dynamic Client Registration (RFC 7591),
 * PKCE (S256) Authorization Consent Screen, and Token Endpoint for 9sty MCP Server.
 */

declare(strict_types=1);

require_once __DIR__ . '/common.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, Accept');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$endpoint = strtolower(trim((string) ($_GET['endpoint'] ?? '')));
$pdo = get_db();
mcp_ensure_schema($pdo);
$baseUrl = mcp_base_url();

function oauth_json(int $status, array $payload): void
{
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function oauth_append_query(string $url, array $params): string
{
    $sep = str_contains($url, '?') ? '&' : '?';
    return $url . $sep . http_build_query($params);
}

// ==================== 1) RFC 9728 PROTECTED RESOURCE METADATA ====================
if ($endpoint === 'protected_resource') {
    oauth_json(200, [
        'resource'                 => $baseUrl . '/mcp',
        'authorization_servers'    => [$baseUrl],
        'scopes_supported'         => mcp_all_scope_keys(),
        'bearer_methods_supported' => ['header'],
        'resource_name'            => '9sty.com News & SEO MCP Server',
    ]);
}

// ==================== 2) RFC 8414 AUTHORIZATION SERVER METADATA ====================
if ($endpoint === 'auth_server') {
    oauth_json(200, [
        'issuer'                                => $baseUrl,
        'authorization_endpoint'                => $baseUrl . '/mcp/authorize',
        'token_endpoint'                        => $baseUrl . '/mcp/token',
        'registration_endpoint'                 => $baseUrl . '/mcp/register',
        'scopes_supported'                      => mcp_all_scope_keys(),
        'response_types_supported'              => ['code'],
        'response_modes_supported'              => ['query'],
        'grant_types_supported'                 => ['authorization_code', 'refresh_token'],
        'code_challenge_methods_supported'      => ['S256'],
        'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
    ]);
}

// ==================== 3) RFC 7591 DYNAMIC CLIENT REGISTRATION ====================
if ($endpoint === 'register') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        oauth_json(405, ['error' => 'invalid_request', 'error_description' => 'POST required.']);
    }

    $raw = file_get_contents('php://input');
    $body = json_decode((string) $raw, true);
    if (!is_array($body)) {
        oauth_json(400, ['error' => 'invalid_client_metadata', 'error_description' => 'Invalid JSON payload.']);
    }

    $redirectUris = $body['redirect_uris'] ?? [];
    if (!is_array($redirectUris) || empty($redirectUris)) {
        oauth_json(400, ['error' => 'invalid_redirect_uri', 'error_description' => 'redirect_uris must be a non-empty array.']);
    }

    $cleanUris = [];
    foreach ($redirectUris as $u) {
        $u = trim((string) $u);
        if ($u === '' || !preg_match('#^[a-zA-Z][a-zA-Z0-9+.-]*://#', $u)) {
            oauth_json(400, ['error' => 'invalid_redirect_uri', 'error_description' => 'Invalid redirect_uri: ' . $u]);
        }
        $cleanUris[] = $u;
    }

    $clientName = trim((string) ($body['client_name'] ?? 'AI MCP Client'));
    if ($clientName === '') {
        $clientName = 'AI MCP Client';
    }
    $clientName = mb_substr($clientName, 0, 140);

    $authMethod = (string) ($body['token_endpoint_auth_method'] ?? 'none');
    if (!in_array($authMethod, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
        $authMethod = 'none';
    }

    $clientId = 'mcp_cli_' . bin2hex(random_bytes(12));
    $clientSecret = null;
    $clientSecretHash = null;
    if ($authMethod !== 'none') {
        $clientSecret = 'mcp_sec_' . bin2hex(random_bytes(24));
        $clientSecretHash = hash('sha256', $clientSecret);
    }

    $stmt = $pdo->prepare("
        INSERT INTO mcp_oauth_clients (client_id, client_secret_hash, client_name, redirect_uris, grant_types, token_endpoint_auth_method)
        VALUES (?, ?, ?, ?, 'authorization_code refresh_token', ?)
    ");
    $stmt->execute([
        $clientId,
        $clientSecretHash,
        $clientName,
        json_encode($cleanUris, JSON_UNESCAPED_SLASHES),
        $authMethod,
    ]);

    $resp = [
        'client_id'                  => $clientId,
        'client_name'                => $clientName,
        'redirect_uris'              => $cleanUris,
        'grant_types'                => ['authorization_code', 'refresh_token'],
        'response_types'             => ['code'],
        'token_endpoint_auth_method' => $authMethod,
        'client_id_issued_at'        => time(),
    ];
    if ($clientSecret !== null) {
        $resp['client_secret'] = $clientSecret;
        $resp['client_secret_expires_at'] = 0;
    }
    oauth_json(201, $resp);
}

// ==================== 4) OAUTH TOKEN ENDPOINT ====================
if ($endpoint === 'token') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        oauth_json(405, ['error' => 'invalid_request', 'error_description' => 'POST required.']);
    }

    $raw = file_get_contents('php://input');
    $jsonBody = json_decode((string) $raw, true);
    $params = is_array($jsonBody) ? $jsonBody : $_POST;

    // Extract client credentials from Basic Auth or body
    $clientId = trim((string) ($params['client_id'] ?? ''));
    $clientSecret = trim((string) ($params['client_secret'] ?? ''));
    $authHdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^\s*Basic\s+(.+)\s*$/i', (string) $authHdr, $m)) {
        $decoded = base64_decode($m[1], true);
        if ($decoded !== false && str_contains($decoded, ':')) {
            [$bId, $bSec] = explode(':', $decoded, 2);
            if ($clientId === '') {
                $clientId = urldecode($bId);
            }
            if ($clientSecret === '') {
                $clientSecret = urldecode($bSec);
            }
        }
    }

    $grantType = trim((string) ($params['grant_type'] ?? ''));

    if ($grantType === 'authorization_code') {
        $code = trim((string) ($params['code'] ?? ''));
        $redirectUri = trim((string) ($params['redirect_uri'] ?? ''));
        $codeVerifier = trim((string) ($params['code_verifier'] ?? ''));

        if ($code === '' || $clientId === '') {
            oauth_json(400, ['error' => 'invalid_request', 'error_description' => 'code and client_id are required.']);
        }

        // Verify client
        $cStmt = $pdo->prepare("SELECT * FROM mcp_oauth_clients WHERE client_id = ? LIMIT 1");
        $cStmt->execute([$clientId]);
        $client = $cStmt->fetch();
        if (!$client) {
            oauth_json(401, ['error' => 'invalid_client', 'error_description' => 'Unknown client_id.']);
        }
        if ($client['token_endpoint_auth_method'] !== 'none' && $client['client_secret_hash'] !== null) {
            if ($clientSecret === '' || !hash_equals((string) $client['client_secret_hash'], hash('sha256', $clientSecret))) {
                oauth_json(401, ['error' => 'invalid_client', 'error_description' => 'Invalid client_secret.']);
            }
        }

        // Verify authorization code
        $codeHash = hash('sha256', $code);
        $codeStmt = $pdo->prepare("SELECT * FROM mcp_oauth_codes WHERE code_hash = ? LIMIT 1");
        $codeStmt->execute([$codeHash]);
        $codeRow = $codeStmt->fetch();

        if (!$codeRow || $codeRow['used_at'] !== null || strtotime((string) $codeRow['expires_at']) <= time()) {
            oauth_json(400, ['error' => 'invalid_grant', 'error_description' => 'Authorization code is invalid or expired.']);
        }
        if (!hash_equals((string) $codeRow['client_id'], $clientId)) {
            oauth_json(400, ['error' => 'invalid_grant', 'error_description' => 'client_id mismatch.']);
        }
        if ($redirectUri !== '' && !hash_equals((string) $codeRow['redirect_uri'], $redirectUri)) {
            oauth_json(400, ['error' => 'invalid_grant', 'error_description' => 'redirect_uri mismatch.']);
        }

        // Verify PKCE S256
        if (!empty($codeRow['code_challenge'])) {
            if ($codeVerifier === '') {
                oauth_json(400, ['error' => 'invalid_grant', 'error_description' => 'code_verifier is required.']);
            }
            $method = strtoupper((string) ($codeRow['code_challenge_method'] ?? 'S256'));
            $expected = $method === 'S256'
                ? rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=')
                : $codeVerifier;
            if (!hash_equals((string) $codeRow['code_challenge'], $expected)) {
                oauth_json(400, ['error' => 'invalid_grant', 'error_description' => 'PKCE verification failed.']);
            }
        }

        $pdo->prepare("UPDATE mcp_oauth_codes SET used_at = NOW() WHERE id = ?")->execute([(int) $codeRow['id']]);

        $accessToken = 'mcp_at_' . bin2hex(random_bytes(24));
        $refreshToken = 'mcp_rt_' . bin2hex(random_bytes(24));
        $ttl = 86400 * 30; // 30 days
        $rtTtl = 86400 * 90; // 90 days

        $ins = $pdo->prepare("
            INSERT INTO mcp_oauth_tokens (token_hash, refresh_hash, client_id, client_name, user_id, scopes, expires_at, refresh_expires_at)
            VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), DATE_ADD(NOW(), INTERVAL ? SECOND))
        ");
        $ins->execute([
            hash('sha256', $accessToken),
            hash('sha256', $refreshToken),
            $clientId,
            (string) $client['client_name'],
            (int) $codeRow['user_id'],
            (string) $codeRow['scopes'],
            $ttl,
            $rtTtl,
        ]);

        oauth_json(200, [
            'access_token'  => $accessToken,
            'token_type'    => 'Bearer',
            'expires_in'    => $ttl,
            'refresh_token' => $refreshToken,
            'scope'         => (string) $codeRow['scopes'],
        ]);
    } elseif ($grantType === 'refresh_token') {
        $rt = trim((string) ($params['refresh_token'] ?? ''));
        if ($rt === '') {
            oauth_json(400, ['error' => 'invalid_request', 'error_description' => 'refresh_token is required.']);
        }
        $rtHash = hash('sha256', $rt);
        $stmt = $pdo->prepare("SELECT * FROM mcp_oauth_tokens WHERE refresh_hash = ? AND revoked_at IS NULL LIMIT 1");
        $stmt->execute([$rtHash]);
        $row = $stmt->fetch();
        if (!$row || ($row['refresh_expires_at'] !== null && strtotime((string) $row['refresh_expires_at']) <= time())) {
            oauth_json(400, ['error' => 'invalid_grant', 'error_description' => 'Invalid or expired refresh_token.']);
        }
        if ($clientId !== '' && !hash_equals((string) $row['client_id'], $clientId)) {
            oauth_json(400, ['error' => 'invalid_grant', 'error_description' => 'client_id mismatch.']);
        }

        $newAccess = 'mcp_at_' . bin2hex(random_bytes(24));
        $newRefresh = 'mcp_rt_' . bin2hex(random_bytes(24));
        $ttl = 86400 * 30;
        $rtTtl = 86400 * 90;

        $pdo->prepare("
            UPDATE mcp_oauth_tokens
            SET token_hash = ?, refresh_hash = ?, expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND), refresh_expires_at = DATE_ADD(NOW(), INTERVAL ? SECOND), last_used_at = NOW()
            WHERE id = ?
        ")->execute([hash('sha256', $newAccess), hash('sha256', $newRefresh), $ttl, $rtTtl, (int) $row['id']]);

        oauth_json(200, [
            'access_token'  => $newAccess,
            'token_type'    => 'Bearer',
            'expires_in'    => $ttl,
            'refresh_token' => $newRefresh,
            'scope'         => (string) $row['scopes'],
        ]);
    }

    oauth_json(400, ['error' => 'unsupported_grant_type', 'error_description' => 'Only authorization_code and refresh_token are supported.']);
}

// ==================== 5) OAUTH AUTHORIZATION & CONSENT SCREEN ====================
if ($endpoint === 'authorize') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'httponly' => true,
        'secure'   => $isHttps,
        'samesite' => 'Lax',
        'path'     => '/',
    ]);
    session_start();

    $req = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
    $clientId = trim((string) ($req['client_id'] ?? ''));
    $redirectUri = trim((string) ($req['redirect_uri'] ?? ''));
    $responseType = trim((string) ($req['response_type'] ?? 'code'));
    $state = (string) ($req['state'] ?? '');
    $scopeParam = trim((string) ($req['scope'] ?? ''));
    $codeChallenge = trim((string) ($req['code_challenge'] ?? ''));
    $codeChallengeMethod = trim((string) ($req['code_challenge_method'] ?? 'S256'));

    $client = null;
    if ($clientId !== '') {
        $st = $pdo->prepare("SELECT * FROM mcp_oauth_clients WHERE client_id = ? LIMIT 1");
        $st->execute([$clientId]);
        $client = $st->fetch();
    }

    $renderError = function (string $title, string $msg): void {
        http_response_code(400);
        header('Content-Type: text/html; charset=utf-8');
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $m = htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
        echo "<!DOCTYPE html><html lang='ar' dir='rtl'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>{$t}</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f0f7fa;font-family:Cairo,sans-serif;color:#1c3452;padding:20px}.card{max-width:460px;background:#fff;border:1px solid #dcebf2;border-radius:16px;padding:28px;text-align:center;box-shadow:0 12px 30px rgba(28,52,82,.08)}h1{font-size:19px;margin:0 0 10px;color:#dc2626}p{font-size:14px;color:#556b86;line-height:1.7}</style></head><body><div class='card'><h1>{$t}</h1><p>{$m}</p></div></body></html>";
        exit;
    };

    if (!$client) {
        $renderError('طلب تفويض غير صالح', 'معرف التطبيق (client_id) غير مسجل أو غير موجود.');
    }

    $registeredUris = json_decode((string) $client['redirect_uris'], true);
    if (!is_array($registeredUris) || $redirectUri === '' || !in_array($redirectUri, $registeredUris, true)) {
        $renderError('رابط إعادة التوجيه غير مطابق', 'redirect_uri المطلوب غير مطابق للروابط المسجلة لهذا التطبيق.');
    }
    if ($responseType !== 'code') {
        header('Location: ' . oauth_append_query($redirectUri, ['error' => 'unsupported_response_type', 'state' => $state]));
        exit;
    }

    // Handle inline admin login if not authenticated yet
    $loginError = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['mcp_admin_login'])) {
        $userInp = trim((string) ($_POST['username'] ?? ''));
        $passInp = (string) ($_POST['password'] ?? '');
        if ($userInp === '' || $passInp === '') {
            $loginError = 'يرجى إدخال اسم المستخدم وكلمة المرور.';
        } else {
            $uStmt = $pdo->prepare("SELECT id, username, password, role FROM 9s_users WHERE username = ? OR email = ? LIMIT 1");
            $uStmt->execute([$userInp, $userInp]);
            $u = $uStmt->fetch();
            if ($u && password_verify($passInp, $u['password']) && (int) $u['role'] === 1) {
                $_SESSION['admin_logged'] = true;
                $_SESSION['admin_user_id'] = (int) $u['id'];
                $_SESSION['admin_username'] = $u['username'];
                $_SESSION['admin_role'] = 1;
                session_regenerate_id(true);
            } else {
                $loginError = 'بيانات الدخول غير صحيحة أو ليس لديك صلاحية المدير.';
            }
        }
    }

    $isAdmin = !empty($_SESSION['admin_logged']) && (int) ($_SESSION['admin_role'] ?? 0) === 1;

    // Handle Consent Submit (Approve / Deny)
    if ($isAdmin && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['mcp_consent_submit'])) {
        $csrfOk = !empty($_POST['csrf']) && !empty($_SESSION['mcp_oauth_csrf']) && hash_equals($_SESSION['mcp_oauth_csrf'], (string) $_POST['csrf']);
        if (!$csrfOk) {
            $renderError('انتهت صلاحية الجلسة', 'يرجى إعادة فتح رابط التفويض من جديد.');
        }

        if (($_POST['decision'] ?? '') !== 'approve') {
            $params = ['error' => 'access_denied', 'error_description' => 'User denied access.'];
            if ($state !== '') $params['state'] = $state;
            header('Location: ' . oauth_append_query($redirectUri, $params));
            exit;
        }

        $allKeys = mcp_all_scope_keys();
        $mode = ($_POST['access_mode'] ?? 'custom');
        if ($mode === 'full') {
            $granted = $allKeys;
        } else {
            $selected = $_POST['scopes'] ?? [];
            $granted = array_values(array_intersect($allKeys, array_map('strval', (array) $selected)));
        }

        if (empty($granted)) {
            $loginError = 'يرجى اختيار صلاحية واحدة على الأقل أو اختيار منح جميع الصلاحيات.';
        } else {
            $rawCode = 'mcp_ac_' . bin2hex(random_bytes(24));
            $codeHash = hash('sha256', $rawCode);
            $scopeStr = implode(' ', $granted);

            $ins = $pdo->prepare("
                INSERT INTO mcp_oauth_codes (code_hash, client_id, user_id, redirect_uri, scopes, code_challenge, code_challenge_method, expires_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 300 SECOND))
            ");
            $ins->execute([
                $codeHash,
                $clientId,
                (int) ($_SESSION['admin_user_id'] ?? 1),
                $redirectUri,
                $scopeStr,
                $codeChallenge !== '' ? $codeChallenge : null,
                $codeChallenge !== '' ? $codeChallengeMethod : null,
            ]);

            $redirectParams = ['code' => $rawCode];
            if ($state !== '') {
                $redirectParams['state'] = $state;
            }
            header('Location: ' . oauth_append_query($redirectUri, $redirectParams));
            exit;
        }
    }

    if (empty($_SESSION['mcp_oauth_csrf'])) {
        $_SESSION['mcp_oauth_csrf'] = bin2hex(random_bytes(16));
    }

    $catalog = mcp_scopes_catalog();
    $requestedList = array_values(array_filter(preg_split('/[\s,]+/', $scopeParam) ?: []));
    $prechecked = !empty($requestedList) ? array_values(array_intersect(array_keys($catalog), $requestedList)) : array_keys($catalog);
    if (empty($prechecked)) {
        $prechecked = array_keys($catalog);
    }

    $siteLogo = trim((string) get_setting('site_logo', 'https://cdn.9sty.com/uploads/logo_akhbaralmghrib.svg')) ?: 'https://cdn.9sty.com/uploads/logo_akhbaralmghrib.svg';
    $siteName = trim((string) get_setting('site_name', 'أخبار المغرب - 9sty.com')) ?: 'أخبار المغرب';

    header('Content-Type: text/html; charset=utf-8');
    $hiddenFields = '';
    foreach ([
        'client_id'             => $clientId,
        'redirect_uri'          => $redirectUri,
        'response_type'         => $responseType,
        'state'                 => $state,
        'scope'                 => $scopeParam,
        'code_challenge'        => $codeChallenge,
        'code_challenge_method' => $codeChallengeMethod,
    ] as $hk => $hv) {
        $hiddenFields .= '<input type="hidden" name="' . htmlspecialchars($hk, ENT_QUOTES) . '" value="' . htmlspecialchars((string) $hv, ENT_QUOTES) . '">';
    }
    ?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>تفويض اتصال الذكاء الاصطناعي (MCP) | <?= htmlspecialchars($siteName) ?></title>
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{--bg:#f0f7fa;--surface:#fff;--surface2:#f6fafd;--border:#dcebf2;--text:#1c3452;--muted:#556b86;--brand:#f1d025;--brand-grad:linear-gradient(135deg,#f7e46a 0%,#f1d025 55%,#d4b01e 100%);--danger:#dc2626;}
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;background:var(--bg);color:var(--text);font-family:'Cairo',system-ui,sans-serif;display:grid;place-items:center;padding:24px 14px;}
    .auth-card{width:100%;max-width:560px;background:var(--surface);border:1px solid var(--border);border-radius:18px;box-shadow:0 18px 40px rgba(28,52,82,.1);overflow:hidden;}
    .auth-head{background:#1c3452;color:#fff;padding:22px 24px;border-bottom:4px solid var(--brand);display:flex;align-items:center;gap:14px;}
    .auth-head img{width:46px;height:46px;border-radius:10px;background:#fff;padding:4px;object-fit:contain;flex-shrink:0;}
    .auth-head h1{margin:0;font-size:17px;font-weight:800;}
    .auth-head p{margin:3px 0 0;font-size:12.5px;color:#d1ebf3;}
    .auth-body{padding:24px;}
    .client-pill{background:var(--surface2);border:1px solid var(--border);border-radius:12px;padding:12px 14px;margin-bottom:18px;font-size:13px;}
    .client-pill strong{color:#1c3452;font-size:14px;}
    .err-box{background:#fef2f2;border:1px solid #fecaca;color:var(--danger);padding:10px 14px;border-radius:10px;font-size:13px;font-weight:700;margin-bottom:14px;}
    .mode-switch{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;}
    .mode-opt{border:2px solid var(--border);border-radius:12px;padding:12px;cursor:pointer;background:var(--surface2);transition:all .15s;}
    .mode-opt.active{border-color:#d4b01e;background:#fefbe8;}
    .mode-opt input{margin-left:6px;}
    .mode-opt .t{font-weight:800;font-size:13.5px;display:block;}
    .mode-opt .d{font-size:11.5px;color:var(--muted);}
    .scopes-list{display:flex;flex-direction:column;gap:9px;margin-bottom:20px;}
    .scope-item{display:flex;align-items:flex-start;gap:10px;padding:11px 13px;border:1px solid var(--border);border-radius:10px;background:#fff;cursor:pointer;transition:border-color .15s;}
    .scope-item:hover{border-color:#f1d025;}
    .scope-item input{margin-top:4px;width:17px;height:17px;accent-color:#1c3452;flex-shrink:0;}
    .scope-title{font-weight:700;font-size:13.5px;color:var(--text);}
    .scope-desc{font-size:12px;color:var(--muted);margin-top:2px;}
    .form-group{margin-bottom:14px;}
    .form-group label{display:block;font-size:13px;font-weight:700;margin-bottom:6px;}
    .form-control{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:10px;font-family:inherit;font-size:14px;}
    .actions{display:flex;gap:10px;flex-wrap:wrap;}
    .btn{flex:1;min-width:140px;padding:11px 18px;border:none;border-radius:10px;font-family:inherit;font-size:14px;font-weight:800;cursor:pointer;background:var(--brand-grad);color:#1c3452;}
    .btn-deny{flex:0 0 auto;min-width:110px;padding:11px 18px;border:1px solid var(--border);border-radius:10px;font-family:inherit;font-size:14px;font-weight:700;cursor:pointer;background:#fff;color:var(--danger);}
  </style>
</head>
<body>
  <div class="auth-card">
    <div class="auth-head">
      <img src="<?= htmlspecialchars($siteLogo) ?>" alt="Logo" onerror="this.style.display='none'">
      <div>
        <h1>تفويض اتصال الذكاء الاصطناعي (MCP)</h1>
        <p><?= htmlspecialchars($siteName) ?> • إدارة الصلاحيات قبل الربط</p>
      </div>
    </div>

    <div class="auth-body">
      <div class="client-pill">
        <div>التطبيق الطالب للاتصال: <strong><?= htmlspecialchars((string) $client['client_name']) ?></strong></div>
        <div style="font-size:11.5px;color:var(--muted);direction:ltr;text-align:right;margin-top:3px;">Redirect: <?= htmlspecialchars($redirectUri) ?></div>
      </div>

      <?php if ($loginError !== ''): ?>
        <div class="err-box"><?= htmlspecialchars($loginError) ?></div>
      <?php endif; ?>

      <?php if (!$isAdmin): ?>
        <p style="font-size:13.5px;color:var(--muted);margin-top:0;">سجّل الدخول بحساب المدير أولاً لاختيار الصلاحيات التي تريد منحها للذكاء الاصطناعي:</p>
        <form method="POST" action="/mcp/authorize">
          <?= $hiddenFields ?>
          <input type="hidden" name="mcp_admin_login" value="1">
          <div class="form-group">
            <label>اسم المستخدم أو البريد الإلكتروني</label>
            <input type="text" name="username" class="form-control" required autofocus placeholder="admin">
          </div>
          <div class="form-group">
            <label>كلمة المرور</label>
            <input type="password" name="password" class="form-control" required placeholder="••••••••">
          </div>
          <button type="submit" class="btn" style="width:100%;">تسجيل الدخول والمتابعة لاختيار الصلاحيات</button>
        </form>
      <?php else: ?>
        <form method="POST" action="/mcp/authorize" id="consent-form">
          <?= $hiddenFields ?>
          <input type="hidden" name="mcp_consent_submit" value="1">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars((string) $_SESSION['mcp_oauth_csrf']) ?>">

          <p style="font-size:13.5px;margin:0 0 12px;font-weight:700;">
            مرحباً <strong><?= htmlspecialchars((string) ($_SESSION['admin_username'] ?? 'Admin')) ?></strong> — حدد مستوى الصلاحية لهذا الاتصال:
          </p>

          <div class="mode-switch">
            <label class="mode-opt active" id="opt-full" onclick="setAccessMode('full')">
              <input type="radio" name="access_mode" value="full" checked>
              <span class="t">جميع الصلاحيات (Full Access)</span>
              <span class="d">نشر الأخبار، البنرات، الروابط، الأقسام، الإيميل، والإحصائيات</span>
            </label>
            <label class="mode-opt" id="opt-custom" onclick="setAccessMode('custom')">
              <input type="radio" name="access_mode" value="custom">
              <span class="t">صلاحيات محددة فقط</span>
              <span class="d">اختر يدوياً ما يُسمح للـ AI بتنفيذه</span>
            </label>
          </div>

          <div class="scopes-list" id="scopes-list">
            <?php foreach ($catalog as $scopeKey => $meta):
              $checked = in_array($scopeKey, $prechecked, true) ? 'checked' : '';
            ?>
              <label class="scope-item">
                <input type="checkbox" class="scope-cb" name="scopes[]" value="<?= htmlspecialchars($scopeKey) ?>" <?= $checked ?> onchange="onScopeCheckboxChange()">
                <div>
                  <div class="scope-title"><?= htmlspecialchars($meta['label']) ?></div>
                  <div class="scope-desc"><?= htmlspecialchars($meta['description']) ?></div>
                </div>
              </label>
            <?php endforeach; ?>
          </div>

          <div class="actions">
            <button type="submit" name="decision" value="approve" class="btn">موافقة ومنح الصلاحيات</button>
            <button type="submit" name="decision" value="deny" class="btn-deny">رفض</button>
          </div>
        </form>

        <script>
          function setAccessMode(mode) {
            document.getElementById('opt-full').classList.toggle('active', mode === 'full');
            document.getElementById('opt-custom').classList.toggle('active', mode === 'custom');
            if (mode === 'full') {
              document.querySelectorAll('.scope-cb').forEach(function (cb) { cb.checked = true; });
            }
          }
          function onScopeCheckboxChange() {
            var allChecked = Array.from(document.querySelectorAll('.scope-cb')).every(function (cb) { return cb.checked; });
            var customRadio = document.querySelector('input[name="access_mode"][value="custom"]');
            var fullRadio = document.querySelector('input[name="access_mode"][value="full"]');
            if (allChecked) {
              fullRadio.checked = true;
              setAccessMode('full');
            } else {
              customRadio.checked = true;
              document.getElementById('opt-full').classList.remove('active');
              document.getElementById('opt-custom').classList.add('active');
            }
          }
        </script>
      <?php endif; ?>
    </div>
  </div>
</body>
</html>
    <?php
    exit;
}

oauth_json(404, ['error' => 'not_found', 'error_description' => 'Unknown OAuth endpoint.']);
