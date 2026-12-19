<?php
declare(strict_types=1);

/**
 * email-helper.php — Resend API email sender, status checker, branded templates,
 * and email subscriber collection/notification helpers.
 */

function email_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `email_subscribers` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `email` VARCHAR(190) NOT NULL,
              `name` VARCHAR(120) DEFAULT NULL,
              `source` ENUM('subscribe','comment','both') NOT NULL DEFAULT 'subscribe',
              `post_id` INT UNSIGNED DEFAULT NULL,
              `status` ENUM('active','unsubscribed') NOT NULL DEFAULT 'active',
              `last_email_status` VARCHAR(30) DEFAULT NULL,
              `last_email_id` VARCHAR(100) DEFAULT NULL,
              `last_email_error` VARCHAR(255) DEFAULT NULL,
              `last_email_at` DATETIME DEFAULT NULL,
              `ip_hash` CHAR(64) DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              `deleted_at` TIMESTAMP NULL DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_email_sub` (`email`),
              KEY `idx_email_sub_source` (`source`),
              KEY `idx_email_sub_status` (`status`),
              KEY `idx_email_sub_delivery` (`last_email_status`),
              KEY `idx_email_sub_deleted` (`deleted_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $cols = $pdo->query("SHOW COLUMNS FROM `email_subscribers`")->fetchAll(PDO::FETCH_COLUMN);
        if (is_array($cols) && !in_array('last_email_status', $cols, true)) {
            $pdo->exec("
                ALTER TABLE `email_subscribers`
                ADD COLUMN `last_email_status` VARCHAR(30) DEFAULT NULL AFTER `status`,
                ADD COLUMN `last_email_id` VARCHAR(100) DEFAULT NULL AFTER `last_email_status`,
                ADD COLUMN `last_email_error` VARCHAR(255) DEFAULT NULL AFTER `last_email_id`,
                ADD COLUMN `last_email_at` DATETIME DEFAULT NULL AFTER `last_email_error`,
                ADD KEY `idx_email_sub_delivery` (`last_email_status`)
            ");
        }
        if (is_array($cols) && !in_array('deleted_at', $cols, true)) {
            $pdo->exec("
                ALTER TABLE `email_subscribers`
                ADD COLUMN `deleted_at` TIMESTAMP NULL DEFAULT NULL AFTER `updated_at`,
                ADD KEY `idx_email_sub_deleted` (`deleted_at`)
            ");
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `email_queue` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `to_email` VARCHAR(190) NOT NULL,
              `subject` VARCHAR(255) NOT NULL,
              `html` MEDIUMTEXT NOT NULL,
              `text_body` TEXT DEFAULT NULL,
              `kind` VARCHAR(40) NOT NULL DEFAULT 'post',
              `post_id` INT UNSIGNED DEFAULT NULL,
              `status` ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
              `resend_id` VARCHAR(100) DEFAULT NULL,
              `error` VARCHAR(255) DEFAULT NULL,
              `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `sent_at` DATETIME DEFAULT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_eq_status_id` (`status`, `id`),
              KEY `idx_eq_sent_at` (`sent_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('[email-schema] ' . $e->getMessage());
    }
}

/**
 * Get daily quota status (limit, sent today, remaining today).
 */
function email_get_daily_quota(PDO $pdo): array
{
    email_ensure_schema($pdo);
    $today = date('Y-m-d');
    $limit = 100;
    $sentToday = 0;

    try {
        $stmt = $pdo->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('resend_daily_limit', 'resend_daily_sent_date', 'resend_daily_sent_count')");
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[$row['setting_key']] = trim((string)($row['setting_value'] ?? ''));
        }
        if (!empty($map['resend_daily_limit']) && (int)$map['resend_daily_limit'] > 0) {
            $limit = (int)$map['resend_daily_limit'];
        }
        if (($map['resend_daily_sent_date'] ?? '') === $today) {
            $sentToday = max(0, (int)($map['resend_daily_sent_count'] ?? 0));
        }
    } catch (Throwable $e) {
        error_log('[email-quota-get] ' . $e->getMessage());
    }

    return [
        'date' => $today,
        'limit' => $limit,
        'sent_today' => $sentToday,
        'remaining' => max(0, $limit - $sentToday),
    ];
}

function email_increment_daily_sent(PDO $pdo, int $count = 1, bool $markExhausted = false): void
{
    $today = date('Y-m-d');
    $q = email_get_daily_quota($pdo);
    $newCount = $markExhausted ? $q['limit'] : ($q['sent_today'] + max(0, $count));
    try {
        $ins = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $ins->execute(['resend_daily_sent_date', $today]);
        $ins->execute(['resend_daily_sent_count', (string)$newCount]);
    } catch (Throwable $e) {
        error_log('[email-quota-inc] ' . $e->getMessage());
    }
}

function email_is_quota_error(string $msg, int $httpCode = 0): bool
{
    if ($httpCode === 429) {
        return true;
    }
    $low = strtolower($msg);
    return str_contains($low, 'daily email sending quota') || str_contains($low, 'quota') || str_contains($low, 'rate limit');
}

function email_is_recipient_inactive(PDO $pdo, string $email): bool
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return true;
    }
    try {
        $stmt = $pdo->prepare("SELECT status, deleted_at FROM email_subscribers WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }
        return ($row['status'] !== 'active') || ($row['deleted_at'] !== null);
    } catch (Throwable $e) {
        return false;
    }
}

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
        'site_logo',
        'contact_email',
        'color_sidebar_bg',
        'color_brand',
        'color_brand_600',
        'color_bg',
        'color_text',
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
 * Resolve absolute URL for assets/posts.
 */
function email_abs_url(string $path, string $siteUrl): string
{
    $path = trim($path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return rtrim($siteUrl, '/') . '/' . ltrim($path, '/');
}

/**
 * Render unified HTML email matching the site & dashboard Dark Navy + Gold theme.
 */
function email_render_branded_layout(PDO $pdo, array $opts): string
{
    $cfg = email_get_settings_map($pdo);
    $siteName = $cfg['site_name'] !== '' ? $cfg['site_name'] : 'أخبار المغرب - 9sty.com';
    $siteUrl = $cfg['site_url'] !== '' ? rtrim($cfg['site_url'], '/') : 'https://9sty.com';
    $siteLogo = $cfg['site_logo'] !== '' ? email_abs_url($cfg['site_logo'], $siteUrl) : '';

    // Match site/dashboard palette (Dark Navy + Gold/Yellow + Ice-white)
    $navy = $cfg['color_sidebar_bg'] !== '' ? $cfg['color_sidebar_bg'] : '#1B3651';
    $gold = $cfg['color_brand'] !== '' ? $cfg['color_brand'] : '#f1d025';
    $paper = $cfg['color_bg'] !== '' ? $cfg['color_bg'] : '#F0F4F6';
    $ink = $cfg['color_text'] !== '' ? $cfg['color_text'] : '#1B3651';

    $heading = htmlspecialchars((string)($opts['heading'] ?? $siteName), ENT_QUOTES, 'UTF-8');
    $subheading = htmlspecialchars((string)($opts['subheading'] ?? $siteName), ENT_QUOTES, 'UTF-8');
    $bodyHtml = (string)($opts['body_html'] ?? '');
    $ctaText = trim((string)($opts['cta_text'] ?? ''));
    $ctaUrl = trim((string)($opts['cta_url'] ?? ''));

    $safeSiteName = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');
    $safeSiteUrl = htmlspecialchars($siteUrl, ENT_QUOTES, 'UTF-8');
    $logoHtml = $siteLogo !== ''
        ? '<img src="' . htmlspecialchars($siteLogo, ENT_QUOTES, 'UTF-8') . '" alt="' . $safeSiteName . '" style="max-height:38px;max-width:160px;display:block;margin:0 auto 10px;">'
        : '';

    $ctaHtml = '';
    if ($ctaText !== '' && $ctaUrl !== '') {
        $safeCtaText = htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8');
        $safeCtaUrl = htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8');
        $ctaHtml = <<<HTML
      <div style="margin-top:24px;text-align:center;">
        <a href="{$safeCtaUrl}" style="display:inline-block;background:{$navy};color:#ffffff;text-decoration:none;padding:12px 28px;border-radius:10px;font-size:14px;font-weight:700;border-bottom:3px solid {$gold};">
          {$safeCtaText}
        </a>
      </div>
HTML;
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:24px 12px;background:{$paper};font-family:'Cairo',Tahoma,Arial,sans-serif;direction:rtl;text-align:right;color:{$ink};">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #C2D7DE;border-radius:16px;overflow:hidden;box-shadow:0 6px 24px rgba(27,54,81,0.08);">
    <div style="background:{$navy};color:#ffffff;padding:22px 24px;border-bottom:4px solid {$gold};text-align:center;">
      {$logoHtml}
      <h1 style="margin:0;font-size:20px;font-weight:800;color:#ffffff;">{$heading}</h1>
      <p style="margin:6px 0 0;font-size:12.5px;color:#C2D7DE;">{$subheading}</p>
    </div>
    <div style="padding:26px 24px;font-size:15px;line-height:1.8;color:{$ink};">
      {$bodyHtml}
      {$ctaHtml}
    </div>
    <div style="background:#E5ECF0;padding:14px 24px;font-size:12px;color:#556b86;border-top:1px solid #C2D7DE;text-align:center;">
      تم إرسال هذه الرسالة من <a href="{$safeSiteUrl}" style="color:{$navy};font-weight:700;text-decoration:none;">{$safeSiteName}</a>
    </div>
  </div>
</body>
</html>
HTML;
}

/**
 * Verify Resend API key & configuration status before sending.
 */
function resend_check_status(PDO $pdo): array
{
    $cfg = email_get_settings_map($pdo);
    $apiKey = $cfg['resend_api_key'];
    $fromEmail = $cfg['resend_from_email'];

    if ($apiKey === '') {
        return ['ok' => false, 'configured' => false, 'message' => 'مفتاح Resend API غير مضبوط بعد.'];
    }
    if ($fromEmail === '') {
        return ['ok' => false, 'configured' => false, 'message' => 'البريد المرسِل (From Email) غير مضبوط.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'configured' => true, 'message' => 'امتداد cURL غير متوفر في الخادم.'];
    }

    $ch = curl_init('https://api.resend.com/domains');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
        ],
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        return ['ok' => false, 'configured' => true, 'message' => 'تعذّر الاتصال بـ Resend: ' . $err];
    }

    $decoded = json_decode((string)$body, true);
    if ($code >= 200 && $code < 300) {
        $domains = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        $verified = 0;
        foreach ($domains as $d) {
            if (($d['status'] ?? '') === 'verified') {
                $verified++;
            }
        }
        return [
            'ok' => true,
            'configured' => true,
            'domains_count' => count($domains),
            'verified_domains' => $verified,
            'message' => 'Resend API متصل ويعمل بنجاح (نطاقات موثقة: ' . $verified . '/' . count($domains) . ').',
        ];
    }

    $msg = is_array($decoded) && !empty($decoded['message']) ? (string)$decoded['message'] : ('HTTP ' . $code);
    $errName = is_array($decoded) && !empty($decoded['name']) ? (string)$decoded['name'] : '';

    // Resend "Sending access" keys are valid for /emails but restricted from reading /domains
    if ($errName === 'restricted_api_key' || stripos($msg, 'restricted to only send emails') !== false) {
        return [
            'ok' => true,
            'configured' => true,
            'restricted_send_only' => true,
            'domains_count' => null,
            'verified_domains' => null,
            'message' => 'Resend API متصل وجاهز للإرسال (مفتاح إرسال فقط Sending-Only).',
        ];
    }

    return ['ok' => false, 'configured' => true, 'message' => 'فشل التحقق من Resend API: ' . $msg];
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
        email_record_delivery($pdo, $to, 'failed', null, 'فشل الاتصال بـ Resend: ' . $curlErr);
        return ['success' => false, 'id' => null, 'error' => 'فشل الاتصال بـ Resend: ' . $curlErr];
    }

    $decoded = json_decode((string)$responseBody, true);
    if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['id'])) {
        email_increment_daily_sent($pdo, 1);
        email_record_delivery($pdo, $to, 'sent', (string)$decoded['id'], null);
        return ['success' => true, 'id' => (string)$decoded['id'], 'error' => null];
    }

    $errMsg = is_array($decoded) && !empty($decoded['message'])
        ? (string)$decoded['message']
        : ('HTTP ' . $httpCode);
    error_log('[resend-api] ' . $errMsg);
    if (email_is_quota_error($errMsg, $httpCode)) {
        email_increment_daily_sent($pdo, 0, true);
    }
    email_record_delivery($pdo, $to, 'failed', null, $errMsg);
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
    if (email_is_recipient_inactive($pdo, $email)) {
        return ['success' => false, 'skipped' => true, 'error' => 'Recipient is inactive or deleted.'];
    }
    $comment = trim((string)($data['comment'] ?? ''));
    $createdAt = trim((string)($data['created_at'] ?? date('Y-m-d H:i:s')));
    $postTitle = trim((string)($data['post_title'] ?? ''));
    $postUrl = trim((string)($data['post_url'] ?? ''));
    $siteName = $cfg['site_name'] !== '' ? $cfg['site_name'] : 'أخبار المغرب - 9sty.com';
    $siteUrl = $cfg['site_url'] !== '' ? rtrim($cfg['site_url'], '/') : 'https://9sty.com';
    $navy = $cfg['color_sidebar_bg'] !== '' ? $cfg['color_sidebar_bg'] : '#1B3651';
    $gold = $cfg['color_brand'] !== '' ? $cfg['color_brand'] : '#f1d025';

    $formattedDate = $createdAt;
    $ts = strtotime($createdAt);
    if ($ts !== false) {
        $formattedDate = date('Y-m-d | H:i', $ts);
    }

    $safeComment = nl2br(htmlspecialchars($comment, ENT_QUOTES, 'UTF-8'));
    $safeDate = htmlspecialchars($formattedDate, ENT_QUOTES, 'UTF-8');
    $safeTitle = htmlspecialchars($postTitle, ENT_QUOTES, 'UTF-8');
    $targetUrl = $postUrl !== '' ? $postUrl : $siteUrl;
    $safeUrl = htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8');

    $subject = $postTitle !== ''
        ? "شكراً على تعليقك على: {$postTitle}"
        : "شكراً على تعليقك في {$siteName}";

    $articleBlock = $postTitle !== ''
        ? "<p style=\"margin:0 0 14px;color:#556b86;font-size:14px;\">المقال: <a href=\"{$safeUrl}\" style=\"color:{$navy};font-weight:700;text-decoration:none;\">{$safeTitle}</a></p>"
        : '';

    $bodyHtml = <<<HTML
      <p style="margin:0 0 14px;">
        نشكرك جزيل الشكر على مشاركتك وتفاعلك معنا. تم نشر تعليقك بنجاح!
      </p>
      {$articleBlock}
      <div style="background:#F0F4F6;border-right:4px solid {$gold};border-radius:10px;padding:16px;margin:16px 0;">
        <div style="font-size:12px;color:#556b86;margin-bottom:8px;">
          <strong>نص التعليق:</strong>
        </div>
        <div style="font-size:14.5px;line-height:1.8;color:{$navy};">
          {$safeComment}
        </div>
        <div style="margin-top:12px;padding-top:10px;border-top:1px solid #C2D7DE;font-size:12px;color:#556b86;">
          تاريخ ووقت النشر: <strong style="color:{$navy};">{$safeDate}</strong>
        </div>
      </div>
HTML;

    $html = email_render_branded_layout($pdo, [
        'heading' => "شكراً لك، {$name}!",
        'subheading' => $siteName,
        'body_html' => $bodyHtml,
        'cta_text' => 'العودة إلى المقال',
        'cta_url' => $targetUrl,
    ]);

    $text = "شكراً لك {$name}!\nتم نشر تعليقك بنجاح بتاريخ: {$formattedDate}\n\nتعليقك:\n{$comment}\n\nرابط المقال: {$targetUrl}";

    return resend_send_email($pdo, $email, $subject, $html, $text);
}

/**
 * Send a thank-you / welcome email when a user subscribes via email.
 */
function resend_send_subscribe_thankyou(PDO $pdo, array $data): array
{
    $cfg = email_get_settings_map($pdo);
    if ($cfg['resend_api_key'] === '') {
        return ['success' => false, 'skipped' => true, 'error' => 'Resend API key not configured.'];
    }

    $email = trim((string)($data['email'] ?? ''));
    if (email_is_recipient_inactive($pdo, $email)) {
        return ['success' => false, 'skipped' => true, 'error' => 'Recipient is inactive or deleted.'];
    }
    $name = trim((string)($data['name'] ?? ''));
    $greeting = $name !== '' ? "أهلاً بك، {$name}!" : 'شكراً لاشتراكك معنا!';
    $siteName = $cfg['site_name'] !== '' ? $cfg['site_name'] : 'أخبار المغرب - 9sty.com';
    $siteUrl = $cfg['site_url'] !== '' ? rtrim($cfg['site_url'], '/') : 'https://9sty.com';
    $gold = $cfg['color_brand'] !== '' ? $cfg['color_brand'] : '#f1d025';
    $navy = $cfg['color_sidebar_bg'] !== '' ? $cfg['color_sidebar_bg'] : '#1B3651';

    $subject = "شكراً لاشتراكك في {$siteName}";
    $bodyHtml = <<<HTML
      <p style="margin:0 0 14px;">
        نشكرك على اشتراكك في النشرة البريدية لـ <strong>{$siteName}</strong>.
      </p>
      <div style="background:#F0F4F6;border-right:4px solid {$gold};border-radius:10px;padding:16px;margin:16px 0;color:{$navy};font-size:14px;line-height:1.8;">
        ستتوصل من الآن فصاعداً بأهم الأخبار والمقالات الجديدة مباشرة في بريدك الإلكتروني فور نشرها.
      </div>
HTML;

    $html = email_render_branded_layout($pdo, [
        'heading' => $greeting,
        'subheading' => $siteName,
        'body_html' => $bodyHtml,
        'cta_text' => 'تصفح أحدث الأخبار',
        'cta_url' => $siteUrl,
    ]);

    $text = "{$greeting}\nنشكرك على اشتراكك في النشرة البريدية لـ {$siteName}.\n{$siteUrl}";

    return resend_send_email($pdo, $email, $subject, $html, $text);
}

/**
 * Queue a newly published post notification for all active subscribers, then send up to today's remaining daily quota (default 100/day).
 */
function resend_send_new_post_to_subscribers(PDO $pdo, array $post): array
{
    email_ensure_schema($pdo);
    $cfg = email_get_settings_map($pdo);
    $apiKey = $cfg['resend_api_key'];
    if ($apiKey === '') {
        return ['success' => false, 'sent' => 0, 'queued' => 0, 'error' => 'مفتاح Resend API غير مضبوط.'];
    }

    $emails = $pdo->query("SELECT email FROM email_subscribers WHERE status = 'active' AND deleted_at IS NULL AND email != ''")->fetchAll(PDO::FETCH_COLUMN);
    $emails = array_values(array_unique(array_filter(array_map(fn($e) => strtolower(trim((string)$e)), $emails), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    if (empty($emails)) {
        return ['success' => true, 'sent' => 0, 'queued' => 0, 'message' => 'لا يوجد مشتركون نشطون حالياً.'];
    }

    $siteName = $cfg['site_name'] !== '' ? $cfg['site_name'] : 'أخبار المغرب - 9sty.com';
    $siteUrl = $cfg['site_url'] !== '' ? rtrim($cfg['site_url'], '/') : 'https://9sty.com';

    $title = trim((string)($post['title'] ?? 'مقال جديد'));
    $slug = trim((string)($post['slug'] ?? ''));
    $excerpt = trim((string)($post['excerpt'] ?? ''));
    $image = trim((string)($post['image'] ?? ''));
    $postId = !empty($post['id']) ? (int)$post['id'] : null;
    $postUrl = $slug !== '' ? ($siteUrl . '/' . rawurlencode($slug)) : $siteUrl;
    $imageUrl = $image !== '' ? email_abs_url($image, $siteUrl) : '';

    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeExcerpt = $excerpt !== '' ? nl2br(htmlspecialchars($excerpt, ENT_QUOTES, 'UTF-8')) : '';
    $imgBlock = $imageUrl !== ''
        ? '<div style="margin-bottom:16px;"><img src="' . htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') . '" alt="' . $safeTitle . '" style="width:100%;max-height:280px;object-fit:cover;border-radius:10px;display:block;"></div>'
        : '';
    $excerptBlock = $safeExcerpt !== ''
        ? '<p style="margin:0 0 12px;color:#556b86;font-size:14.5px;line-height:1.8;">' . $safeExcerpt . '</p>'
        : '';

    $bodyHtml = <<<HTML
      {$imgBlock}
      <h2 style="margin:0 0 10px;font-size:18px;font-weight:800;line-height:1.5;">{$safeTitle}</h2>
      {$excerptBlock}
HTML;

    $html = email_render_branded_layout($pdo, [
        'heading' => 'مقال جديد على ' . $siteName,
        'subheading' => 'نشرة الأخبار البريدية',
        'body_html' => $bodyHtml,
        'cta_text' => 'اقرأ المقال كاملاً',
        'cta_url' => $postUrl,
    ]);
    $text = "{$title}\n\n" . ($excerpt !== '' ? $excerpt . "\n\n" : '') . "اقرأ المقال: {$postUrl}";
    $subject = mb_substr("جديد {$siteName}: {$title}", 0, 250);

    $ins = $pdo->prepare("INSERT INTO email_queue (to_email, subject, html, text_body, kind, post_id, status) VALUES (?, ?, ?, ?, 'post', ?, 'pending')");
    foreach ($emails as $to) {
        $ins->execute([$to, $subject, $html, $text, $postId]);
    }

    $proc = email_process_queue($pdo);
    return [
        'success' => $proc['sent'] > 0 || $proc['pending_left'] > 0,
        'sent' => $proc['sent'],
        'queued' => $proc['pending_left'],
        'total' => count($emails),
        'message' => $proc['message'],
    ];
}

/**
 * Process pending items in `email_queue` respecting the daily Resend quota (default 100/day).
 */
function email_process_queue(PDO $pdo, ?int $maxBatch = null): array
{
    email_ensure_schema($pdo);
    $cfg = email_get_settings_map($pdo);
    $apiKey = $cfg['resend_api_key'];
    if ($apiKey === '') {
        return ['success' => false, 'sent' => 0, 'pending_left' => 0, 'message' => 'مفتاح Resend API غير مضبوط.'];
    }
    if (!function_exists('curl_init')) {
        return ['success' => false, 'sent' => 0, 'pending_left' => 0, 'message' => 'امتداد cURL غير متوفر.'];
    }

    $quota = email_get_daily_quota($pdo);
    $allowed = $quota['remaining'];
    if ($maxBatch !== null && $maxBatch > 0) {
        $allowed = min($allowed, $maxBatch);
    }

    $pendingLeft = (int)$pdo->query("SELECT COUNT(*) FROM email_queue WHERE status = 'pending'")->fetchColumn();
    if ($pendingLeft === 0) {
        return ['success' => true, 'sent' => 0, 'pending_left' => 0, 'message' => 'قائمة الانتظار فارغة حالياً.'];
    }
    if ($allowed <= 0) {
        return [
            'success' => false,
            'sent' => 0,
            'pending_left' => $pendingLeft,
            'message' => "تم الوصول للحد اليومي ({$quota['limit']} إيميل/يوم). بقي {$pendingLeft} في قائمة الانتظار ليوم غد.",
        ];
    }

    $siteName = $cfg['site_name'] !== '' ? $cfg['site_name'] : 'أخبار المغرب - 9sty.com';
    $fromEmail = $cfg['resend_from_email'] !== '' ? $cfg['resend_from_email'] : ($cfg['contact_email'] !== '' ? $cfg['contact_email'] : 'onboarding@resend.dev');
    $fromName = $cfg['resend_from_name'] !== '' ? $cfg['resend_from_name'] : $siteName;
    $from = $fromName !== '' ? sprintf('%s <%s>', $fromName, $fromEmail) : $fromEmail;

    $stmt = $pdo->prepare("SELECT id, to_email, subject, html, text_body FROM email_queue WHERE status = 'pending' ORDER BY id ASC LIMIT :lim");
    $stmt->bindValue(':lim', $allowed, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();

    $sent = 0;
    $quotaHit = false;
    $updSent = $pdo->prepare("UPDATE email_queue SET status = 'sent', resend_id = ?, error = NULL, attempts = attempts + 1, sent_at = NOW() WHERE id = ?");
    $updFail = $pdo->prepare("UPDATE email_queue SET status = 'failed', error = ?, attempts = attempts + 1 WHERE id = ?");

    foreach (array_chunk($rows, 100) as $chunk) {
        $batchPayload = [];
        $activeChunk = [];
        foreach ($chunk as $r) {
            if (email_is_recipient_inactive($pdo, (string)$r['to_email'])) {
                $updFail->execute(['تم تخطي المستلم (غير نشط أو محذوف)', (int)$r['id']]);
                continue;
            }
            $item = [
                'from' => $from,
                'to' => [$r['to_email']],
                'subject' => $r['subject'],
                'html' => $r['html'],
            ];
            if (!empty($r['text_body'])) {
                $item['text'] = $r['text_body'];
            }
            $batchPayload[] = $item;
            $activeChunk[] = $r;
        }
        if (empty($batchPayload)) {
            continue;
        }

        $ch = curl_init('https://api.resend.com/emails/batch');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($batchPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $resp = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = $resp !== false ? json_decode((string)$resp, true) : null;
        if ($resp !== false && $httpCode >= 200 && $httpCode < 300) {
            $batchIds = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
            foreach ($activeChunk as $idx => $r) {
                $eid = isset($batchIds[$idx]['id']) ? (string)$batchIds[$idx]['id'] : null;
                $updSent->execute([$eid, (int)$r['id']]);
                email_record_delivery($pdo, $r['to_email'], 'sent', $eid, null);
            }
            $sent += count($activeChunk);
            email_increment_daily_sent($pdo, count($activeChunk));
        } else {
            $errMsg = is_array($decoded) && !empty($decoded['message'])
                ? (string)$decoded['message']
                : ($curlErr !== '' ? $curlErr : ('HTTP ' . $httpCode));
            error_log('[resend-queue-batch] ' . $errMsg);
            if (email_is_quota_error($errMsg, $httpCode)) {
                email_increment_daily_sent($pdo, 0, true);
                $quotaHit = true;
                break; // Keep remaining rows as 'pending' for tomorrow
            }
            foreach ($activeChunk as $r) {
                $updFail->execute([mb_substr($errMsg, 0, 250), (int)$r['id']]);
                email_record_delivery($pdo, $r['to_email'], 'failed', null, $errMsg);
            }
        }
    }

    $pendingLeft = (int)$pdo->query("SELECT COUNT(*) FROM email_queue WHERE status = 'pending'")->fetchColumn();
    if ($quotaHit) {
        $msg = "تم الوصول للحد اليومي من Resend. تم إرسال {$sent} وبقي {$pendingLeft} في قائمة الانتظار ليوم غد.";
    } else {
        $msg = "تم إرسال {$sent} بريد بنجاح" . ($pendingLeft > 0 ? "، وبقي {$pendingLeft} في قائمة الانتظار ليوم غد." : '.');
    }

    return [
        'success' => $sent > 0 || (!$quotaHit && $pendingLeft === 0),
        'sent' => $sent,
        'pending_left' => $pendingLeft,
        'quota_hit' => $quotaHit,
        'message' => $msg,
    ];
}

/**
 * Record the latest Resend delivery status/id/error for a recipient email.
 */
function email_record_delivery(PDO $pdo, string $email, string $status, ?string $emailId = null, ?string $error = null): void
{
    email_ensure_schema($pdo);
    $email = strtolower(trim($email));
    if ($email === '') {
        return;
    }
    $status = mb_substr(trim($status), 0, 30);
    $errTrim = $error !== null ? mb_substr(trim($error), 0, 250) : null;
    try {
        $stmt = $pdo->prepare("
            UPDATE email_subscribers
            SET last_email_status = ?,
                last_email_id = COALESCE(?, last_email_id),
                last_email_error = ?,
                last_email_at = NOW()
            WHERE email = ?
        ");
        $stmt->execute([$status, $emailId, $errTrim, $email]);
    } catch (Throwable $e) {
        error_log('[email-record-delivery] ' . $e->getMessage());
    }
}

/**
 * Query Resend GET /emails/{id} to fetch the live delivery event (delivered, bounced, complained, etc.).
 */
function resend_refresh_email_status(PDO $pdo, int $subscriberId): array
{
    $cfg = email_get_settings_map($pdo);
    $apiKey = $cfg['resend_api_key'];
    if ($apiKey === '') {
        return ['success' => false, 'message' => 'مفتاح Resend API غير مضبوط.'];
    }
    if (!function_exists('curl_init')) {
        return ['success' => false, 'message' => 'امتداد cURL غير متوفر.'];
    }

    $stmt = $pdo->prepare("SELECT id, email, last_email_id FROM email_subscribers WHERE id = ? LIMIT 1");
    $stmt->execute([$subscriberId]);
    $row = $stmt->fetch();
    if (!$row || empty($row['last_email_id'])) {
        return ['success' => false, 'message' => 'لا يوجد معرف رسالة Resend لهذا البريد بعد.'];
    }

    $emailId = trim((string)$row['last_email_id']);
    $ch = curl_init('https://api.resend.com/emails/' . rawurlencode($emailId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $apiKey],
    ]);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        return ['success' => false, 'message' => 'فشل الاتصال بـ Resend: ' . $err];
    }

    $decoded = json_decode((string)$body, true);
    if ($code >= 200 && $code < 300 && is_array($decoded)) {
        $lastEvent = trim((string)($decoded['last_event'] ?? 'sent'));
        if ($lastEvent === '') {
            $lastEvent = 'sent';
        }
        $errMsg = in_array($lastEvent, ['bounced', 'complained', 'failed', 'canceled'], true)
            ? ('Resend event: ' . $lastEvent)
            : null;
        $upd = $pdo->prepare("UPDATE email_subscribers SET last_email_status = ?, last_email_error = ? WHERE id = ?");
        $upd->execute([mb_substr($lastEvent, 0, 30), $errMsg, $subscriberId]);
        return ['success' => true, 'status' => $lastEvent, 'message' => 'تم تحديث الحالة: ' . $lastEvent];
    }

    $msg = is_array($decoded) && !empty($decoded['message']) ? (string)$decoded['message'] : ('HTTP ' . $code);
    return ['success' => false, 'message' => 'فشل جلب الحالة: ' . $msg];
}

/**
 * Refresh recent sent/delayed Resend email statuses (up to $limit rows).
 */
function resend_refresh_recent_statuses(PDO $pdo, int $limit = 15): array
{
    $limit = max(1, min(30, $limit));
    $rows = $pdo->query("
        SELECT id FROM email_subscribers
        WHERE last_email_id IS NOT NULL AND last_email_id != ''
          AND (last_email_status IS NULL OR last_email_status IN ('sent', 'delivery_delayed'))
        ORDER BY last_email_at DESC
        LIMIT $limit
    ")->fetchAll(PDO::FETCH_COLUMN);

    if (empty($rows)) {
        return ['success' => true, 'updated' => 0, 'message' => 'لا توجد رسائل قيد الانتظار للتحديث.'];
    }

    $updated = 0;
    foreach ($rows as $sid) {
        $r = resend_refresh_email_status($pdo, (int)$sid);
        if (!empty($r['success'])) {
            $updated++;
        }
    }

    return ['success' => true, 'updated' => $updated, 'message' => 'تم تحديث حالة ' . $updated . ' رسالة من Resend.'];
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
    email_ensure_schema($pdo);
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
                        deleted_at = NULL,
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
    email_ensure_schema($pdo);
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
