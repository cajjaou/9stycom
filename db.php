<?php
require_once __DIR__ . '/errors.php';

/**
 * db.php — Database connection and helper functions.
 * This file does NOT create, alter, or migrate database tables.
 */

// Database configuration
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: '');
define('DB_USER', getenv('DB_USER') ?: '');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');

define(
    'CDN_BASE_URL',
    rtrim(getenv('CDN_BASE_URL') ?: 'https://cdn.9sty.com', '/')
);

define('IMAGE_BASE_URL', CDN_BASE_URL . '/uploads/');
define('FALLBACK_IMAGE', IMAGE_BASE_URL . 'no-images-news.webp');

define(
    'UPLOAD_DIR',
    rtrim(getenv('UPLOAD_DIR') ?: (__DIR__ . '/uploads'), '/\\')
);

/**
 * Database connection.
 * Creates one PDO connection per PHP request.
 * No migrations or database modifications.
 */
function get_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $missing = [];

    foreach (['DB_NAME', 'DB_USER', 'DB_PASS'] as $required) {
        if (constant($required) === '') {
            $missing[] = $required;
        }
    }

    if ($missing) {
        throw new RuntimeException(
            'Database configuration is missing: ' .
            implode(', ', $missing) . '.'
        );
    }

    if (
        !ctype_digit((string) DB_PORT) ||
        (int) DB_PORT < 1 ||
        (int) DB_PORT > 65535
    ) {
        throw new RuntimeException(
            'DB_PORT must be a valid TCP port number.'
        );
    }

    $dsn = 'mysql:host=' . DB_HOST .
        ';port=' . DB_PORT .
        ';dbname=' . DB_NAME .
        ';charset=' . DB_CHARSET;

    try {
        $pdo = new PDO(
            $dsn,
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    } catch (PDOException $e) {
        throw new RuntimeException(
            'MySQL connection failed: ' . $e->getMessage(),
            0,
            $e
        );
    }

    return $pdo;
}

/**
 * Settings Helper Functions
 */

function get_setting(string $key, string $default = ''): string
{
    static $settingsCache = null;

    if ($settingsCache === null) {
        $settingsCache = [];

        try {
            $pdo = get_db();

            $stmt = $pdo->query(
                "SELECT setting_key, setting_value FROM settings"
            );

            while ($row = $stmt->fetch()) {
                $settingsCache[$row['setting_key']] =
                    $row['setting_value'] ?? '';
            }
        } catch (PDOException $e) {
            // Settings table must already exist.
        }
    }

    return $settingsCache[$key] ?? $default;
}

function get_all_settings(): array
{
    $settings = [];

    try {
        $pdo = get_db();

        $stmt = $pdo->query(
            "SELECT setting_key, setting_value FROM settings"
        );

        while ($row = $stmt->fetch()) {
            $settings[$row['setting_key']] =
                $row['setting_value'] ?? '';
        }
    } catch (PDOException $e) {
        // Settings table must already exist.
    }

    return $settings;
}

function save_setting(string $key, string $value): bool
{
    try {
        $pdo = get_db();

        $stmt = $pdo->prepare("
            INSERT INTO settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE
                setting_value = VALUES(setting_value),
                updated_at = CURRENT_TIMESTAMP
        ");

        return $stmt->execute([$key, $value]);

    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Tracking Codes
 */

function render_tracking_codes(): string
{
    $html = '';

    // Google Analytics
    $ga = trim(get_setting('google_analytics_id', ''));

    if ($ga !== '') {
        if (strpos($ga, '<script') !== false) {
            $html .= "\n" . $ga . "\n";
        } else {
            $gaEsc = htmlspecialchars(
                $ga,
                ENT_QUOTES,
                'UTF-8'
            );

            $html .= '
<!-- Google Analytics -->
<script async src="https://www.googletagmanager.com/gtag/js?id=' . $gaEsc . '"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag(\'js\', new Date());
gtag(\'config\', \'' . $gaEsc . '\');
</script>
';
        }
    }

    // Facebook Pixel
    $fb = trim(get_setting('facebook_pixel_id', ''));

    if ($fb !== '') {
        if (strpos($fb, '<script') !== false) {
            $html .= "\n" . $fb . "\n";
        } else {
            $fbEsc = htmlspecialchars(
                $fb,
                ENT_QUOTES,
                'UTF-8'
            );

            $html .= '
<!-- Meta Pixel Code -->
<script>
!function(f,b,e,v,n,t,s)
{if(f.fbq)return;n=f.fbq=function(){n.callMethod?
n.callMethod.apply(n,arguments):n.queue.push(arguments)};
if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version=\'2.0\';
n.queue=[];t=b.createElement(e);t.async=!0;
t.src=v;s=b.getElementsByTagName(e)[0];
s.parentNode.insertBefore(t,s)}(window, document,\'script\',
\'https://connect.facebook.net/en_US/fbevents.js\');
fbq(\'init\', \'' . $fbEsc . '\');
fbq(\'track\', \'PageView\');
</script>
<noscript>
<img height="1" width="1" style="display:none"
src="https://www.facebook.net/tr?id=' . $fbEsc . '&ev=PageView&noscript=1"/>
</noscript>
<!-- End Meta Pixel Code -->
';
        }
    }

    return $html;
}

/**
 * Image Helpers
 */

function category_color(int $categoryId): string
{
    $palette = [
        '#7AA1A2',
        '#1B3651',
        '#4A607A',
        '#5E7D8A',
        '#3C5C77',
        '#8CA8A6'
    ];

    return $palette[$categoryId % count($palette)];
}

function post_thumb(?string $image): string
{
    return $image
        ? IMAGE_BASE_URL . $image
        : FALLBACK_IMAGE;
}

function time_ago(string $datetime): string
{
    $diff = time() - strtotime($datetime);

    if ($diff < 3600) {
        return 'منذ ' . max(1, floor($diff / 60)) . ' دقيقة';
    }

    if ($diff < 86400) {
        return 'منذ ' . floor($diff / 3600) . ' ساعة';
    }

    return 'منذ ' . floor($diff / 86400) . ' يوم';
}

/**
 * Slug Helpers
 */

function slug_is_available(
    string $slug,
    string $excludeType = '',
    ?int $excludeId = null
): bool {

    $pdo = get_db();

    $postSql = "SELECT id FROM news_posts WHERE slug = ?" .
        (
            $excludeType === 'post' && $excludeId
                ? " AND id != ?"
                : ''
        );

    $params = (
        $excludeType === 'post' && $excludeId
            ? [$slug, $excludeId]
            : [$slug]
    );

    $stmt = $pdo->prepare($postSql);
    $stmt->execute($params);

    if ($stmt->fetch()) {
        return false;
    }

    $catSql = "SELECT id FROM news_categories WHERE slug = ?" .
        (
            $excludeType === 'category' && $excludeId
                ? " AND id != ?"
                : ''
        );

    $params = (
        $excludeType === 'category' && $excludeId
            ? [$slug, $excludeId]
            : [$slug]
    );

    $stmt = $pdo->prepare($catSql);
    $stmt->execute($params);

    if ($stmt->fetch()) {
        return false;
    }

    return true;
}

/**
 * AdSense Helpers
 */

function get_adsense_ads(): array
{
    static $ads = null;

    if ($ads === null) {
        $ads = [];

        try {
            $pdo = get_db();

            $stmt = $pdo->query("
                SELECT
                    slot_name,
                    ad_client,
                    ad_slot,
                    ad_format,
                    is_active,
                    code
                FROM `9s_adsense`
                WHERE is_active = 1
            ");

            while ($row = $stmt->fetch()) {
                $ads[$row['slot_name']] = $row;
            }

        } catch (PDOException $e) {
            // AdSense table must already exist.
        }
    }

    return $ads;
}

function render_adsense(string $slotName): string
{
    $ads = get_adsense_ads();

    if (
        !isset($ads[$slotName]) ||
        !$ads[$slotName]['is_active']
    ) {
        return '';
    }

    $ad = $ads[$slotName];

    if (!empty($ad['code'])) {
        return '
        <div class="ad-unit-wrap custom-ad-slot-container">
            <span class="ad-unit-label">إعلان</span>
            ' . $ad['code'] . '
        </div>';
    }

    $client = htmlspecialchars(
        $ad['ad_client'],
        ENT_QUOTES,
        'UTF-8'
    );

    $slot = htmlspecialchars(
        $ad['ad_slot'],
        ENT_QUOTES,
        'UTF-8'
    );

    $format = htmlspecialchars(
        $ad['ad_format'],
        ENT_QUOTES,
        'UTF-8'
    );

    return '
    <div class="ad-unit-wrap adsense-slot-container">
        <span class="ad-unit-label">إعلان</span>
        <ins class="adsbygoogle"
             style="display:block"
             data-ad-client="' . $client . '"
             data-ad-slot="' . $slot . '"
             data-ad-format="' . $format . '"
             data-full-width-responsive="true"></ins>
        <script>
            (adsbygoogle = window.adsbygoogle || []).push({});
        </script>
    </div>';
}

/**
 * Social Follow Channels
 */

function render_follow_channels_box(): string
{
    $waOn = get_setting('social_whatsapp_enabled', '1') !== '0';
    $tgOn = get_setting('social_telegram_enabled', '1') !== '0';
    $gnOn = get_setting('social_google_news_enabled', '1') !== '0';

    $wa = $waOn ? trim((string) get_setting('social_whatsapp', '')) : '';
    $tg = $tgOn ? trim((string) get_setting('social_telegram', '')) : '';
    $gn = $gnOn ? trim((string) get_setting('social_google_news', '')) : '';

    if ($wa === '' && $tg === '' && $gn === '') {
        return '';
    }

    $buttons = '';

    if ($wa !== '') {
        $buttons .=
            '<a href="' .
            htmlspecialchars($wa, ENT_QUOTES, 'UTF-8') .
            '" target="_blank" rel="noopener nofollow" class="follow-ch-btn wa">' .
            '<i class="fa-brands fa-whatsapp"></i>' .
            '<span>متابعة على واتساب</span>' .
            '</a>';
    }

    if ($tg !== '') {
        $buttons .=
            '<a href="' .
            htmlspecialchars($tg, ENT_QUOTES, 'UTF-8') .
            '" target="_blank" rel="noopener nofollow" class="follow-ch-btn tg">' .
            '<i class="fa-brands fa-telegram"></i>' .
            '<span>انضم على تيليغرام</span>' .
            '</a>';
    }

    if ($gn !== '') {
        $buttons .=
            '<a href="' .
            htmlspecialchars($gn, ENT_QUOTES, 'UTF-8') .
            '" target="_blank" rel="noopener nofollow" class="follow-ch-btn gn">' .
            '<i class="fa-brands fa-google"></i>' .
            '<span>تابعنا على Google News</span>' .
            '</a>';
    }

    return '
    <div class="follow-channels-box" aria-label="تابعنا على قنواتنا">
        <div class="follow-channels-head">
            <span class="follow-channels-icon">
                <i data-lucide="bell-ring"></i>
            </span>
            <div>
                <h3>تابعنا ليصلك الجديد أولاً بأول</h3>
                <p>انضم لقنواتنا الرسمية وتوصّل بآخر أخبار المغرب فور نشرها.</p>
            </div>
        </div>
        <div class="follow-channels-grid">' .
            $buttons .
        '</div>
    </div>';
}
