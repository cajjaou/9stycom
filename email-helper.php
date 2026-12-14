<?php
declare(strict_types=1);

/**
 * email-helper.php — Resend API email sender and email subscriber collection helpers.
 */

function email_get_settings_map(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $keys = [
        'resend_api_key',
        'resend_from_email',
        'resend_from_name',
        'resend_comment_thankyou_enabled',
        'site_name',
        'site_url',
        'contact_email',
    ];

    $cache = array_fill_keys($keys, '');
    try {
        $placeholders = implode(',', array_fill(0, count($keys), '?'));
        $stmt = $pdo->prepare("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ($placeholders)");
        $stmt->execute($keys);
        foreach ($stmt->fetchAll() as $row) {
            $cache[$row['setting_key']] = trim((string)($row['setting_value'] ?? ''));
        }
    } catch (Throwable $e) {
        error_log('[email-settings] ' . $e->getMessage());
    }

    return $cache;
}

/**
 * Send an email via Resend REST API (https://api.resend.com/emails).
 */
function resend_send_email(PDO $pdo, string $to, string $subject, string $html, ?string $text = null): array
{
    $to = strtolower(trim($to));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'id' => null, 'error' => 'البريد الإلكتروني للمستلم غير صالح.'];
    }

    $cfg = email_get_settings_map($pdo);
    $apiKey = $cfg['resend_api_key'];
    if ($apiKey === '') {
        return ['success' => false, 'id' => null, 'error' => 'مفتاح Resend API غير مضبوط في الإعدادات.'];
    }

    $fromEmail = $cfg['resend_from_email'] !== '' ? $cfg['resend_from_email'] : ($cfg['contact_email'] !== '' ? $cfg['contact_email'] : 'onboarding@resend.dev');
    $fromName = $cfg['resend_from_name'] !== '' ? $cfg['resend_from_name'] : ($cfg['site_name'] !== '' ? $cfg['site_name'] : '9sty.com');
    $from = $fromName !== '' ? sprintf('%s <%s>', $fromName, $fromEmail) : $fromEmail;

    if (!function_exists('curl_init')) {
        return ['success' => false, 'id' => null, 'error' => 'امتداد cURL غير متوفر في الخادم.'];
    }

    $payload = [
        'from' => $from,
        'to' => [$to],
        'subject' => $subject,
        'html' => $html,
    ];
    if ($text !== null && $text !== '') {
        $payload['text'] = $text;
    }

    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);

    $responseBody = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($responseBody === false) {
        error_log('[resend-curl] ' . $curlErr);
        return ['success' => false, 'id' => null, 'error' => 'فشل الاتصال بـ Resend: ' . $curlErr];
    }

    $decoded = json_decode((string)$responseBody, true);
    if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['id'])) {
        return ['success' => true, 'id' => (string)$decoded['id'], 'error' => null];
    }

    $errMsg = is_array($decoded) && !empty($decoded['message'])
        ? (string)$decoded['message']
        : ('HTTP ' . $httpCode);
    error_log('[resend-api] ' . $errMsg);
    return ['success' => false, 'id' => null, 'error' => $errMsg];
}

/**
 * Send a thank-you email to a commenter with their comment text and publication time.
 */
function resend_send_comment_thankyou(PDO $pdo, array $data): array
{
    $cfg = email_get_settings_map($pdo);
    if ($cfg['resend_api_key'] === '') {
        return ['success' => false, 'skipped' => true, 'error' => 'Resend API key not configured.'];
    }
    if ($cfg['resend_comment_thankyou_enabled'] === '0') {
        return ['success' => false, 'skipped' => true, 'error' => 'Comment thank-you email disabled.'];
    }

    $name = trim((string)($data['name'] ?? 'زائرنا الكريم'));
    $email = trim((string)($data['email'] ?? ''));
    $comment = trim((string)($data['comment'] ?? ''));
    $createdAt = trim((string)($data['created_at'] ?? date('Y-m-d H:i:s')));
    $postTitle = trim((string)($data['post_title'] ?? ''));
    $postUrl = trim((string)($data['post_url'] ?? ''));
    $siteName = $cfg['site_name'] !== '' ? $cfg['site_name'] : 'أخبار المغرب - 9sty.com';
    $siteUrl = $cfg['site_url'] !== '' ? rtrim($cfg['site_url'], '/') : 'https://9sty.com';

    $formattedDate = $createdAt;
    $ts = strtotime($createdAt);
    if ($ts !== false) {
        $formattedDate = date('Y-m-d | H:i', $ts);
    }

    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
    $safeComment = nl2br(htmlspecialchars($comment, ENT_QUOTES, 'UTF-8'));
    $safeDate = htmlspecialchars($formattedDate, ENT_QUOTES, 'UTF-8');
    $safeSite = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');
    $safeTitle = htmlspecialchars($postTitle, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($postUrl !== '' ? $postUrl : $siteUrl, ENT_QUOTES, 'UTF-8');

    $subject = "شكراً على تعليقك في {$siteName}";
    if ($postTitle !== '') {
        $subject = "شكراً على تعليقك على: {$postTitle}";
    }

    $articleBlock = $postTitle !== ''
        ? "<p style=\"margin:0 0 14px;color:#475569;font-size:14px;\">المقال: <a href=\"{$safeUrl}\" style=\"color:#0d9488;font-weight:700;text-decoration:none;\">{$safeTitle}</a></p>"
        : '';

    $html = <<<HTML
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:24px;background:#f8fafc;font-family:Tahoma,Arial,sans-serif;direction:rtl;text-align:right;color:#0f172a;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">
    <div style="background:#0d9488;color:#ffffff;padding:20px 24px;">
      <h1 style="margin:0;font-size:20px;">شكراً لك، {$safeName}!</h1>
      <p style="margin:6px 0 0;font-size:13px;opacity:0.9;">{$safeSite}</p>
    </div>
    <div style="padding:24px;">
      <p style="margin:0 0 16px;font-size:15px;line-height:1.7;">
        نشكرك جزيل الشكر على مشاركتك وكتابة تعليقك. تم نشر تعليقك بنجاح!
      </p>
      {$articleBlock}
      <div style="background:#f1f5f9;border-right:4px solid #0d9488;border-radius:8px;padding:16px;margin:16px 0;">
        <div style="font-size:12px;color:#64748b;margin-bottom:8px;">
          <strong>نص التعليق:</strong>
        </div>
        <div style="font-size:14px;line-height:1.8;color:#1e293b;">
          {$safeComment}
        </div>
        <div style="margin-top:12px;padding-top:10px;border-top:1px solid #cbd5e1;font-size:12px;color:#64748b;">
          تاريخ ووقت النشر: <strong style="color:#0f172a;">{$safeDate}</strong>
        </div>
      </div>
      <div style="margin-top:22px;text-align:center;">
        <a href="{$safeUrl}" style="display:inline-block;background:#0d9488;color:#ffffff;text-decoration:none;padding:10px 24px;border-radius:8px;font-size:14px;font-weight:700;">
          العودة إلى المقال
        </a>
      </div>
    </div>
    <div style="background:#f8fafc;padding:14px 24px;font-size:12px;color:#64748b;border-top:1px solid #e2e8f0;text-align:center;">
      تم إرسال هذه الرسالة تلقائياً من {$safeSite}
    </div>
  </div>
</body>
</html>
HTML;

    $text = "شكراً لك {$name}!\nتم نشر تعليقك بنجاح بتاريخ: {$formattedDate}\n\nتعليقك:\n{$comment}\n\nرابط المقال: " . ($postUrl !== '' ? $postUrl : $siteUrl);

    return resend_send_email($pdo, $email, $subject, $html, $text);
}

/**
 * Save or update an email in `email_subscribers` from either comments or newsletter subscription.
 */
function email_collect_subscriber(
    PDO $pdo,
    string $email,
    string $name = '',
    string $source = 'subscribe',
    ?int $postId = null,
    ?string $ipHash = null
): array {
    $email = strtolower(trim($email));
    $name = trim($name);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'status' => 'invalid', 'message' => 'البريد الإلكتروني غير صالح.'];
    }

    $source = $source === 'comment' ? 'comment' : 'subscribe';

    try {
        $chk = $pdo->prepare("SELECT id, source, status FROM email_subscribers WHERE email = ? LIMIT 1");
        $chk->execute([$email]);
        $existing = $chk->fetch();

        if ($existing) {
            $newSource = $existing['source'];
            if ($source === 'subscribe' && $existing['source'] === 'comment') {
                $newSource = 'both';
            } elseif ($source === 'comment' && $existing['source'] === 'subscribe') {
                $newSource = 'both';
            }

            if ($source === 'subscribe') {
                $upd = $pdo->prepare("
                    UPDATE email_subscribers
                    SET source = ?,
                        status = 'active',
                        name = COALESCE(NULLIF(?, ''), name),
                        post_id = COALESCE(post_id, ?)
                    WHERE id = ?
                ");
                $upd->execute([$newSource, $name, $postId, (int)$existing['id']]);
            } else {
                $upd = $pdo->prepare("
                    UPDATE email_subscribers
                    SET source = ?,
                        name = COALESCE(NULLIF(?, ''), name),
                        post_id = COALESCE(post_id, ?)
                    WHERE id = ?
                ");
                $upd->execute([$newSource, $name, $postId, (int)$existing['id']]);
            }

            return ['success' => true, 'status' => 'existing', 'message' => 'تم تسجيل بريدك الإلكتروني بنجاح!'];
        }

        $ins = $pdo->prepare("
            INSERT INTO email_subscribers (email, name, source, post_id, status, ip_hash)
            VALUES (?, ?, ?, ?, 'active', ?)
        ");
        $ins->execute([$email, $name !== '' ? $name : null, $source, $postId, $ipHash]);

        return ['success' => true, 'status' => 'created', 'message' => 'تم الاشتراك بنجاح! شكراً لانضمامك إلينا.'];
    } catch (Throwable $e) {
        error_log('[email-collect] ' . $e->getMessage());
        return ['success' => false, 'status' => 'error', 'message' => 'حدث خطأ أثناء حفظ البريد الإلكتروني.'];
    }
}

/**
 * Idempotent backfill of existing commenter emails into `email_subscribers`.
 */
function email_sync_from_comments(PDO $pdo): void
{
    try {
        $pdo->exec("
            INSERT IGNORE INTO email_subscribers (email, name, source, post_id, status, created_at)
            SELECT
                LOWER(TRIM(email)) AS clean_email,
                MAX(NULLIF(TRIM(name), '')) AS commenter_name,
                'comment' AS source,
                MAX(post_id) AS post_id,
                'active' AS status,
                MIN(created_at) AS created_at
            FROM news_comments
            WHERE email IS NOT NULL AND TRIM(email) != '' AND email LIKE '%@%.%'
            GROUP BY LOWER(TRIM(email))
        ");
    } catch (Throwable $e) {
        error_log('[email-sync] ' . $e->getMessage());
    }
}
