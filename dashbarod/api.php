<?php
// dashboard/api.php - AJAX Backend controller
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();
header('Content-Type: application/json; charset=utf-8');

// 1) Verify Auth Status
if (!isset($_SESSION['admin_logged'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'غير مصرح بالدخول (سجل الدخول أولاً)']);
    exit;
}

require_once file_exists(__DIR__ . '/db.php') ? __DIR__ . '/db.php' : __DIR__ . '/../db.php';
require_once __DIR__ . '/../bot-guard.php';
$pdo = get_db();
bot_guard_ensure_schema($pdo);
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// Release session file lock immediately for read operations so concurrent AJAX requests execute in true parallel
if ($_SERVER['REQUEST_METHOD'] === 'GET' || strpos($action, 'analytics_') === 0 || strpos($action, 'list_') === 0 || strpos($action, 'get_') === 0) {
    session_write_close();
}

function require_valid_csrf(): void
{
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
    $incoming = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? ''));
    if ($sessionToken === '' || $incoming === '' || !hash_equals($sessionToken, $incoming)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'رمز الحماية (CSRF) غير صالح. أعد تحميل الصفحة وحاول مجدداً.']);
        exit;
    }
}

// Helper: Validate and normalize date string (Y-m-d)
function validate_date_ymd(?string $date): ?string
{
    if (!$date)
        return null;
    $d = trim($date);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d))
        return null;
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return ($dt && $dt->format('Y-m-d') === $d) ? $d : null;
}

// Helper: Calculate percentage change between current and previous periods
function calc_percentage_change($current, $previous): array
{
    $cur = (float) $current;
    $prev = (float) $previous;
    if ($prev <= 0.0) {
        if ($cur <= 0.0) {
            return ['pct' => 0.0, 'trend' => 'neutral', 'label' => '0%'];
        }
        return ['pct' => 100.0, 'trend' => 'up', 'label' => '+100%'];
    }
    $change = (($cur - $prev) / $prev) * 100.0;
    $change = round($change, 1);
    if ($change > 0) {
        return ['pct' => $change, 'trend' => 'up', 'label' => '+' . $change . '%'];
    } elseif ($change < 0) {
        return ['pct' => $change, 'trend' => 'down', 'label' => $change . '%'];
    }
    return ['pct' => 0.0, 'trend' => 'neutral', 'label' => '0%'];
}

// Helper: Detect the date column in news_tracking ('created_at' or 'clicked_at')
function get_news_tracking_date_col(PDO $pdo): string
{
    static $col = null;
    if ($col === null) {
        $col = 'created_at';
        try {
            $pdo->query("SELECT created_at FROM news_tracking LIMIT 1");
        } catch (Exception $e) {
            try {
                $pdo->query("SELECT clicked_at FROM news_tracking LIMIT 1");
                $col = 'clicked_at';
            } catch (Exception $e2) {
            }
        }
    }
    return $col;
}

// Helper: Use jb_promo_clicks (the active click-tracking table)
function get_ads_table(PDO $pdo): string
{
    return 'jb_promo_clicks';
}

// Helper: Use product_id column in jb_promo_clicks
function get_ads_source_col(PDO $pdo, string $tbl): string
{
    return 'product_id';
}

// Helper: Resolve analytics date ranges and previous comparison periods
function resolve_analytics_date_range(string $range, ?string $customStart = null, ?string $customEnd = null): array
{
    $validRanges = ['today', 'yesterday', 'this_week', 'last_week', 'this_month', 'last_month', 'last_7_days', 'last_30_days', 'custom'];
    if (!in_array($range, $validRanges, true)) {
        $range = 'last_7_days';
    }

    $now = new DateTime('now');
    $todayStr = $now->format('Y-m-d');

    switch ($range) {
        case 'today':
            $label = 'اليوم';
            $prevLabel = 'أمس';
            $currStart = $todayStr . ' 00:00:00';
            $currEnd = $todayStr . ' 23:59:59';
            $yesterdayStr = (clone $now)->modify('-1 day')->format('Y-m-d');
            $prevStart = $yesterdayStr . ' 00:00:00';
            $prevEnd = $yesterdayStr . ' 23:59:59';
            $daysCount = 1;
            break;

        case 'yesterday':
            $label = 'أمس';
            $prevLabel = 'أول أمس';
            $yesterdayStr = (clone $now)->modify('-1 day')->format('Y-m-d');
            $dayBeforeYesterdayStr = (clone $now)->modify('-2 days')->format('Y-m-d');
            $currStart = $yesterdayStr . ' 00:00:00';
            $currEnd = $yesterdayStr . ' 23:59:59';
            $prevStart = $dayBeforeYesterdayStr . ' 00:00:00';
            $prevEnd = $dayBeforeYesterdayStr . ' 23:59:59';
            $daysCount = 1;
            break;

        case 'this_week':
            $label = 'هذا الأسبوع';
            $prevLabel = 'الأسبوع السابق';
            $startWeek = (clone $now)->modify('monday this week');
            $endWeek = (clone $startWeek)->modify('+6 days');
            $currStart = $startWeek->format('Y-m-d') . ' 00:00:00';
            $currEnd = $endWeek->format('Y-m-d') . ' 23:59:59';
            $prevStartWeek = (clone $startWeek)->modify('-7 days');
            $prevEndWeek = (clone $startWeek)->modify('-1 day');
            $prevStart = $prevStartWeek->format('Y-m-d') . ' 00:00:00';
            $prevEnd = $prevEndWeek->format('Y-m-d') . ' 23:59:59';
            $daysCount = 7;
            break;

        case 'last_week':
            $label = 'الأسبوع الماضي';
            $prevLabel = 'الأسبوع قبل الماضي';
            $mondayLastWeek = (clone $now)->modify('monday last week');
            $sundayLastWeek = (clone $mondayLastWeek)->modify('+6 days');
            $currStart = $mondayLastWeek->format('Y-m-d') . ' 00:00:00';
            $currEnd = $sundayLastWeek->format('Y-m-d') . ' 23:59:59';
            $mondayTwoWeeksAgo = (clone $mondayLastWeek)->modify('-7 days');
            $sundayTwoWeeksAgo = (clone $mondayLastWeek)->modify('-1 day');
            $prevStart = $mondayTwoWeeksAgo->format('Y-m-d') . ' 00:00:00';
            $prevEnd = $sundayTwoWeeksAgo->format('Y-m-d') . ' 23:59:59';
            $daysCount = 7;
            break;

        case 'this_month':
            $label = 'هذا الشهر';
            $prevLabel = 'الشهر السابق';
            $startMonth = new DateTime($now->format('Y-m-01'));
            $endMonth = new DateTime($now->format('Y-m-t'));
            $currStart = $startMonth->format('Y-m-d') . ' 00:00:00';
            $currEnd = $endMonth->format('Y-m-d') . ' 23:59:59';
            $prevStartMonth = (clone $startMonth)->modify('-1 month');
            $prevEndMonth = new DateTime($prevStartMonth->format('Y-m-t'));
            $prevStart = $prevStartMonth->format('Y-m-d') . ' 00:00:00';
            $prevEnd = $prevEndMonth->format('Y-m-d') . ' 23:59:59';
            $daysCount = (int) $now->format('t');
            break;

        case 'last_month':
            $label = 'الشهر الماضي';
            $prevLabel = 'الشهر قبل الماضي';
            $startLastMonth = (clone $now)->modify('first day of last month');
            $endLastMonth = (clone $now)->modify('last day of last month');
            $currStart = $startLastMonth->format('Y-m-d') . ' 00:00:00';
            $currEnd = $endLastMonth->format('Y-m-d') . ' 23:59:59';
            $startMonthBefore = (clone $startLastMonth)->modify('-1 month');
            $endMonthBefore = new DateTime($startMonthBefore->format('Y-m-t'));
            $prevStart = $startMonthBefore->format('Y-m-d') . ' 00:00:00';
            $prevEnd = $endMonthBefore->format('Y-m-d') . ' 23:59:59';
            $daysCount = (int) $startLastMonth->format('t');
            break;

        case 'last_30_days':
            $label = 'آخر 30 يوماً';
            $prevLabel = 'الـ 30 يوماً السابقة';
            $start30 = (clone $now)->modify('-29 days');
            $currStart = $start30->format('Y-m-d') . ' 00:00:00';
            $currEnd = $todayStr . ' 23:59:59';
            $prevStart30 = (clone $start30)->modify('-30 days');
            $prevEnd30 = (clone $start30)->modify('-1 day');
            $prevStart = $prevStart30->format('Y-m-d') . ' 00:00:00';
            $prevEnd = $prevEnd30->format('Y-m-d') . ' 23:59:59';
            $daysCount = 30;
            break;

        case 'custom':
            $validStart = validate_date_ymd($customStart);
            $validEnd = validate_date_ymd($customEnd);
            if (!$validStart || !$validEnd || $validStart > $validEnd) {
                return resolve_analytics_date_range('last_7_days');
            }
            $startDate = new DateTime($validStart);
            $endDate = new DateTime($validEnd);
            $diffSeconds = $endDate->getTimestamp() - $startDate->getTimestamp();
            $daysCount = max(1, (int) round($diffSeconds / 86400) + 1);
            if ($daysCount > 366) {
                $daysCount = 366;
                $startDate = (clone $endDate)->modify('-365 days');
                $validStart = $startDate->format('Y-m-d');
            }
            $label = "فترة مخصصة ($validStart إلى $validEnd)";
            $prevLabel = "الفترة السابقة المماثلة ($daysCount يوماً)";
            $currStart = $validStart . ' 00:00:00';
            $currEnd = $validEnd . ' 23:59:59';
            $prevEndDate = (clone $startDate)->modify('-1 day');
            $prevStartDate = (clone $prevEndDate)->modify('-' . ($daysCount - 1) . ' days');
            $prevStart = $prevStartDate->format('Y-m-d') . ' 00:00:00';
            $prevEnd = $prevEndDate->format('Y-m-d') . ' 23:59:59';
            break;

        case 'last_7_days':
        default:
            $range = 'last_7_days';
            $label = 'آخر 7 أيام';
            $prevLabel = 'الـ 7 أيام السابقة';
            $start7 = (clone $now)->modify('-6 days');
            $currStart = $start7->format('Y-m-d') . ' 00:00:00';
            $currEnd = $todayStr . ' 23:59:59';
            $prevStart7 = (clone $start7)->modify('-7 days');
            $prevEnd7 = (clone $start7)->modify('-1 day');
            $prevStart = $prevStart7->format('Y-m-d') . ' 00:00:00';
            $prevEnd = $prevEnd7->format('Y-m-d') . ' 23:59:59';
            $daysCount = 7;
            break;
    }

    return [
        'range' => $range,
        'label' => $label,
        'prev_label' => $prevLabel,
        'days_count' => $daysCount,
        'curr_start' => $currStart,
        'curr_end' => $currEnd,
        'curr_start_d' => substr($currStart, 0, 10),
        'curr_end_d' => substr($currEnd, 0, 10),
        'prev_start' => $prevStart,
        'prev_end' => $prevEnd,
        'prev_start_d' => substr($prevStart, 0, 10),
        'prev_end_d' => substr($prevEnd, 0, 10),
    ];
}

// Helper: Handle file upload to root uploads folder
function handle_image_upload($file_key, bool $allowSvg = false)
{
    if (!isset($_FILES[$file_key]) || $_FILES[$file_key]['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $file = $_FILES[$file_key];
    if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024 || !is_uploaded_file($file['tmp_name'])) {
        throw new Exception('الصورة كبيرة بزاف أو غير صالحة. الحد الأقصى 5MB.');
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if ($allowSvg) {
        $allowed[] = 'svg';
    }
    if (!in_array($ext, $allowed, true)) {
        throw new Exception('نوع الملف غير مدعوم. الصيغ المسموحة: ' . implode(', ', $allowed));
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if ($allowSvg && $ext === 'svg') {
        $svgContent = (string) file_get_contents($file['tmp_name']);
        if (
            stripos($svgContent, '<svg') === false ||
            preg_match('/<script\b|on\w+\s*=|javascript:/i', $svgContent)
        ) {
            throw new Exception('ملف SVG غير صالح أو يحتوي على وسوم غير مسموحة.');
        }
    } else {
        $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!in_array($mime, $allowedMime, true) || @getimagesize($file['tmp_name']) === false) {
            throw new Exception('محتوى الملف ليس صورة صالحة.');
        }
    }

    $filename = time() . '_' . substr(md5(uniqid()), 0, 8) . '.' . $ext;
    $target_dir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR;
    $created = is_dir($target_dir) || @mkdir($target_dir, 0755, true);
    $parentDir = dirname($target_dir);

    $diagnostic = [
        'upload_dir' => $target_dir,
        'directory_exists' => is_dir($target_dir),
        'directory_writable' => is_dir($target_dir) && is_writable($target_dir),
        'parent_exists' => is_dir($parentDir),
        'parent_writable' => is_dir($parentDir) && is_writable($parentDir),
        'mkdir_succeeded' => $created,
    ];

    if (!$created || !is_dir($target_dir) || !is_writable($target_dir)) {
        error_log('[image-upload-diagnostic] ' . json_encode($diagnostic));
        throw new Exception('فشل رفع الصورة. شوف image-upload-diagnostic فـ Coolify logs.');
    }

    if (move_uploaded_file($file['tmp_name'], $target_dir . $filename)) {
        return $filename;
    }
    return null;
}

// Helper: Download image from external URL to uploads folder and return filename
function handle_image_from_url($url): ?string
{
    $url = trim($url);
    if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
        return null;
    }

    // If already on our CDN / uploads folder, just return the filename
    $cdnPrefix = IMAGE_BASE_URL;
    if (strpos($url, $cdnPrefix) === 0) {
        $basename = basename(parse_url($url, PHP_URL_PATH));
        if (!empty($basename)) {
            return $basename;
        }
    }

    $target_dir = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR;
    if (!is_dir($target_dir) && !@mkdir($target_dir, 0755, true) && !is_dir($target_dir)) {
        return null;
    }
    if (!is_writable($target_dir)) return null;

    $data = null;
    $mimeType = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        $data = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $mimeType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        if ($httpCode !== 200 || empty($data)) {
            return null;
        }
    } else {
        $opts = [
            'http' => [
                'method' => 'GET',
                'timeout' => 20,
                'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\n"
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true
            ]
        ];
        $context = stream_context_create($opts);
        $data = @file_get_contents($url, false, $context);
        if ($data === false || empty($data)) {
            return null;
        }
    }

    $imageInfo = @getimagesizefromstring($data);
    if (!$imageInfo || empty($imageInfo['mime'])) return null;
    $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    $mime = strtolower($imageInfo['mime']);
    if (!isset($mimeMap[$mime])) return null;
    $ext = $mimeMap[$mime];

    $filename = time() . '_' . substr(md5(uniqid()), 0, 8) . '.' . $ext;
    if (file_put_contents($target_dir . $filename, $data) !== false) {
        return $filename;
    }

    return null;
}

// Helper: Unique post slug generator
/**
 * Extract title, description, and thumbnail URL from a YouTube / Shorts video ID.
 */
function fetch_youtube_short_metadata(string $videoId): array
{
    $title = '';
    $description = '';
    $thumbUrl = "https://i.ytimg.com/vi/{$videoId}/hqdefault.jpg";

    // 1) Try oEmbed for clean title & thumbnail
    $oembedUrl = 'https://www.youtube.com/oembed?url=' . urlencode("https://www.youtube.com/watch?v={$videoId}") . '&format=json';
    $ch = curl_init($oembedUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; 9styBot/1.0)',
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $oeRaw = curl_exec($ch);
    $oeCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($oeCode === 200 && is_string($oeRaw)) {
        $oe = json_decode($oeRaw, true);
        if (is_array($oe)) {
            $title = trim((string) ($oe['title'] ?? ''));
            if (!empty($oe['thumbnail_url'])) {
                $thumbUrl = (string) $oe['thumbnail_url'];
            }
        }
    }

    // 2) Fetch watch page to grab full description (shortDescription or meta description)
    $watchUrl = "https://www.youtube.com/watch?v={$videoId}";
    $ch2 = curl_init($watchUrl);
    curl_setopt_array($ch2, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTPHEADER => ['Accept-Language: ar,en;q=0.9'],
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36',
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $html = curl_exec($ch2);
    curl_close($ch2);

    if (is_string($html) && $html !== '') {
        if ($title === '' && preg_match('/<meta\s+property=["\']og:title["\']\s+content=["\']([^"\']+)["\']/i', $html, $m)) {
            $title = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if (preg_match('/"shortDescription":"((?:[^"\\\\]|\\\\.)*)"/', $html, $m)) {
            $decoded = json_decode('"' . $m[1] . '"');
            if (is_string($decoded)) {
                $description = trim($decoded);
            }
        }
        if ($description === '' && preg_match('/<meta\s+name=["\']description["\']\s+content=["\']([^"\']+)["\']/i', $html, $m)) {
            $description = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    return [
        'title' => trim($title),
        'description' => trim($description),
        'thumbnail_url' => $thumbUrl,
    ];
}

function generate_post_slug($title, $pdo, $postId = null)
{
    $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $title);
    $slug = trim($slug, '-');
    $slug = mb_strtolower($slug, 'UTF-8');
    if (empty($slug)) {
        $slug = 'post-' . rand(100, 999);
    }

    $originalSlug = $slug;
    $i = 1;
    do {
        if ($postId) {
            $stmt = $pdo->prepare("SELECT id FROM news_posts WHERE slug = ? AND id != ?");
            $stmt->execute([$slug, $postId]);
        } else {
            $stmt = $pdo->prepare("SELECT id FROM news_posts WHERE slug = ?");
            $stmt->execute([$slug]);
        }
        $exists = $stmt->fetch();
        if ($exists) {
            $slug = $originalSlug . '-' . $i;
            $i++;
        }
    } while ($exists);
    return $slug;
}
function generate_banner_slug(PDO $pdo): string
{
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    do {
        $slug = '';
        for ($i = 0; $i < 12; $i++) {
            $slug .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $stmt = $pdo->prepare("SELECT 1 FROM 9s_custom_banners WHERE slug = ? LIMIT 1");
        $stmt->execute([$slug]);
    } while ($stmt->fetch());
    return $slug;
}
// Helper: Unique category slug generator
function generate_cat_slug($name, $pdo, $catId = null)
{
    $slug = preg_replace('/[^\p{L}\p{N}]+/u', '-', $name);
    $slug = trim($slug, '-');
    $slug = mb_strtolower($slug, 'UTF-8');
    if (empty($slug)) {
        $slug = 'category-' . rand(100, 999);
    }

    $originalSlug = $slug;
    $i = 1;
    do {
        if ($catId) {
            $stmt = $pdo->prepare("SELECT id FROM news_categories WHERE slug = ? AND id != ?");
            $stmt->execute([$slug, $catId]);
        } else {
            $stmt = $pdo->prepare("SELECT id FROM news_categories WHERE slug = ?");
            $stmt->execute([$slug]);
        }
        $exists = $stmt->fetch();
        if ($exists) {
            $slug = $originalSlug . '-' . $i;
            $i++;
        }
    } while ($exists);
    return $slug;
}

/**
 * Resolve all banner IDs/slugs (Custom Banners + JanaBio Products) to human-readable metadata.
 */
function get_banner_catalog_map(PDO $pdo): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $map = [];
    try {
        $rows = $pdo->query("SELECT id, slug, name, image, url, price, promo_price, is_active, created_at FROM 9s_custom_banners WHERE deleted_at IS NULL")->fetchAll();
        foreach ($rows as $b) {
            $img = trim((string) ($b['image'] ?? ''));
            if ($img !== '' && !preg_match('#^https?://#i', $img)) {
                $img = IMAGE_BASE_URL . ltrim($img, '/');
            }
            $entry = [
                'id'          => (string) ($b['slug'] ?: ('cb_' . $b['id'])),
                'db_id'       => (int) $b['id'],
                'slug'        => (string) ($b['slug'] ?? ''),
                'name'        => (string) $b['name'],
                'image'       => $img,
                'url'         => (string) ($b['url'] ?? ''),
                'price'       => $b['price'],
                'promo_price' => $b['promo_price'],
                'is_active'   => (int) $b['is_active'],
                'type'        => 'custom',
                'type_label'  => 'بنر مخصص',
            ];
            if (!empty($b['slug'])) {
                $map[(string) $b['slug']] = $entry;
            }
            $map['cb_' . $b['id']] = $entry;
        }
    } catch (Exception $e) {
    }

    try {
        if (file_exists(__DIR__ . '/../janabio-products.php')) {
            require_once __DIR__ . '/../janabio-products.php';
            $jbProducts = get_janabio_products(false);
            foreach ($jbProducts as $jp) {
                if (!empty($jp['is_custom'])) {
                    continue;
                }
                $pid = (string) ($jp['id'] ?? '');
                if ($pid === '') {
                    continue;
                }
                $map[$pid] = [
                    'id'          => $pid,
                    'db_id'       => null,
                    'slug'        => $pid,
                    'name'        => (string) ($jp['name'] ?? ('JanaBio #' . $pid)),
                    'image'       => (string) ($jp['image'] ?? ''),
                    'url'         => (string) ($jp['url'] ?? ''),
                    'price'       => $jp['price'] ?? null,
                    'promo_price' => $jp['promo_price'] ?? null,
                    'is_active'   => !empty($jp['in_stock']) ? 1 : 0,
                    'type'        => 'janabio',
                    'type_label'  => 'JanaBio',
                ];
            }
        }
    } catch (Exception $e) {
    }

    return $map;
}

try {
    switch ($action) {

        // ================= ANALYTICS: OVERVIEW & KPIS =================
        case 'analytics_overview':
            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);

            $c_start = $dateInfo['curr_start'];
            $c_end = $dateInfo['curr_end'];
            $p_start = $dateInfo['prev_start'];
            $p_end = $dateInfo['prev_end'];
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];
            $p_start_d = $dateInfo['prev_start_d'];
            $p_end_d = $dateInfo['prev_end_d'];

            $trackCol = get_news_tracking_date_col($pdo);
            $adsTbl = get_ads_table($pdo);
            $adsCol = get_ads_source_col($pdo, $adsTbl);
            $jbBotFilter = bot_sql_exclude_condition();
            $ntBotFilter = bot_sql_exclude_condition('t');
            $bannerMap = get_banner_catalog_map($pdo);

            // 1. Regular Articles (post_type = 'article' or NULL/'') & Short Posts (post_type = 'post')
            $total_posts = 0;
            $total_published = 0;
            $total_draft = 0;
            $total_archived = 0;
            $total_views = 0;
            $avg_views = 0;
            $max_views = 0;
            $curr_new_posts = 0;
            $prev_new_posts = 0;

            $short_posts_total = 0;
            $short_posts_published = 0;
            $short_posts_views = 0;
            $curr_new_short_posts = 0;
            $prev_new_short_posts = 0;

            try {
                $pStmt = $pdo->prepare("
                    SELECT 
                        SUM(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') THEN 1 ELSE 0 END) AS total,
                        SUM(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') AND status = 'published' THEN 1 ELSE 0 END) AS published,
                        SUM(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') AND status = 'draft' THEN 1 ELSE 0 END) AS draft,
                        SUM(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') AND status = 'archived' THEN 1 ELSE 0 END) AS archived,
                        COALESCE(SUM(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') THEN views ELSE 0 END), 0) AS total_views,
                        COALESCE(AVG(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') THEN views END), 0) AS avg_views,
                        COALESCE(MAX(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') THEN views END), 0) AS max_views,
                        SUM(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') AND created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_new,
                        SUM(CASE WHEN (post_type = 'article' OR post_type IS NULL OR post_type = '') AND created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_new,
                        SUM(CASE WHEN post_type = 'post' THEN 1 ELSE 0 END) AS sp_total,
                        SUM(CASE WHEN post_type = 'post' AND status = 'published' THEN 1 ELSE 0 END) AS sp_published,
                        COALESCE(SUM(CASE WHEN post_type = 'post' THEN views ELSE 0 END), 0) AS sp_views,
                        SUM(CASE WHEN post_type = 'post' AND created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS sp_curr_new,
                        SUM(CASE WHEN post_type = 'post' AND created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS sp_prev_new
                    FROM news_posts
                    WHERE deleted_at IS NULL
                ");
                $pStmt->execute([$c_start, $c_end, $p_start, $p_end, $c_start, $c_end, $p_start, $p_end]);
                $pData = $pStmt->fetch() ?: [];

                $total_posts = (int) ($pData['total'] ?? 0);
                $total_published = (int) ($pData['published'] ?? 0);
                $total_draft = (int) ($pData['draft'] ?? 0);
                $total_archived = (int) ($pData['archived'] ?? 0);
                $total_views = (int) ($pData['total_views'] ?? 0);
                $avg_views = (float) ($pData['avg_views'] ?? 0);
                $max_views = (int) ($pData['max_views'] ?? 0);
                $curr_new_posts = (int) ($pData['curr_new'] ?? 0);
                $prev_new_posts = (int) ($pData['prev_new'] ?? 0);

                $short_posts_total = (int) ($pData['sp_total'] ?? 0);
                $short_posts_published = (int) ($pData['sp_published'] ?? 0);
                $short_posts_views = (int) ($pData['sp_views'] ?? 0);
                $curr_new_short_posts = (int) ($pData['sp_curr_new'] ?? 0);
                $prev_new_short_posts = (int) ($pData['sp_prev_new'] ?? 0);
            } catch (Exception $e) {
            }

            // 2. Human Visitors & Page Visits (from site_visits — 100% bot-free)
            $curr_unique_visitors = 0;
            $prev_unique_visitors = 0;
            $curr_total_visits = 0;
            $prev_total_visits = 0;
            $curr_article_visits = 0;
            $prev_article_visits = 0;
            $curr_short_post_visits = 0;
            $prev_short_post_visits = 0;
            $curr_home_visits = 0;
            $curr_category_visits = 0;
            $all_time_site_visits = 0;
            $today_visitors = 0;
            $today_visits = 0;

            try {
                $all_time_site_visits = (int) $pdo->query("SELECT COUNT(*) FROM site_visits")->fetchColumn();
                $svStmt = $pdo->prepare("
                    SELECT
                        COUNT(DISTINCT CASE WHEN visit_date BETWEEN ? AND ? THEN visitor_hash END) AS curr_uv,
                        COUNT(DISTINCT CASE WHEN visit_date BETWEEN ? AND ? THEN visitor_hash END) AS prev_uv,
                        SUM(CASE WHEN visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_tv,
                        SUM(CASE WHEN visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_tv,
                        SUM(CASE WHEN page_type = 'article' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_art,
                        SUM(CASE WHEN page_type = 'article' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_art,
                        SUM(CASE WHEN page_type = 'short_post' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_sp,
                        SUM(CASE WHEN page_type = 'short_post' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_sp,
                        SUM(CASE WHEN page_type = 'home' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_home,
                        SUM(CASE WHEN page_type = 'category' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_cat
                    FROM site_visits
                    WHERE visit_date BETWEEN ? AND ?
                ");
                $svStmt->execute([
                    $c_start_d, $c_end_d, $p_start_d, $p_end_d,
                    $c_start_d, $c_end_d, $p_start_d, $p_end_d,
                    $c_start_d, $c_end_d, $p_start_d, $p_end_d,
                    $c_start_d, $c_end_d, $p_start_d, $p_end_d,
                    $c_start_d, $c_end_d,
                    $c_start_d, $c_end_d,
                    min($c_start_d, $p_start_d), max($c_end_d, $p_end_d)
                ]);
                $svData = $svStmt->fetch() ?: [];
                $curr_unique_visitors = (int) ($svData['curr_uv'] ?? 0);
                $prev_unique_visitors = (int) ($svData['prev_uv'] ?? 0);
                $curr_total_visits = (int) ($svData['curr_tv'] ?? 0);
                $prev_total_visits = (int) ($svData['prev_tv'] ?? 0);
                $curr_article_visits = (int) ($svData['curr_art'] ?? 0);
                $prev_article_visits = (int) ($svData['prev_art'] ?? 0);
                $curr_short_post_visits = (int) ($svData['curr_sp'] ?? 0);
                $prev_short_post_visits = (int) ($svData['prev_sp'] ?? 0);
                $curr_home_visits = (int) ($svData['curr_home'] ?? 0);
                $curr_category_visits = (int) ($svData['curr_cat'] ?? 0);

                $todayRow = $pdo->query("SELECT COUNT(DISTINCT visitor_hash) AS uv, COUNT(*) AS tv FROM site_visits WHERE visit_date = CURDATE()")->fetch() ?: [];
                $today_visitors = (int) ($todayRow['uv'] ?? 0);
                $today_visits = (int) ($todayRow['tv'] ?? 0);
            } catch (Exception $e) {
            }

            // Legacy news_tracking (filtered from bots) for share/short-link clicks & historical fallback
            $total_nt_visits = 0;
            $curr_nt_visits = 0;
            $prev_nt_visits = 0;
            try {
                $total_nt_visits = (int) $pdo->query("SELECT COUNT(*) FROM news_tracking t WHERE $ntBotFilter")->fetchColumn();
                $vStmt = $pdo->prepare("
                    SELECT 
                        SUM(CASE WHEN t.$trackCol BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_v,
                        SUM(CASE WHEN t.$trackCol BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_v
                    FROM news_tracking t
                    WHERE t.$trackCol BETWEEN ? AND ? AND $ntBotFilter
                ");
                $vStmt->execute([$c_start, $c_end, $p_start, $p_end, min($c_start, $p_start), max($c_end, $p_end)]);
                $vData = $vStmt->fetch() ?: [];
                $curr_nt_visits = (int) ($vData['curr_v'] ?? 0);
                $prev_nt_visits = (int) ($vData['prev_v'] ?? 0);
            } catch (Exception $e) {
            }

            $display_period_visits = $curr_total_visits > 0 ? $curr_total_visits : $curr_nt_visits;
            $display_prev_visits = $prev_total_visits > 0 ? $prev_total_visits : $prev_nt_visits;
            $visits_change = calc_percentage_change($display_period_visits, $display_prev_visits);

            // 3. Ad & Banner Clicks (From jb_promo_clicks — bot-filtered)
            $total_ad_clicks = 0;
            $curr_ad_clicks = 0;
            $prev_ad_clicks = 0;
            $top_ad_source = '—';
            $top_banner_name = '—';
            try {
                $total_ad_clicks = (int) $pdo->query("SELECT COUNT(*) FROM `$adsTbl` WHERE $jbBotFilter")->fetchColumn();
                $aStmt = $pdo->prepare("
                    SELECT 
                        SUM(CASE WHEN clicked_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_a,
                        SUM(CASE WHEN clicked_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_a
                    FROM `$adsTbl`
                    WHERE clicked_at BETWEEN ? AND ? AND $jbBotFilter
                ");
                $aStmt->execute([$c_start, $c_end, $p_start, $p_end, min($c_start, $p_start), max($c_end, $p_end)]);
                $aData = $aStmt->fetch() ?: [];
                $curr_ad_clicks = (int) ($aData['curr_a'] ?? 0);
                $prev_ad_clicks = (int) ($aData['prev_a'] ?? 0);

                $topStmt = $pdo->prepare("
                    SELECT COALESCE(NULLIF(`$adsCol`, ''), 'بدون مصدر') AS src, COUNT(*) AS c 
                    FROM `$adsTbl` 
                    WHERE clicked_at BETWEEN ? AND ? AND $jbBotFilter 
                    GROUP BY src 
                    ORDER BY c DESC 
                    LIMIT 1
                ");
                $topStmt->execute([$c_start, $c_end]);
                $topPid = $topStmt->fetchColumn();
                if ($topPid) {
                    $top_ad_source = $topPid;
                    $top_banner_name = $bannerMap[$topPid]['name'] ?? $topPid;
                }
            } catch (Exception $e) {
            }
            $ad_clicks_change = calc_percentage_change($curr_ad_clicks, $prev_ad_clicks);

            // 4. Comments
            $total_comments = 0;
            $curr_comments = 0;
            $prev_comments = 0;
            $curr_approved_comments = 0;
            $curr_hidden_comments = 0;
            $curr_replies = 0;
            try {
                $total_comments = (int) $pdo->query("SELECT COUNT(*) FROM news_comments WHERE deleted_at IS NULL")->fetchColumn();
                $cStmt = $pdo->prepare("
                    SELECT 
                        SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_c,
                        SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_c,
                        SUM(CASE WHEN (status = 'approved' OR status IS NULL) AND created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_app,
                        SUM(CASE WHEN status = 'hidden' AND created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_hid,
                        SUM(CASE WHEN parent_id IS NOT NULL AND parent_id > 0 AND created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_rep
                    FROM news_comments
                    WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?
                ");
                $cStmt->execute([$c_start, $c_end, $p_start, $p_end, $c_start, $c_end, $c_start, $c_end, $c_start, $c_end, min($c_start, $p_start), max($c_end, $p_end)]);
                $cData = $cStmt->fetch() ?: [];
                $curr_comments = (int) ($cData['curr_c'] ?? 0);
                $prev_comments = (int) ($cData['prev_c'] ?? 0);
                $curr_approved_comments = (int) ($cData['curr_app'] ?? 0);
                $curr_hidden_comments = (int) ($cData['curr_hid'] ?? 0);
                $curr_replies = (int) ($cData['curr_rep'] ?? 0);
            } catch (Exception $e) {
            }

            // 5. Short Links & Clicks (bot-filtered from news_tracking)
            $total_short_links = 0;
            $total_link_clicks = 0;
            $curr_short_links = 0;
            $prev_short_links = 0;
            try {
                $total_short_links = (int) $pdo->query("SELECT COUNT(*) FROM short_links WHERE deleted_at IS NULL")->fetchColumn();
                $total_link_clicks = (int) $pdo->query("
                    SELECT COUNT(*)
                    FROM news_tracking t
                    INNER JOIN short_links s
                        ON s.short_code COLLATE utf8mb4_unicode_ci = t.short_code COLLATE utf8mb4_unicode_ci
                    WHERE s.deleted_at IS NULL AND $ntBotFilter
                ")->fetchColumn();

                $slStmt = $pdo->prepare("
                    SELECT
                        SUM(CASE WHEN t.$trackCol BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_sl,
                        SUM(CASE WHEN t.$trackCol BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_sl
                    FROM news_tracking t
                    INNER JOIN short_links s
                        ON s.short_code COLLATE utf8mb4_unicode_ci = t.short_code COLLATE utf8mb4_unicode_ci
                    WHERE s.deleted_at IS NULL AND t.$trackCol BETWEEN ? AND ? AND $ntBotFilter
                ");
                $slStmt->execute([$c_start, $c_end, $p_start, $p_end, min($c_start, $p_start), max($c_end, $p_end)]);
                $slPeriod = $slStmt->fetch() ?: [];
                $curr_short_links = (int) ($slPeriod['curr_sl'] ?? 0);
                $prev_short_links = (int) ($slPeriod['prev_sl'] ?? 0);
            } catch (Exception $e) {
            }

            // Combined Shorts metrics (Short Posts + Short Links)
            $curr_shorts_total_visits = $curr_short_post_visits + $curr_short_links;
            $prev_shorts_total_visits = $prev_short_post_visits + $prev_short_links;

            // 6. Bots & Firewall Summary (from bot_logs & bot_rules)
            $bots_total = 0;
            $bots_prev_total = 0;
            $bots_good = 0;
            $bots_blocked = 0;
            $bots_suspicious = 0;
            $bots_all_time_blocked = 0;
            $bots_active_rules = 0;
            try {
                $bStmt = $pdo->prepare("
                    SELECT
                        SUM(CASE WHEN visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_all,
                        SUM(CASE WHEN visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_all,
                        SUM(CASE WHEN classification = 'good_bot' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_good,
                        SUM(CASE WHEN action_taken = 'blocked' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_blocked,
                        SUM(CASE WHEN classification = 'suspicious_bot' AND action_taken = 'allowed' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_susp
                    FROM bot_logs
                    WHERE visit_date BETWEEN ? AND ?
                ");
                $bStmt->execute([
                    $c_start_d, $c_end_d, $p_start_d, $p_end_d,
                    $c_start_d, $c_end_d, $c_start_d, $c_end_d, $c_start_d, $c_end_d,
                    min($c_start_d, $p_start_d), max($c_end_d, $p_end_d)
                ]);
                $bData = $bStmt->fetch() ?: [];
                $bots_total = (int) ($bData['curr_all'] ?? 0);
                $bots_prev_total = (int) ($bData['prev_all'] ?? 0);
                $bots_good = (int) ($bData['curr_good'] ?? 0);
                $bots_blocked = (int) ($bData['curr_blocked'] ?? 0);
                $bots_suspicious = (int) ($bData['curr_susp'] ?? 0);

                $bots_all_time_blocked = (int) $pdo->query("SELECT COUNT(*) FROM bot_logs WHERE action_taken = 'blocked'")->fetchColumn();
                $bots_active_rules = (int) $pdo->query("SELECT COUNT(*) FROM bot_rules WHERE is_active = 1")->fetchColumn();
            } catch (Exception $e) {
            }

            // 7. Users
            $total_users = 0;
            $admin_users = 0;
            $editor_users = 0;
            $curr_new_users = 0;
            $prev_new_users = 0;
            try {
                $uStmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) AS total,
                        SUM(CASE WHEN role = 1 THEN 1 ELSE 0 END) AS admins,
                        SUM(CASE WHEN role = 0 THEN 1 ELSE 0 END) AS editors,
                        SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_u,
                        SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_u
                    FROM 9s_users
                ");
                $uStmt->execute([$c_start, $c_end, $p_start, $p_end]);
                $uData = $uStmt->fetch() ?: [];
                $total_users = (int) ($uData['total'] ?? 0);
                $admin_users = (int) ($uData['admins'] ?? 0);
                $editor_users = (int) ($uData['editors'] ?? 0);
                $curr_new_users = (int) ($uData['curr_u'] ?? 0);
                $prev_new_users = (int) ($uData['prev_u'] ?? 0);
            } catch (Exception $e) {
            }

            // 8. Categories & Monetization
            $total_categories = 0;
            $active_categories = 0;
            try {
                $catData = $pdo->query("SELECT COUNT(*) as total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active FROM news_categories")->fetch();
                $total_categories = (int) ($catData['total'] ?? 0);
                $active_categories = (int) ($catData['active'] ?? 0);
            } catch (Exception $e) {
            }

            $active_banners = 0;
            $total_banners = 0;
            try {
                $bData = $pdo->query("SELECT COUNT(*) as total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active FROM 9s_custom_banners WHERE deleted_at IS NULL")->fetch();
                $total_banners = (int) ($bData['total'] ?? 0);
                $active_banners = (int) ($bData['active'] ?? 0);
            } catch (Exception $e) {
            }

            $active_adsense = 0;
            try {
                $active_adsense = (int) $pdo->query("SELECT COUNT(*) FROM 9s_adsense WHERE is_active = 1")->fetchColumn();
            } catch (Exception $e) {
            }

            // 9. Geo & Top Traffic Source (combined site_visits + news_tracking, bot-filtered)
            $top_country = 'المغرب';
            $top_country_visits = 0;
            $unique_countries = 0;
            $top_source = 'direct';
            $top_source_visits = 0;
            try {
                $gStmt = $pdo->prepare("
                    SELECT country, SUM(c) AS cnt FROM (
                        SELECT country, COUNT(*) AS c FROM site_visits WHERE country IS NOT NULL AND country != '' AND visit_date BETWEEN ? AND ? GROUP BY country
                        UNION ALL
                        SELECT country, COUNT(*) AS c FROM news_tracking t WHERE country IS NOT NULL AND country != '' AND t.$trackCol BETWEEN ? AND ? AND $ntBotFilter GROUP BY country
                    ) geo
                    GROUP BY country ORDER BY cnt DESC LIMIT 1
                ");
                $gStmt->execute([$c_start_d, $c_end_d, $c_start, $c_end]);
                $gRow = $gStmt->fetch();
                if ($gRow) {
                    $top_country = $gRow['country'];
                    $top_country_visits = (int) $gRow['cnt'];
                }

                $gStmt2 = $pdo->prepare("
                    SELECT COUNT(DISTINCT country) FROM (
                        SELECT country FROM site_visits WHERE country IS NOT NULL AND country != '' AND visit_date BETWEEN ? AND ?
                        UNION
                        SELECT country FROM news_tracking t WHERE country IS NOT NULL AND country != '' AND t.$trackCol BETWEEN ? AND ? AND $ntBotFilter
                    ) gc
                ");
                $gStmt2->execute([$c_start_d, $c_end_d, $c_start, $c_end]);
                $unique_countries = (int) $gStmt2->fetchColumn();

                $srcStmt = $pdo->prepare("
                    SELECT COALESCE(NULLIF(source_domain, ''), 'direct') AS src, COUNT(*) AS c
                    FROM site_visits
                    WHERE visit_date BETWEEN ? AND ? AND source_domain != 'internal'
                    GROUP BY src ORDER BY c DESC LIMIT 1
                ");
                $srcStmt->execute([$c_start_d, $c_end_d]);
                $srcRow = $srcStmt->fetch();
                if ($srcRow) {
                    $top_source = $srcRow['src'];
                    $top_source_visits = (int) $srcRow['c'];
                }
            } catch (Exception $e) {
            }

            // 10. Sparklines
            $visitSparkRaw = [];
            $visitorSparkRaw = [];
            $botsBlockedSparkRaw = [];
            try {
                $s = $pdo->prepare("SELECT visit_date, COUNT(*) as cnt FROM site_visits WHERE visit_date BETWEEN ? AND ? GROUP BY visit_date ORDER BY visit_date ASC");
                $s->execute([$c_start_d, $c_end_d]);
                $visitSparkRaw = $s->fetchAll(PDO::FETCH_KEY_PAIR);

                $s2 = $pdo->prepare("SELECT visit_date, COUNT(DISTINCT visitor_hash) as cnt FROM site_visits WHERE visit_date BETWEEN ? AND ? GROUP BY visit_date ORDER BY visit_date ASC");
                $s2->execute([$c_start_d, $c_end_d]);
                $visitorSparkRaw = $s2->fetchAll(PDO::FETCH_KEY_PAIR);

                $s3 = $pdo->prepare("SELECT visit_date, SUM(CASE WHEN action_taken = 'blocked' THEN 1 ELSE 0 END) as cnt FROM bot_logs WHERE visit_date BETWEEN ? AND ? GROUP BY visit_date ORDER BY visit_date ASC");
                $s3->execute([$c_start_d, $c_end_d]);
                $botsBlockedSparkRaw = $s3->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (Exception $e) {
            }

            $postSparkRaw = [];
            try {
                $s = $pdo->prepare("SELECT DATE(created_at) as day, COUNT(*) as cnt FROM news_posts WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY day ASC");
                $s->execute([$c_start, $c_end]);
                $postSparkRaw = $s->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (Exception $e) {
            }

            $cmtSparkRaw = [];
            try {
                $s = $pdo->prepare("SELECT DATE(created_at) as day, COUNT(*) as cnt FROM news_comments WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at) ORDER BY day ASC");
                $s->execute([$c_start, $c_end]);
                $cmtSparkRaw = $s->fetchAll(PDO::FETCH_KEY_PAIR);
            } catch (Exception $e) {
            }

            echo json_encode([
                'success' => true,
                'period' => [
                    'range' => $dateInfo['range'],
                    'label' => $dateInfo['label'],
                    'prev_label' => $dateInfo['prev_label'],
                    'days_count' => $dateInfo['days_count'],
                    'curr_start' => $dateInfo['curr_start_d'],
                    'curr_end' => $dateInfo['curr_end_d'],
                    'prev_start' => $dateInfo['prev_start_d'],
                    'prev_end' => $dateInfo['prev_end_d'],
                ],
                'kpis' => [
                    'visitors' => [
                        'unique_visitors' => $curr_unique_visitors,
                        'prev_unique_visitors' => $prev_unique_visitors,
                        'change' => calc_percentage_change($curr_unique_visitors, $prev_unique_visitors),
                        'total_visits' => $curr_total_visits,
                        'prev_total_visits' => $prev_total_visits,
                        'visits_change' => calc_percentage_change($curr_total_visits, $prev_total_visits),
                        'today_visitors' => $today_visitors,
                        'today_visits' => $today_visits,
                        'home_visits' => $curr_home_visits,
                        'category_visits' => $curr_category_visits,
                        'all_time_visits' => $all_time_site_visits,
                    ],
                    'posts' => [
                        'all_time' => $total_posts,
                        'published' => $total_published,
                        'draft' => $total_draft,
                        'archived' => $total_archived,
                        'current' => $curr_new_posts,
                        'previous' => $prev_new_posts,
                        'period_visits' => $curr_article_visits,
                        'prev_period_visits' => $prev_article_visits,
                        'visits_change' => calc_percentage_change($curr_article_visits, $prev_article_visits),
                        'all_time_views' => $total_views,
                        'change' => calc_percentage_change($curr_new_posts, $prev_new_posts),
                    ],
                    'shorts' => [
                        'short_posts_total' => $short_posts_total,
                        'short_posts_published' => $short_posts_published,
                        'short_posts_views' => $short_posts_views,
                        'short_posts_period_visits' => $curr_short_post_visits,
                        'short_posts_new' => $curr_new_short_posts,
                        'short_links_total' => $total_short_links,
                        'short_links_period_clicks' => $curr_short_links,
                        'short_links_total_clicks' => $total_link_clicks,
                        'total_period_visits' => $curr_shorts_total_visits,
                        'prev_period_visits' => $prev_shorts_total_visits,
                        'change' => calc_percentage_change($curr_shorts_total_visits, $prev_shorts_total_visits),
                    ],
                    'views' => [
                        'all_time' => $total_views + $short_posts_views,
                        'avg' => round($avg_views, 1),
                        'max' => $max_views,
                        'period_visits' => $display_period_visits,
                        'prev_visits' => $display_prev_visits,
                        'change' => $visits_change,
                        'has_tracking' => ($all_time_site_visits > 0 || $total_nt_visits > 0),
                        'total_visits' => $all_time_site_visits + $total_nt_visits,
                    ],
                    'ads_clicks' => [
                        'all_time' => $total_ad_clicks,
                        'current' => $curr_ad_clicks,
                        'previous' => $prev_ad_clicks,
                        'change' => $ad_clicks_change,
                        'top_source' => $top_banner_name,
                        'top_source_id' => $top_ad_source,
                    ],
                    'comments' => [
                        'all_time' => $total_comments,
                        'current' => $curr_comments,
                        'previous' => $prev_comments,
                        'change' => calc_percentage_change($curr_comments, $prev_comments),
                        'approved' => $curr_approved_comments,
                        'hidden' => $curr_hidden_comments,
                        'replies' => $curr_replies,
                    ],
                    'short_links' => [
                        'all_time' => $total_short_links,
                        'current' => $curr_short_links,
                        'previous' => $prev_short_links,
                        'change' => calc_percentage_change($curr_short_links, $prev_short_links),
                        'total_clicks' => $total_link_clicks,
                    ],
                    'bots' => [
                        'total' => $bots_total,
                        'previous' => $bots_prev_total,
                        'change' => calc_percentage_change($bots_total, $bots_prev_total),
                        'good' => $bots_good,
                        'blocked' => $bots_blocked,
                        'suspicious' => $bots_suspicious,
                        'all_time_blocked' => $bots_all_time_blocked,
                        'active_rules' => $bots_active_rules,
                    ],
                    'geo' => [
                        'top_country' => $top_country,
                        'top_country_visits' => $top_country_visits,
                        'countries_cnt' => $unique_countries,
                        'top_source' => $top_source,
                        'top_source_visits' => $top_source_visits,
                    ],
                    'users' => [
                        'all_time' => $total_users,
                        'admins' => $admin_users,
                        'editors' => $editor_users,
                        'current' => $curr_new_users,
                        'previous' => $prev_new_users,
                        'change' => calc_percentage_change($curr_new_users, $prev_new_users),
                    ],
                    'categories' => [
                        'total' => $total_categories,
                        'active' => $active_categories,
                    ],
                    'monetization' => [
                        'banners' => $active_banners,
                        'banners_total' => $total_banners,
                        'adsense' => $active_adsense,
                    ]
                ],
                'sparklines' => [
                    'visitors' => array_values($visitorSparkRaw),
                    'visits' => array_values($visitSparkRaw),
                    'posts' => array_values($postSparkRaw),
                    'comments' => array_values($cmtSparkRaw),
                    'bots_blocked' => array_values($botsBlockedSparkRaw),
                ]
            ]);
            break;

        // ================= ANALYTICS: DAILY BREAKDOWN (DAY BY DAY) =================
        case 'analytics_daily_breakdown':
            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);

            $c_start = $dateInfo['curr_start'];
            $c_end = $dateInfo['curr_end'];
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];
            $trackCol = get_news_tracking_date_col($pdo);
            $ntBotFilter = bot_sql_exclude_condition('t');
            $jbBotFilter = bot_sql_exclude_condition();

            $startDate = new DateTime($c_start_d);
            $endDate = new DateTime($c_end_d);
            $endDate->modify('+1 day');
            $period = new DatePeriod($startDate, new DateInterval('P1D'), $endDate);

            $days = [];
            foreach ($period as $dt) {
                $d = $dt->format('Y-m-d');
                $days[$d] = [
                    'date'              => $d,
                    'unique_visitors'   => 0,
                    'total_visits'      => 0,
                    'home_visits'       => 0,
                    'article_visits'    => 0,
                    'short_post_visits' => 0,
                    'category_visits'   => 0,
                    'short_link_clicks' => 0,
                    'banner_clicks'     => 0,
                    'good_bots'         => 0,
                    'blocked_bots'      => 0,
                    'new_posts'         => 0,
                    'new_comments'      => 0,
                ];
            }

            try {
                $stmt = $pdo->prepare("
                    SELECT visit_date,
                           COUNT(DISTINCT visitor_hash) AS uv,
                           COUNT(*) AS tv,
                           SUM(CASE WHEN page_type = 'home' THEN 1 ELSE 0 END) AS home_v,
                           SUM(CASE WHEN page_type = 'article' THEN 1 ELSE 0 END) AS art_v,
                           SUM(CASE WHEN page_type = 'short_post' THEN 1 ELSE 0 END) AS sp_v,
                           SUM(CASE WHEN page_type = 'category' THEN 1 ELSE 0 END) AS cat_v
                    FROM site_visits
                    WHERE visit_date BETWEEN ? AND ?
                    GROUP BY visit_date
                ");
                $stmt->execute([$c_start_d, $c_end_d]);
                while ($r = $stmt->fetch()) {
                    $d = $r['visit_date'];
                    if (isset($days[$d])) {
                        $days[$d]['unique_visitors']   = (int) $r['uv'];
                        $days[$d]['total_visits']      = (int) $r['tv'];
                        $days[$d]['home_visits']       = (int) $r['home_v'];
                        $days[$d]['article_visits']    = (int) $r['art_v'];
                        $days[$d]['short_post_visits'] = (int) $r['sp_v'];
                        $days[$d]['category_visits']   = (int) $r['cat_v'];
                    }
                }
            } catch (Exception $e) {
            }

            try {
                $stmt = $pdo->prepare("
                    SELECT DATE(t.$trackCol) AS day, COUNT(*) AS cnt
                    FROM news_tracking t
                    INNER JOIN short_links s ON s.short_code COLLATE utf8mb4_unicode_ci = t.short_code COLLATE utf8mb4_unicode_ci
                    WHERE s.deleted_at IS NULL AND t.$trackCol BETWEEN ? AND ? AND $ntBotFilter
                    GROUP BY DATE(t.$trackCol)
                ");
                $stmt->execute([$c_start, $c_end]);
                while ($r = $stmt->fetch()) {
                    if (isset($days[$r['day']])) {
                        $days[$r['day']]['short_link_clicks'] = (int) $r['cnt'];
                    }
                }
            } catch (Exception $e) {
            }

            try {
                $stmt = $pdo->prepare("
                    SELECT DATE(clicked_at) AS day, COUNT(*) AS cnt
                    FROM jb_promo_clicks
                    WHERE clicked_at BETWEEN ? AND ? AND $jbBotFilter
                    GROUP BY DATE(clicked_at)
                ");
                $stmt->execute([$c_start, $c_end]);
                while ($r = $stmt->fetch()) {
                    if (isset($days[$r['day']])) {
                        $days[$r['day']]['banner_clicks'] = (int) $r['cnt'];
                    }
                }
            } catch (Exception $e) {
            }

            try {
                $stmt = $pdo->prepare("
                    SELECT visit_date,
                           SUM(CASE WHEN action_taken = 'allowed' THEN 1 ELSE 0 END) AS good_b,
                           SUM(CASE WHEN action_taken = 'blocked' THEN 1 ELSE 0 END) AS blocked_b
                    FROM bot_logs
                    WHERE visit_date BETWEEN ? AND ?
                    GROUP BY visit_date
                ");
                $stmt->execute([$c_start_d, $c_end_d]);
                while ($r = $stmt->fetch()) {
                    if (isset($days[$r['visit_date']])) {
                        $days[$r['visit_date']]['good_bots'] = (int) $r['good_b'];
                        $days[$r['visit_date']]['blocked_bots'] = (int) $r['blocked_b'];
                    }
                }
            } catch (Exception $e) {
            }

            try {
                $stmt = $pdo->prepare("SELECT DATE(created_at) AS day, COUNT(*) AS cnt FROM news_posts WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at)");
                $stmt->execute([$c_start, $c_end]);
                while ($r = $stmt->fetch()) {
                    if (isset($days[$r['day']])) {
                        $days[$r['day']]['new_posts'] = (int) $r['cnt'];
                    }
                }
                $stmt2 = $pdo->prepare("SELECT DATE(created_at) AS day, COUNT(*) AS cnt FROM news_comments WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ? GROUP BY DATE(created_at)");
                $stmt2->execute([$c_start, $c_end]);
                while ($r = $stmt2->fetch()) {
                    if (isset($days[$r['day']])) {
                        $days[$r['day']]['new_comments'] = (int) $r['cnt'];
                    }
                }
            } catch (Exception $e) {
            }

            $rowsDesc = array_reverse(array_values($days));
            $totals = [
                'unique_visitors'   => array_sum(array_column($rowsDesc, 'unique_visitors')),
                'total_visits'      => array_sum(array_column($rowsDesc, 'total_visits')),
                'article_visits'    => array_sum(array_column($rowsDesc, 'article_visits')),
                'short_post_visits' => array_sum(array_column($rowsDesc, 'short_post_visits')),
                'short_link_clicks' => array_sum(array_column($rowsDesc, 'short_link_clicks')),
                'banner_clicks'     => array_sum(array_column($rowsDesc, 'banner_clicks')),
                'good_bots'         => array_sum(array_column($rowsDesc, 'good_bots')),
                'blocked_bots'      => array_sum(array_column($rowsDesc, 'blocked_bots')),
            ];

            echo json_encode([
                'success' => true,
                'period'  => $dateInfo['label'],
                'days'    => $rowsDesc,
                'totals'  => $totals,
            ]);
            break;

        // ================= ANALYTICS: TRENDS OVER TIME =================
        case 'analytics_trends':
            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);

            $c_start = $dateInfo['curr_start'];
            $c_end = $dateInfo['curr_end'];
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];
            $trackCol = get_news_tracking_date_col($pdo);
            $adsTbl = get_ads_table($pdo);
            $jbBotFilter = bot_sql_exclude_condition();
            $ntBotFilter = bot_sql_exclude_condition('t');

            $startDate = new DateTime($c_start_d);
            $endDate = new DateTime($c_end_d);
            $endDate->modify('+1 day');
            $interval = new DateInterval('P1D');
            $period = new DatePeriod($startDate, $interval, $endDate);

            $daysMap = [];
            foreach ($period as $dt) {
                $daysMap[$dt->format('Y-m-d')] = [
                    'unique_visitors' => 0,
                    'visits' => 0,
                    'article_visits' => 0,
                    'short_visits' => 0,
                    'ad_clicks' => 0,
                    'posts' => 0,
                    'comments' => 0,
                    'links' => 0,
                    'good_bots' => 0,
                    'blocked_bots' => 0,
                ];
            }

            // Human visits & unique visitors from site_visits
            try {
                $stmt = $pdo->prepare("
                    SELECT visit_date AS day,
                           COUNT(DISTINCT visitor_hash) AS uv,
                           COUNT(*) AS cnt,
                           SUM(CASE WHEN page_type = 'article' THEN 1 ELSE 0 END) AS art_cnt,
                           SUM(CASE WHEN page_type IN ('short_post','short_link') THEN 1 ELSE 0 END) AS short_cnt
                    FROM site_visits
                    WHERE visit_date BETWEEN ? AND ?
                    GROUP BY visit_date
                ");
                $stmt->execute([$c_start_d, $c_end_d]);
                while ($row = $stmt->fetch()) {
                    if (isset($daysMap[$row['day']])) {
                        $daysMap[$row['day']]['unique_visitors'] = (int) $row['uv'];
                        $daysMap[$row['day']]['visits'] = (int) $row['cnt'];
                        $daysMap[$row['day']]['article_visits'] = (int) $row['art_cnt'];
                        $daysMap[$row['day']]['short_visits'] = (int) $row['short_cnt'];
                    }
                }
            } catch (Exception $e) {
            }

            // Promotional clicks from jb_promo_clicks (bot-filtered)
            try {
                $stmt = $pdo->prepare("
                    SELECT DATE(clicked_at) AS day, COUNT(*) AS cnt
                    FROM `$adsTbl`
                    WHERE clicked_at BETWEEN ? AND ? AND $jbBotFilter
                    GROUP BY DATE(clicked_at)
                ");
                $stmt->execute([$c_start, $c_end]);
                while ($row = $stmt->fetch()) {
                    if (isset($daysMap[$row['day']])) {
                        $daysMap[$row['day']]['ad_clicks'] = (int) $row['cnt'];
                    }
                }
            } catch (Exception $e) {
            }

            // Posts per day
            try {
                $stmt = $pdo->prepare("
                    SELECT DATE(created_at) AS day, COUNT(*) AS cnt
                    FROM news_posts
                    WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?
                    GROUP BY DATE(created_at)
                ");
                $stmt->execute([$c_start, $c_end]);
                while ($row = $stmt->fetch()) {
                    if (isset($daysMap[$row['day']])) {
                        $daysMap[$row['day']]['posts'] = (int) $row['cnt'];
                    }
                }
            } catch (Exception $e) {
            }

            // Comments per day
            try {
                $stmt = $pdo->prepare("
                    SELECT DATE(created_at) AS day, COUNT(*) AS cnt
                    FROM news_comments
                    WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?
                    GROUP BY DATE(created_at)
                ");
                $stmt->execute([$c_start, $c_end]);
                while ($row = $stmt->fetch()) {
                    if (isset($daysMap[$row['day']])) {
                        $daysMap[$row['day']]['comments'] = (int) $row['cnt'];
                    }
                }
            } catch (Exception $e) {
            }

            // Short links clicks per day (bot-filtered)
            try {
                $stmt = $pdo->prepare("
                    SELECT DATE(t.$trackCol) AS day, COUNT(*) AS cnt
                    FROM news_tracking t
                    INNER JOIN short_links s ON s.short_code COLLATE utf8mb4_unicode_ci = t.short_code COLLATE utf8mb4_unicode_ci
                    WHERE s.deleted_at IS NULL AND t.$trackCol BETWEEN ? AND ? AND $ntBotFilter
                    GROUP BY DATE(t.$trackCol)
                ");
                $stmt->execute([$c_start, $c_end]);
                while ($row = $stmt->fetch()) {
                    if (isset($daysMap[$row['day']])) {
                        $daysMap[$row['day']]['links'] = (int) $row['cnt'];
                    }
                }
            } catch (Exception $e) {
            }

            // Bots per day (allowed vs blocked)
            try {
                $stmt = $pdo->prepare("
                    SELECT visit_date AS day,
                           SUM(CASE WHEN action_taken = 'allowed' THEN 1 ELSE 0 END) AS good_b,
                           SUM(CASE WHEN action_taken = 'blocked' THEN 1 ELSE 0 END) AS blocked_b
                    FROM bot_logs
                    WHERE visit_date BETWEEN ? AND ?
                    GROUP BY visit_date
                ");
                $stmt->execute([$c_start_d, $c_end_d]);
                while ($row = $stmt->fetch()) {
                    if (isset($daysMap[$row['day']])) {
                        $daysMap[$row['day']]['good_bots'] = (int) $row['good_b'];
                        $daysMap[$row['day']]['blocked_bots'] = (int) $row['blocked_b'];
                    }
                }
            } catch (Exception $e) {
            }

            echo json_encode([
                'success'         => true,
                'period'          => $dateInfo['label'],
                'labels'          => array_keys($daysMap),
                'unique_visitors' => array_column($daysMap, 'unique_visitors'),
                'visits'          => array_column($daysMap, 'visits'),
                'article_visits'  => array_column($daysMap, 'article_visits'),
                'short_visits'    => array_column($daysMap, 'short_visits'),
                'ad_clicks'       => array_column($daysMap, 'ad_clicks'),
                'posts'           => array_column($daysMap, 'posts'),
                'comments'        => array_column($daysMap, 'comments'),
                'links'           => array_column($daysMap, 'links'),
                'good_bots'       => array_column($daysMap, 'good_bots'),
                'blocked_bots'    => array_column($daysMap, 'blocked_bots'),
            ]);
            break;

        // ================= ANALYTICS: DISTRIBUTIONS =================
        case 'analytics_distribution':
            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);
            $c_start = $dateInfo['curr_start'];
            $c_end = $dateInfo['curr_end'];
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];
            $trackCol = get_news_tracking_date_col($pdo);
            $adsTbl = get_ads_table($pdo);
            $adsCol = get_ads_source_col($pdo, $adsTbl);
            $jbBotFilter = bot_sql_exclude_condition();
            $ntBotFilter = bot_sql_exclude_condition('t');
            $bannerMap = get_banner_catalog_map($pdo);

            // 1. Categories
            $cats = [];
            try {
                $stmt = $pdo->query("
                    SELECT c.id, c.name,
                           COUNT(p.id) AS post_count,
                           COALESCE(SUM(p.views), 0) AS total_views
                    FROM news_categories c
                    LEFT JOIN news_posts p ON p.category_id = c.id AND p.deleted_at IS NULL
                    GROUP BY c.id, c.name
                    ORDER BY total_views DESC, post_count DESC
                    LIMIT 8
                ");
                $cats = $stmt->fetchAll();
            } catch (Exception $e) {
            }

            // 2. Promotional clicks by banner (period-scoped & name-resolved)
            $adSources = [];
            try {
                $stmt = $pdo->prepare("
                    SELECT COALESCE(NULLIF(`$adsCol`, ''), 'بدون مصدر') AS source_id, COUNT(*) AS clicks
                    FROM `$adsTbl`
                    WHERE clicked_at BETWEEN ? AND ? AND $jbBotFilter
                    GROUP BY source_id
                    ORDER BY clicks DESC
                    LIMIT 8
                ");
                $stmt->execute([$c_start, $c_end]);
                foreach ($stmt->fetchAll() as $row) {
                    $sid = (string) $row['source_id'];
                    $adSources[] = [
                        'source_id' => $sid,
                        'source'    => $bannerMap[$sid]['name'] ?? $sid,
                        'clicks'    => (int) $row['clicks'],
                    ];
                }
            } catch (Exception $e) {
            }

            // 3. Top Countries (period-scoped, bot-filtered)
            $countries = [];
            try {
                $stmt = $pdo->prepare("
                    SELECT country, SUM(cnt) AS visits FROM (
                        SELECT COALESCE(NULLIF(country, ''), 'غير محدد') AS country, COUNT(*) AS cnt
                        FROM site_visits
                        WHERE country IS NOT NULL AND country != '' AND visit_date BETWEEN ? AND ?
                        GROUP BY country
                        UNION ALL
                        SELECT COALESCE(NULLIF(country, ''), 'غير محدد') AS country, COUNT(*) AS cnt
                        FROM news_tracking t
                        WHERE country IS NOT NULL AND country != '' AND t.$trackCol BETWEEN ? AND ? AND $ntBotFilter
                        GROUP BY country
                    ) g
                    GROUP BY country
                    ORDER BY visits DESC
                    LIMIT 8
                ");
                $stmt->execute([$c_start_d, $c_end_d, $c_start, $c_end]);
                $countries = $stmt->fetchAll();
            } catch (Exception $e) {
            }

            // 4. Top Traffic Sources (period-scoped)
            $referrers = [];
            try {
                $stmt = $pdo->prepare("
                    SELECT COALESCE(NULLIF(source_domain, ''), 'direct') AS referer, COUNT(*) AS visits
                    FROM site_visits
                    WHERE visit_date BETWEEN ? AND ? AND source_domain != 'internal'
                    GROUP BY referer
                    ORDER BY visits DESC
                    LIMIT 8
                ");
                $stmt->execute([$c_start_d, $c_end_d]);
                $referrers = $stmt->fetchAll();
            } catch (Exception $e) {
            }

            // 5. Devices breakdown (period-scoped)
            $devices = [];
            try {
                $stmt = $pdo->prepare("
                    SELECT device_type, COUNT(*) AS visits
                    FROM site_visits
                    WHERE visit_date BETWEEN ? AND ?
                    GROUP BY device_type
                    ORDER BY visits DESC
                ");
                $stmt->execute([$c_start_d, $c_end_d]);
                $devices = $stmt->fetchAll();
            } catch (Exception $e) {
            }

            // 6. Content / Page Types breakdown (period-scoped)
            $pageTypes = [];
            try {
                $stmt = $pdo->prepare("
                    SELECT page_type, COUNT(*) AS visits
                    FROM site_visits
                    WHERE visit_date BETWEEN ? AND ?
                    GROUP BY page_type
                    ORDER BY visits DESC
                ");
                $stmt->execute([$c_start_d, $c_end_d]);
                $pageTypes = $stmt->fetchAll();
            } catch (Exception $e) {
            }

            // 7. Bots Breakdown (good vs blocked vs suspicious in period)
            $botsBreakdown = [];
            try {
                $stmt = $pdo->prepare("
                    SELECT bot_name, classification, action_taken, COUNT(*) AS hits
                    FROM bot_logs
                    WHERE visit_date BETWEEN ? AND ?
                    GROUP BY bot_name, classification, action_taken
                    ORDER BY hits DESC
                    LIMIT 8
                ");
                $stmt->execute([$c_start_d, $c_end_d]);
                $botsBreakdown = $stmt->fetchAll();
            } catch (Exception $e) {
            }

            // 8. Post Status & Comments Status
            $postStatuses = [];
            try {
                $postStatuses = $pdo->query("SELECT status, COUNT(*) AS count FROM news_posts WHERE deleted_at IS NULL GROUP BY status")->fetchAll();
            } catch (Exception $e) {
            }

            $cmtStatuses = [];
            try {
                $cmtStatuses = $pdo->query("SELECT COALESCE(status, 'approved') AS status, COUNT(*) AS count FROM news_comments WHERE deleted_at IS NULL GROUP BY COALESCE(status, 'approved')")->fetchAll();
            } catch (Exception $e) {
            }

            echo json_encode([
                'success'        => true,
                'categories'     => $cats,
                'ad_sources'     => $adSources,
                'countries'      => $countries,
                'referrers'      => $referrers,
                'devices'        => $devices,
                'page_types'     => $pageTypes,
                'bots_breakdown' => $botsBreakdown,
                'post_statuses'  => $postStatuses,
                'cmt_statuses'   => $cmtStatuses,
            ]);
            break;

        // ================= ANALYTICS: COMPARISONS =================
        case 'analytics_comparison':
            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);

            $c_start = $dateInfo['curr_start'];
            $c_end = $dateInfo['curr_end'];
            $p_start = $dateInfo['prev_start'];
            $p_end = $dateInfo['prev_end'];
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];
            $p_start_d = $dateInfo['prev_start_d'];
            $p_end_d = $dateInfo['prev_end_d'];
            $trackCol = get_news_tracking_date_col($pdo);
            $adsTbl = get_ads_table($pdo);
            $jbBotFilter = bot_sql_exclude_condition();
            $ntBotFilter = bot_sql_exclude_condition('t');

            $c_visitors = 0; $p_visitors = 0;
            $c_visits = 0; $p_visits = 0;
            $c_shorts = 0; $p_shorts = 0;
            try {
                $s = $pdo->prepare("
                    SELECT 
                        COUNT(DISTINCT CASE WHEN visit_date BETWEEN ? AND ? THEN visitor_hash END) AS curr_uv,
                        COUNT(DISTINCT CASE WHEN visit_date BETWEEN ? AND ? THEN visitor_hash END) AS prev_uv,
                        SUM(CASE WHEN visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_v,
                        SUM(CASE WHEN visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_v,
                        SUM(CASE WHEN page_type IN ('short_post','short_link') AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_sh,
                        SUM(CASE WHEN page_type IN ('short_post','short_link') AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_sh
                    FROM site_visits
                    WHERE visit_date BETWEEN ? AND ?
                ");
                $s->execute([
                    $c_start_d, $c_end_d, $p_start_d, $p_end_d,
                    $c_start_d, $c_end_d, $p_start_d, $p_end_d,
                    $c_start_d, $c_end_d, $p_start_d, $p_end_d,
                    min($c_start_d, $p_start_d), max($c_end_d, $p_end_d)
                ]);
                $row = $s->fetch() ?: [];
                $c_visitors = (int) ($row['curr_uv'] ?? 0);
                $p_visitors = (int) ($row['prev_uv'] ?? 0);
                $c_visits = (int) ($row['curr_v'] ?? 0);
                $p_visits = (int) ($row['prev_v'] ?? 0);
                $c_shorts = (int) ($row['curr_sh'] ?? 0);
                $p_shorts = (int) ($row['prev_sh'] ?? 0);
            } catch (Exception $e) {
            }

            $c_ads = 0; $p_ads = 0;
            try {
                $s = $pdo->prepare("
                    SELECT 
                        SUM(CASE WHEN clicked_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_a,
                        SUM(CASE WHEN clicked_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_a
                    FROM `$adsTbl`
                    WHERE clicked_at BETWEEN ? AND ? AND $jbBotFilter
                ");
                $s->execute([$c_start, $c_end, $p_start, $p_end, min($c_start, $p_start), max($c_end, $p_end)]);
                $row = $s->fetch() ?: [];
                $c_ads = (int) ($row['curr_a'] ?? 0);
                $p_ads = (int) ($row['prev_a'] ?? 0);
            } catch (Exception $e) {
            }

            $c_posts = 0; $p_posts = 0;
            try {
                $s = $pdo->prepare("
                    SELECT 
                        SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_p,
                        SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_p
                    FROM news_posts
                    WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?
                ");
                $s->execute([$c_start, $c_end, $p_start, $p_end, min($c_start, $p_start), max($c_end, $p_end)]);
                $row = $s->fetch() ?: [];
                $c_posts = (int) ($row['curr_p'] ?? 0);
                $p_posts = (int) ($row['prev_p'] ?? 0);
            } catch (Exception $e) {
            }

            $c_cmts = 0; $p_cmts = 0;
            try {
                $s = $pdo->prepare("
                    SELECT 
                        SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_c,
                        SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_c
                    FROM news_comments
                    WHERE deleted_at IS NULL AND created_at BETWEEN ? AND ?
                ");
                $s->execute([$c_start, $c_end, $p_start, $p_end, min($c_start, $p_start), max($c_end, $p_end)]);
                $row = $s->fetch() ?: [];
                $c_cmts = (int) ($row['curr_c'] ?? 0);
                $p_cmts = (int) ($row['prev_c'] ?? 0);
            } catch (Exception $e) {
            }

            $c_links = 0; $p_links = 0;
            try {
                $s = $pdo->prepare("
                    SELECT
                        SUM(CASE WHEN t.$trackCol BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_l,
                        SUM(CASE WHEN t.$trackCol BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_l
                    FROM news_tracking t
                    INNER JOIN short_links s ON s.short_code COLLATE utf8mb4_unicode_ci = t.short_code COLLATE utf8mb4_unicode_ci
                    WHERE s.deleted_at IS NULL AND t.$trackCol BETWEEN ? AND ? AND $ntBotFilter
                ");
                $s->execute([$c_start, $c_end, $p_start, $p_end, min($c_start, $p_start), max($c_end, $p_end)]);
                $row = $s->fetch() ?: [];
                $c_links = (int) ($row['curr_l'] ?? 0);
                $p_links = (int) ($row['prev_l'] ?? 0);
            } catch (Exception $e) {
            }

            $c_blocked = 0; $p_blocked = 0;
            try {
                $s = $pdo->prepare("
                    SELECT
                        SUM(CASE WHEN action_taken = 'blocked' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS curr_b,
                        SUM(CASE WHEN action_taken = 'blocked' AND visit_date BETWEEN ? AND ? THEN 1 ELSE 0 END) AS prev_b
                    FROM bot_logs
                    WHERE visit_date BETWEEN ? AND ?
                ");
                $s->execute([$c_start_d, $c_end_d, $p_start_d, $p_end_d, min($c_start_d, $p_start_d), max($c_end_d, $p_end_d)]);
                $row = $s->fetch() ?: [];
                $c_blocked = (int) ($row['curr_b'] ?? 0);
                $p_blocked = (int) ($row['prev_b'] ?? 0);
            } catch (Exception $e) {
            }

            echo json_encode([
                'success' => true,
                'period' => [
                    'current' => $dateInfo['label'],
                    'previous' => $dateInfo['prev_label'],
                ],
                'comparison' => [
                    'visitors' => [
                        'title' => 'الزوار الفريدون (حقيقيون)',
                        'current' => $c_visitors,
                        'previous' => $p_visitors,
                        'diff' => $c_visitors - $p_visitors,
                        'change' => calc_percentage_change($c_visitors, $p_visitors),
                    ],
                    'visits' => [
                        'title' => 'إجمالي الزيارات البشرية',
                        'current' => $c_visits,
                        'previous' => $p_visits,
                        'diff' => $c_visits - $p_visits,
                        'change' => calc_percentage_change($c_visits, $p_visits),
                    ],
                    'shorts' => [
                        'title' => 'زيارات الشورتس والروابط',
                        'current' => $c_shorts + $c_links,
                        'previous' => $p_shorts + $p_links,
                        'diff' => ($c_shorts + $c_links) - ($p_shorts + $p_links),
                        'change' => calc_percentage_change($c_shorts + $c_links, $p_shorts + $p_links),
                    ],
                    'ad_clicks' => [
                        'title' => 'نقرات البنرات والإعلانات',
                        'current' => $c_ads,
                        'previous' => $p_ads,
                        'diff' => $c_ads - $p_ads,
                        'change' => calc_percentage_change($c_ads, $p_ads),
                    ],
                    'posts' => [
                        'title' => 'المقالات المنشورة',
                        'current' => $c_posts,
                        'previous' => $p_posts,
                        'diff' => $c_posts - $p_posts,
                        'change' => calc_percentage_change($c_posts, $p_posts),
                    ],
                    'comments' => [
                        'title' => 'التعليقات الجديدة',
                        'current' => $c_cmts,
                        'previous' => $p_cmts,
                        'diff' => $c_cmts - $p_cmts,
                        'change' => calc_percentage_change($c_cmts, $p_cmts),
                    ],
                    'links' => [
                        'title' => 'نقرات الروابط المختصرة',
                        'current' => $c_links,
                        'previous' => $p_links,
                        'diff' => $c_links - $p_links,
                        'change' => calc_percentage_change($c_links, $p_links),
                    ],
                    'blocked_bots' => [
                        'title' => 'البوتات الخبيثة الممنوعة',
                        'current' => $c_blocked,
                        'previous' => $p_blocked,
                        'diff' => $c_blocked - $p_blocked,
                        'change' => calc_percentage_change($c_blocked, $p_blocked),
                    ],
                ]
            ]);
            break;

        // ================= ANALYTICS: TOP ARTICLES / SHORT POSTS TABLE =================
        case 'analytics_top_posts':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = max(5, min(500, (int) ($_GET['per_page'] ?? 12)));
            $offset = ($page - 1) * $per_page;
            $search = trim($_GET['search'] ?? '');
            $sortBy = $_GET['sort_by'] ?? 'period_visits';
            $order = strtoupper($_GET['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
            $catId = !empty($_GET['category_id']) ? (int) $_GET['category_id'] : null;
            $contentType = $_GET['content_type'] ?? 'article'; // 'article' | 'post' | 'all'

            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);
            $c_start = $dateInfo['curr_start'];
            $c_end = $dateInfo['curr_end'];
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];
            $trackCol = get_news_tracking_date_col($pdo);
            $ntBotFilter = bot_sql_exclude_condition('t');

            $where = ['p.deleted_at IS NULL'];
            $params = [];

            if ($contentType === 'article') {
                $where[] = "(p.post_type = 'article' OR p.post_type IS NULL OR p.post_type = '')";
            } elseif ($contentType === 'post') {
                $where[] = "p.post_type = 'post'";
            }

            if (!empty($search)) {
                $where[] = '(p.title LIKE ? OR p.short_code LIKE ? OR p.slug LIKE ?)';
                $params[] = '%' . $search . '%';
                $params[] = '%' . $search . '%';
                $params[] = '%' . $search . '%';
            }

            if ($catId) {
                $where[] = 'p.category_id = ?';
                $params[] = $catId;
            }

            if (!empty($_GET['filter_date_range']) && $_GET['filter_date_range'] === '1') {
                $where[] = 'p.created_at BETWEEN ? AND ?';
                $params[] = $c_start;
                $params[] = $c_end;
            }

            $whereClause = implode(' AND ', $where);

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM news_posts p WHERE $whereClause");
            $countStmt->execute($params);
            $total = (int) $countStmt->fetchColumn();
            $totalPages = max(1, (int) ceil($total / $per_page));

            // Support sorting by period_visits, comments, views, created_at, id
            $selectPeriodSub = "(SELECT COUNT(*) FROM site_visits sv WHERE sv.post_id = p.id AND sv.visit_date BETWEEN '$c_start_d' AND '$c_end_d')";
            $selectUniqueSub = "(SELECT COUNT(DISTINCT sv.visitor_hash) FROM site_visits sv WHERE sv.post_id = p.id AND sv.visit_date BETWEEN '$c_start_d' AND '$c_end_d')";
            $selectCmtSub    = "(SELECT COUNT(*) FROM news_comments nc WHERE nc.post_id = p.id AND nc.deleted_at IS NULL)";

            $sortColumnMap = [
                'views'         => 'p.views',
                'id'            => 'p.id',
                'created_at'    => 'p.created_at',
                'period_visits' => 'period_visits',
                'comments'      => 'comments_count',
            ];
            $sqlSort = $sortColumnMap[$sortBy] ?? 'period_visits';

            $sql = "
                SELECT p.id, p.title, p.slug, p.post_type, p.status, p.views, p.created_at, p.image, p.short_code,
                       c.name AS category_name,
                       $selectPeriodSub AS period_visits,
                       $selectUniqueSub AS period_unique_visitors,
                       $selectCmtSub AS comments_count
                FROM news_posts p
                LEFT JOIN news_categories c ON c.id = p.category_id
                WHERE $whereClause
                ORDER BY $sqlSort $order, p.views DESC, p.id DESC
                LIMIT $per_page OFFSET $offset
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $posts = $stmt->fetchAll();

            // Enrich with share/shortlink period hits if site_visits was 0 (historical dates)
            if (!empty($posts)) {
                $shortCodes = array_filter(array_column($posts, 'short_code'));
                $ntCounts = [];
                if (!empty($shortCodes)) {
                    $placeholders = implode(',', array_fill(0, count($shortCodes), '?'));
                    try {
                        $s = $pdo->prepare("
                            SELECT t.short_code, COUNT(*) as c 
                            FROM news_tracking t
                            WHERE t.short_code IN ($placeholders) AND t.$trackCol BETWEEN ? AND ? AND $ntBotFilter
                            GROUP BY t.short_code
                        ");
                        $s->execute(array_merge(array_values($shortCodes), [$c_start, $c_end]));
                        $ntCounts = $s->fetchAll(PDO::FETCH_KEY_PAIR);
                    } catch (Exception $e) {
                    }
                }
                foreach ($posts as &$p) {
                    $svVisits = (int) ($p['period_visits'] ?? 0);
                    $ntVisits = (int) ($ntCounts[$p['short_code']] ?? 0);
                    $p['period_visits'] = $svVisits > 0 ? $svVisits : $ntVisits;
                    $p['share_visits'] = $ntVisits;
                    $p['period_unique_visitors'] = (int) ($p['period_unique_visitors'] ?? 0);
                    $p['comments_count'] = (int) ($p['comments_count'] ?? 0);
                }
                unset($p);
            }

            echo json_encode([
                'success' => true,
                'posts' => $posts,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $totalPages,
                ]
            ]);
            break;

        // ================= ANALYTICS: SHORTS REPORT (SHORT POSTS + SHORT LINKS) =================
        case 'analytics_shorts_report':
            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);
            $c_start = $dateInfo['curr_start'];
            $c_end = $dateInfo['curr_end'];
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];
            $trackCol = get_news_tracking_date_col($pdo);
            $ntBotFilter = bot_sql_exclude_condition('t');
            $search = trim($_GET['search'] ?? '');

            // 1) Short Posts (post_type = 'post')
            $shortPosts = [];
            $spWhere = ["p.deleted_at IS NULL", "p.post_type = 'post'"];
            $spParams = [];
            if ($search !== '') {
                $spWhere[] = "(p.title LIKE ? OR p.slug LIKE ? OR p.short_code LIKE ? OR p.excerpt LIKE ?)";
                $q = '%' . $search . '%';
                array_push($spParams, $q, $q, $q, $q);
            }
            $spWhereSql = implode(' AND ', $spWhere);
            try {
                $spStmt = $pdo->prepare("
                    SELECT p.id, p.title, p.slug, p.excerpt, p.image, p.short_code, p.status, p.views, p.created_at,
                           c.name AS category_name,
                           (SELECT COUNT(*) FROM site_visits sv WHERE sv.post_id = p.id AND sv.visit_date BETWEEN '$c_start_d' AND '$c_end_d') AS period_visits,
                           (SELECT COUNT(DISTINCT sv.visitor_hash) FROM site_visits sv WHERE sv.post_id = p.id AND sv.visit_date BETWEEN '$c_start_d' AND '$c_end_d') AS period_unique,
                           (SELECT COUNT(*) FROM news_comments nc WHERE nc.post_id = p.id AND nc.deleted_at IS NULL) AS comments_count
                    FROM news_posts p
                    LEFT JOIN news_categories c ON c.id = p.category_id
                    WHERE $spWhereSql
                    ORDER BY period_visits DESC, p.views DESC, p.id DESC
                    LIMIT 100
                ");
                $spStmt->execute($spParams);
                $shortPosts = $spStmt->fetchAll();
            } catch (Exception $e) {
            }

            // 2) Short Links (/s/code)
            $shortLinks = [];
            $slWhere = ["s.deleted_at IS NULL"];
            $slParams = [];
            if ($search !== '') {
                $slWhere[] = "(s.short_code LIKE ? OR s.destination_url LIKE ?)";
                $q = '%' . $search . '%';
                array_push($slParams, $q, $q);
            }
            $slWhereSql = implode(' AND ', $slWhere);
            try {
                $slStmt = $pdo->prepare("
                    SELECT s.id, s.short_code, s.destination_url, s.clicks AS total_clicks, s.created_at,
                           (SELECT COUNT(*) FROM news_tracking t WHERE t.short_code COLLATE utf8mb4_unicode_ci = s.short_code COLLATE utf8mb4_unicode_ci AND t.$trackCol BETWEEN '$c_start' AND '$c_end' AND $ntBotFilter) AS period_clicks,
                           (SELECT COUNT(DISTINCT t.ip_address) FROM news_tracking t WHERE t.short_code COLLATE utf8mb4_unicode_ci = s.short_code COLLATE utf8mb4_unicode_ci AND t.$trackCol BETWEEN '$c_start' AND '$c_end' AND $ntBotFilter) AS period_unique_ips
                    FROM short_links s
                    WHERE $slWhereSql
                    ORDER BY period_clicks DESC, s.clicks DESC, s.id DESC
                    LIMIT 100
                ");
                $slStmt->execute($slParams);
                $shortLinks = $slStmt->fetchAll();
            } catch (Exception $e) {
            }

            echo json_encode([
                'success'     => true,
                'short_posts' => $shortPosts,
                'short_links' => $shortLinks,
                'summary'     => [
                    'short_posts_count'         => count($shortPosts),
                    'short_posts_period_visits' => array_sum(array_map('intval', array_column($shortPosts, 'period_visits'))),
                    'short_posts_total_views'   => array_sum(array_map('intval', array_column($shortPosts, 'views'))),
                    'short_links_count'         => count($shortLinks),
                    'short_links_period_clicks' => array_sum(array_map('intval', array_column($shortLinks, 'period_clicks'))),
                    'short_links_total_clicks'  => array_sum(array_map('intval', array_column($shortLinks, 'total_clicks'))),
                ],
            ]);
            break;

        // ================= ANALYTICS: BANNERS REPORT (PER-BANNER PERFORMANCE) =================
        case 'analytics_banners_report':
            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);
            $c_start = $dateInfo['curr_start'];
            $c_end = $dateInfo['curr_end'];
            $jbBotFilter = bot_sql_exclude_condition();
            $bannerMap = get_banner_catalog_map($pdo);

            $agg = [];
            try {
                $stmt = $pdo->prepare("
                    SELECT product_id,
                           COUNT(*) AS total_clicks,
                           SUM(CASE WHEN clicked_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS period_clicks,
                           COUNT(DISTINCT CASE WHEN clicked_at BETWEEN ? AND ? THEN ip_hash END) AS period_unique_ips,
                           COUNT(DISTINCT ip_hash) AS total_unique_ips,
                           SUM(CASE WHEN clicked_at BETWEEN ? AND ? AND device_type = 'mobile' THEN 1 ELSE 0 END) AS mobile_clicks,
                           SUM(CASE WHEN clicked_at BETWEEN ? AND ? AND device_type = 'desktop' THEN 1 ELSE 0 END) AS desktop_clicks,
                           MAX(clicked_at) AS last_click
                    FROM jb_promo_clicks
                    WHERE $jbBotFilter AND product_id IS NOT NULL AND product_id != ''
                    GROUP BY product_id
                ");
                $stmt->execute([$c_start, $c_end, $c_start, $c_end, $c_start, $c_end, $c_start, $c_end]);
                foreach ($stmt->fetchAll() as $row) {
                    $agg[(string) $row['product_id']] = $row;
                }
            } catch (Exception $e) {
            }

            $bannersList = [];
            $seenIds = [];
            foreach ($bannerMap as $key => $meta) {
                // Avoid duplicate entry for legacy cb_<id> when slug exists
                if (strpos($key, 'cb_') === 0 && !empty($meta['slug']) && isset($bannerMap[$meta['slug']])) {
                    continue;
                }
                $pid = $meta['id'];
                if (isset($seenIds[$pid])) {
                    continue;
                }
                $seenIds[$pid] = true;

                $c = $agg[$pid] ?? ['total_clicks' => 0, 'period_clicks' => 0, 'period_unique_ips' => 0, 'total_unique_ips' => 0, 'mobile_clicks' => 0, 'desktop_clicks' => 0, 'last_click' => null];
                // Merge legacy cb_<db_id> if applicable
                if ($meta['type'] === 'custom' && !empty($meta['db_id']) && isset($agg['cb_' . $meta['db_id']])) {
                    $leg = $agg['cb_' . $meta['db_id']];
                    $c['total_clicks'] += (int) $leg['total_clicks'];
                    $c['period_clicks'] += (int) $leg['period_clicks'];
                    $c['period_unique_ips'] += (int) $leg['period_unique_ips'];
                    $c['total_unique_ips'] += (int) $leg['total_unique_ips'];
                    $c['mobile_clicks'] += (int) $leg['mobile_clicks'];
                    $c['desktop_clicks'] += (int) $leg['desktop_clicks'];
                }

                $bannersList[] = [
                    'id'                => $pid,
                    'name'              => $meta['name'],
                    'image'             => $meta['image'],
                    'url'               => $meta['url'],
                    'type'              => $meta['type'],
                    'type_label'        => $meta['type_label'],
                    'is_active'         => $meta['is_active'],
                    'period_clicks'     => (int) $c['period_clicks'],
                    'period_unique_ips' => (int) $c['period_unique_ips'],
                    'total_clicks'      => (int) $c['total_clicks'],
                    'total_unique_ips'  => (int) $c['total_unique_ips'],
                    'mobile_clicks'     => (int) $c['mobile_clicks'],
                    'desktop_clicks'    => (int) $c['desktop_clicks'],
                    'last_click'        => $c['last_click'],
                ];
            }

            // Include any orphan clicks from deleted/unlisted product_ids
            foreach ($agg as $pid => $c) {
                if (isset($bannerMap[$pid])) {
                    continue;
                }
                $bannersList[] = [
                    'id'                => $pid,
                    'name'              => 'عرض #' . $pid,
                    'image'             => '',
                    'url'               => '',
                    'type'              => 'other',
                    'type_label'        => 'أخرى',
                    'is_active'         => 0,
                    'period_clicks'     => (int) $c['period_clicks'],
                    'period_unique_ips' => (int) $c['period_unique_ips'],
                    'total_clicks'      => (int) $c['total_clicks'],
                    'total_unique_ips'  => (int) $c['total_unique_ips'],
                    'mobile_clicks'     => (int) $c['mobile_clicks'],
                    'desktop_clicks'    => (int) $c['desktop_clicks'],
                    'last_click'        => $c['last_click'],
                ];
            }

            usort($bannersList, function ($a, $b) {
                $cmp = $b['period_clicks'] <=> $a['period_clicks'];
                return $cmp !== 0 ? $cmp : ($b['total_clicks'] <=> $a['total_clicks']);
            });

            echo json_encode([
                'success' => true,
                'banners' => $bannersList,
                'summary' => [
                    'total_banners'      => count($bannersList),
                    'period_clicks'      => array_sum(array_column($bannersList, 'period_clicks')),
                    'all_time_clicks'    => array_sum(array_column($bannersList, 'total_clicks')),
                    'top_banner'         => $bannersList[0]['name'] ?? '—',
                ],
            ]);
            break;

        // ================= ANALYTICS: ADS & BANNERS TRACKING TABLE =================
        case 'analytics_promo_clicks':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = max(5, min(500, (int) ($_GET['per_page'] ?? 15)));
            $offset = ($page - 1) * $per_page;
            $search = trim($_GET['search'] ?? '');
            $source = trim($_GET['product_id'] ?? ($_GET['ad_source'] ?? ''));

            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);
            $jbBotFilter = bot_sql_exclude_condition('c');
            $bannerMap = get_banner_catalog_map($pdo);

            $where = [$jbBotFilter];
            $params = [];

            if (!isset($_GET['filter_date_range']) || $_GET['filter_date_range'] === '1') {
                $where[] = 'c.clicked_at BETWEEN ? AND ?';
                $params[] = $dateInfo['curr_start'];
                $params[] = $dateInfo['curr_end'];
            }

            if (!empty($source)) {
                $where[] = 'c.product_id = ?';
                $params[] = $source;
            }

            if (!empty($search)) {
                $where[] = '(c.product_id LIKE ? OR c.post_id LIKE ? OR c.page_url LIKE ? OR c.device_type LIKE ? OR c.referrer LIKE ? OR c.ip_hash LIKE ? OR p.title LIKE ?)';
                $q = "%$search%";
                array_push($params, $q, $q, $q, $q, $q, $q, $q);
            }

            $whereClause = implode(' AND ', $where);

            $total = 0;
            $totalPages = 1;
            $clicks = [];
            $sourceSummary = [];

            try {
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM jb_promo_clicks c LEFT JOIN news_posts p ON p.id = c.post_id WHERE $whereClause");
                $countStmt->execute($params);
                $total = (int) $countStmt->fetchColumn();
                $totalPages = max(1, (int) ceil($total / $per_page));

                $sql = "
                    SELECT c.id, c.product_id, c.post_id, c.page_url, c.device_type, c.user_agent, c.ip_hash, c.referrer, c.clicked_at,
                           p.title AS post_title
                    FROM jb_promo_clicks c
                    LEFT JOIN news_posts p ON p.id = c.post_id
                    WHERE $whereClause
                    ORDER BY c.clicked_at DESC, c.id DESC
                    LIMIT $per_page OFFSET $offset
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $clicks = $stmt->fetchAll();
                foreach ($clicks as &$clk) {
                    $pid = (string) ($clk['product_id'] ?? '');
                    $clk['banner_name'] = $bannerMap[$pid]['name'] ?? $pid;
                    $clk['banner_type'] = $bannerMap[$pid]['type_label'] ?? 'إعلان';
                }
                unset($clk);

                $sStmt = $pdo->prepare("
                    SELECT COALESCE(NULLIF(c.product_id, ''), 'بدون منتج') as source, COUNT(*) as clicks
                    FROM jb_promo_clicks c
                    WHERE c.clicked_at BETWEEN ? AND ? AND $jbBotFilter
                    GROUP BY source
                    ORDER BY clicks DESC
                ");
                $sStmt->execute([$dateInfo['curr_start'], $dateInfo['curr_end']]);
                $sourceSummary = $sStmt->fetchAll();

                $summaryStmt = $pdo->prepare("SELECT COUNT(*) AS total_clicks, COUNT(DISTINCT c.product_id) AS distinct_sources, COUNT(DISTINCT c.ip_hash) AS distinct_ips FROM jb_promo_clicks c LEFT JOIN news_posts p ON p.id = c.post_id WHERE $whereClause");
                $summaryStmt->execute($params);
                $summary = $summaryStmt->fetch() ?: [];
            } catch (Exception $e) {
                error_log('[analytics_promo_clicks] ' . $e->getMessage());
                echo json_encode(['success' => false, 'message' => 'تعذر تحميل سجل نقرات العروض', 'debug' => $e->getMessage()]);
                break;
            }

            $topRawId = $sourceSummary[0]['source'] ?? '';
            $summary = $summary ?? ['total_clicks' => $total, 'distinct_sources' => 0, 'distinct_ips' => 0];
            $summary['total_clicks'] = (int) ($summary['total_clicks'] ?? 0);
            $summary['distinct_sources'] = (int) ($summary['distinct_sources'] ?? 0);
            $summary['distinct_ips'] = (int) ($summary['distinct_ips'] ?? 0);
            $summary['top_source'] = $topRawId ? ($bannerMap[$topRawId]['name'] ?? $topRawId) : '—';

            echo json_encode([
                'success' => true,
                'clicks' => $clicks,
                'summary' => $summary,
                'source_summary' => $sourceSummary,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $totalPages,
                ]
            ]);
            break;

        // ================= ANALYTICS: HUMAN SITE VISITS LOG =================
        case 'analytics_news_tracking':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = max(5, min(500, (int) ($_GET['per_page'] ?? 15)));
            $offset = ($page - 1) * $per_page;
            $search = trim($_GET['search'] ?? '');
            $pageTypeFilter = trim($_GET['page_type'] ?? '');

            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];

            $where = ['1=1'];
            $params = [];

            if (!isset($_GET['filter_date_range']) || $_GET['filter_date_range'] === '1') {
                $where[] = "sv.visit_date BETWEEN ? AND ?";
                $params[] = $c_start_d;
                $params[] = $c_end_d;
            }
            if ($pageTypeFilter !== '' && in_array($pageTypeFilter, ['home', 'article', 'short_post', 'category', 'short_link'], true)) {
                $where[] = "sv.page_type = ?";
                $params[] = $pageTypeFilter;
            }
            if (!empty($search)) {
                $where[] = '(sv.page_url LIKE ? OR sv.short_code LIKE ? OR sv.country LIKE ? OR sv.source_domain LIKE ? OR sv.ip_address LIKE ? OR p.title LIKE ?)';
                $q = "%$search%";
                array_push($params, $q, $q, $q, $q, $q, $q);
            }

            $whereClause = implode(' AND ', $where);
            $total = 0;
            $totalPages = 1;
            $visits = [];
            $summary = ['total_visits' => 0, 'unique_visitors' => 0, 'distinct_countries' => 0, 'distinct_ips' => 0];

            try {
                $sumStmt = $pdo->prepare("
                    SELECT COUNT(*) AS total_visits,
                           COUNT(DISTINCT sv.visitor_hash) AS unique_visitors,
                           COUNT(DISTINCT NULLIF(sv.country, '')) AS distinct_countries,
                           COUNT(DISTINCT sv.ip_address) AS distinct_ips
                    FROM site_visits sv
                    LEFT JOIN news_posts p ON p.id = sv.post_id
                    WHERE $whereClause
                ");
                $sumStmt->execute($params);
                $sumRow = $sumStmt->fetch() ?: [];
                $total = (int) ($sumRow['total_visits'] ?? 0);
                $totalPages = max(1, (int) ceil($total / $per_page));
                $summary = [
                    'total_visits'       => $total,
                    'unique_visitors'    => (int) ($sumRow['unique_visitors'] ?? 0),
                    'distinct_countries' => (int) ($sumRow['distinct_countries'] ?? 0),
                    'distinct_ips'       => (int) ($sumRow['distinct_ips'] ?? 0),
                ];

                $sql = "
                    SELECT sv.id, sv.page_type, sv.post_id, sv.short_code, sv.page_url, sv.referer, sv.source_domain,
                           sv.device_type, sv.browser, sv.os, sv.country, sv.city, sv.ip_address, sv.created_at AS visited_at,
                           p.title AS post_title
                    FROM site_visits sv
                    LEFT JOIN news_posts p ON p.id = sv.post_id
                    WHERE $whereClause
                    ORDER BY sv.id DESC
                    LIMIT $per_page OFFSET $offset
                ";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $visits = $stmt->fetchAll();
            } catch (Exception $e) {
            }

            echo json_encode([
                'success' => true,
                'summary' => $summary,
                'visits'  => $visits,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $totalPages,
                ]
            ]);
            break;

        // ================= BOTS & FIREWALL: OVERVIEW + WHICH BOTS ENTERED =================
        case 'analytics_bots_overview':
            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);
            $c_start_d = $dateInfo['curr_start_d'];
            $c_end_d = $dateInfo['curr_end_d'];

            $stats = [
                'total_hits' => 0,
                'good_hits' => 0,
                'blocked_hits' => 0,
                'suspicious_hits' => 0,
                'unique_bot_ips' => 0,
                'unique_bot_names' => 0,
                'active_rules' => 0,
            ];
            $botSummary = [];

            try {
                $sStmt = $pdo->prepare("
                    SELECT COUNT(*) AS total_hits,
                           SUM(CASE WHEN classification = 'good_bot' THEN 1 ELSE 0 END) AS good_hits,
                           SUM(CASE WHEN action_taken = 'blocked' THEN 1 ELSE 0 END) AS blocked_hits,
                           SUM(CASE WHEN classification = 'suspicious_bot' AND action_taken = 'allowed' THEN 1 ELSE 0 END) AS suspicious_hits,
                           COUNT(DISTINCT ip_address) AS unique_bot_ips,
                           COUNT(DISTINCT bot_name) AS unique_bot_names
                    FROM bot_logs
                    WHERE visit_date BETWEEN ? AND ?
                ");
                $sStmt->execute([$c_start_d, $c_end_d]);
                $sRow = $sStmt->fetch() ?: [];
                foreach ($sRow as $k => $v) {
                    $stats[$k] = (int) $v;
                }
                $stats['active_rules'] = (int) $pdo->query("SELECT COUNT(*) FROM bot_rules WHERE is_active = 1")->fetchColumn();

                $gStmt = $pdo->prepare("
                    SELECT bot_name,
                           bot_category,
                           classification,
                           action_taken,
                           COUNT(*) AS hits,
                           COUNT(DISTINCT ip_address) AS unique_ips,
                           MAX(created_at) AS last_seen,
                           MAX(block_reason) AS sample_reason,
                           MAX(request_uri) AS sample_uri
                    FROM bot_logs
                    WHERE visit_date BETWEEN ? AND ?
                    GROUP BY bot_name, bot_category, classification, action_taken
                    ORDER BY hits DESC
                    LIMIT 100
                ");
                $gStmt->execute([$c_start_d, $c_end_d]);
                $botSummary = $gStmt->fetchAll();
            } catch (Exception $e) {
            }

            $rules = [];
            try {
                $rules = $pdo->query("SELECT id, rule_type, pattern, action, note, hits, is_active, created_at FROM bot_rules ORDER BY id DESC")->fetchAll();
            } catch (Exception $e) {
            }

            $botSettings = [
                'bot_guard_enabled'       => get_setting('bot_guard_enabled', '1'),
                'bot_block_malicious'     => get_setting('bot_block_malicious', '1'),
                'bot_block_scrapers'      => get_setting('bot_block_scrapers', '1'),
                'bot_rate_limit_per_min'  => get_setting('bot_rate_limit_per_min', '90'),
                'bot_auto_block_on_probe' => get_setting('bot_auto_block_on_probe', '1'),
            ];

            echo json_encode([
                'success'     => true,
                'stats'       => $stats,
                'bot_summary' => $botSummary,
                'rules'       => $rules,
                'settings'    => $botSettings,
            ]);
            break;

        // ================= BOTS & FIREWALL: DETAILED LOG =================
        case 'analytics_bots_logs':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = max(5, min(100, (int) ($_GET['per_page'] ?? 20)));
            $offset = ($page - 1) * $per_page;
            $statusFilter = trim($_GET['status'] ?? ''); // '' | 'blocked' | 'allowed' | 'malicious_bot' | 'good_bot'
            $search = trim($_GET['search'] ?? '');

            $range = $_GET['range'] ?? 'last_7_days';
            $cStart = $_GET['start_date'] ?? null;
            $cEnd = $_GET['end_date'] ?? null;
            $dateInfo = resolve_analytics_date_range($range, $cStart, $cEnd);

            $where = ['visit_date BETWEEN ? AND ?'];
            $params = [$dateInfo['curr_start_d'], $dateInfo['curr_end_d']];

            if ($statusFilter === 'blocked' || $statusFilter === 'allowed') {
                $where[] = 'action_taken = ?';
                $params[] = $statusFilter;
            } elseif (in_array($statusFilter, ['good_bot', 'suspicious_bot', 'malicious_bot'], true)) {
                $where[] = 'classification = ?';
                $params[] = $statusFilter;
            }

            if ($search !== '') {
                $where[] = '(bot_name LIKE ? OR ip_address LIKE ? OR request_uri LIKE ? OR user_agent LIKE ? OR block_reason LIKE ?)';
                $q = "%$search%";
                array_push($params, $q, $q, $q, $q, $q);
            }

            $whereClause = implode(' AND ', $where);
            $total = 0;
            $logs = [];
            try {
                $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM bot_logs WHERE $whereClause");
                $cntStmt->execute($params);
                $total = (int) $cntStmt->fetchColumn();

                $stmt = $pdo->prepare("
                    SELECT id, bot_name, bot_category, classification, action_taken, block_reason,
                           ip_address, user_agent, request_uri, referer, http_method, created_at
                    FROM bot_logs
                    WHERE $whereClause
                    ORDER BY id DESC
                    LIMIT $per_page OFFSET $offset
                ");
                $stmt->execute($params);
                $logs = $stmt->fetchAll();
            } catch (Exception $e) {
            }

            echo json_encode([
                'success' => true,
                'logs'    => $logs,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => max(1, (int) ceil($total / $per_page)),
                ],
            ]);
            break;

        // ================= BOTS & FIREWALL: RULES & SETTINGS CRUD =================
        case 'save_bot_rule':
            $ruleType = $_POST['rule_type'] ?? 'ua_pattern';
            $pattern = trim((string) ($_POST['pattern'] ?? ''));
            $ruleAction = ($_POST['rule_action'] ?? 'block') === 'allow' ? 'allow' : 'block';
            $note = trim((string) ($_POST['note'] ?? ''));

            if (!in_array($ruleType, ['ip', 'ua_pattern', 'bot_name'], true) || $pattern === '') {
                echo json_encode(['success' => false, 'message' => 'يرجى تحديد نوع القاعدة والقيمة المطلوبة.']);
                break;
            }
            if ($ruleType === 'ip' && !filter_var($pattern, FILTER_VALIDATE_IP)) {
                echo json_encode(['success' => false, 'message' => 'عنوان IP غير صالح.']);
                break;
            }

            try {
                $stmt = $pdo->prepare("
                    INSERT INTO bot_rules (rule_type, pattern, action, note, is_active)
                    VALUES (?, ?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE action = VALUES(action), note = VALUES(note), is_active = 1
                ");
                $stmt->execute([$ruleType, $pattern, $ruleAction, $note !== '' ? $note : null]);
                echo json_encode(['success' => true, 'message' => $ruleAction === 'block' ? "تم حظر ({$pattern}) بنجاح." : "تم السماح لـ ({$pattern}) بنجاح."]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'تعذر حفظ القاعدة: ' . $e->getMessage()]);
            }
            break;

        case 'toggle_bot_rule':
            $id = (int) ($_POST['id'] ?? 0);
            $isActive = (int) ($_POST['is_active'] ?? 0) ? 1 : 0;
            $pdo->prepare("UPDATE bot_rules SET is_active = ? WHERE id = ?")->execute([$isActive, $id]);
            echo json_encode(['success' => true, 'message' => $isActive ? 'تم تفعيل القاعدة.' : 'تم تعطيل القاعدة.']);
            break;

        case 'delete_bot_rule':
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM bot_rules WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم حذف القاعدة.']);
            break;

        case 'save_bot_settings':
            $keys = ['bot_guard_enabled', 'bot_block_malicious', 'bot_block_scrapers', 'bot_rate_limit_per_min', 'bot_auto_block_on_probe'];
            foreach ($keys as $k) {
                if (isset($_POST[$k])) {
                    $val = trim((string) $_POST[$k]);
                    if ($k === 'bot_rate_limit_per_min') {
                        $val = (string) max(0, min(2000, (int) $val));
                    } else {
                        $val = ($val === '1' || $val === 'true') ? '1' : '0';
                    }
                    save_setting($k, $val);
                }
            }
            echo json_encode(['success' => true, 'message' => 'تم حفظ إعدادات حماية البوتات بنجاح.']);
            break;

        // ================= GOOGLE MEDIAPARTNERS CRAWL LOG =================
        case 'analytics_google_crawler':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = 25;
            $offset = ($page - 1) * $per_page;
            $botPattern = '%Mediapartners-Google%';
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM jb_promo_clicks WHERE user_agent LIKE ?");
            $countStmt->execute([$botPattern]);
            $total = (int) $countStmt->fetchColumn();
            $stmt = $pdo->prepare("
                SELECT id, product_id, post_id, page_url, device_type, ip_hash, referrer,
                       user_agent, clicked_at AS visited_at
                FROM jb_promo_clicks
                WHERE user_agent LIKE ?
                ORDER BY clicked_at DESC, id DESC
                LIMIT $per_page OFFSET $offset
            ");
            $stmt->execute([$botPattern]);
            echo json_encode([
                'success' => true,
                'visits' => $stmt->fetchAll(),
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => max(1, (int) ceil($total / $per_page)),
                ],
            ]);
            break;

        // ================= ANALYTICS: CATEGORIES TABLE =================
        case 'analytics_categories_table':
            $stmt = $pdo->query("
                SELECT c.id, c.name, c.slug, c.status, c.show_in_header,
                       COUNT(p.id) AS posts_count,
                       COALESCE(SUM(p.views), 0) AS total_views,
                       COALESCE(ROUND(AVG(p.views)), 0) AS avg_views,
                       (
                         SELECT COUNT(*)
                         FROM site_visits sv
                         WHERE sv.category_id = c.id AND sv.visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                       ) AS visits_7d,
                       (
                         SELECT COUNT(cm.id)
                         FROM news_comments cm
                         JOIN news_posts np ON np.id = cm.post_id
                         WHERE np.category_id = c.id AND cm.deleted_at IS NULL
                       ) AS comments_count
                FROM news_categories c
                LEFT JOIN news_posts p ON p.category_id = c.id AND p.deleted_at IS NULL
                GROUP BY c.id, c.name, c.slug, c.status, c.show_in_header
                ORDER BY total_views DESC, posts_count DESC
            ");
            echo json_encode([
                'success' => true,
                'categories' => $stmt->fetchAll()
            ]);
            break;

        // ================= OVERVIEW STATS =================
        case 'get_stats':
            $total_posts = (int) $pdo->query("SELECT COUNT(*) FROM news_posts WHERE deleted_at IS NULL AND (post_type = 'article' OR post_type IS NULL OR post_type = '')")->fetchColumn();
            $total_shorts = (int) $pdo->query("SELECT COUNT(*) FROM news_posts WHERE deleted_at IS NULL AND post_type = 'post'")->fetchColumn();
            $total_short_links = (int) $pdo->query("SELECT COUNT(*) FROM short_links WHERE deleted_at IS NULL")->fetchColumn();
            $total_views = (int) ($pdo->query("SELECT SUM(views) FROM news_posts WHERE deleted_at IS NULL")->fetchColumn() ?: 0);
            $total_cats = (int) $pdo->query("SELECT COUNT(*) FROM news_categories")->fetchColumn();
            $total_comments = (int) $pdo->query("SELECT COUNT(*) FROM news_comments WHERE deleted_at IS NULL")->fetchColumn();

            $active_banners = 0;
            try {
                $active_banners = (int) $pdo->query("SELECT COUNT(*) FROM 9s_custom_banners WHERE is_active = 1 AND deleted_at IS NULL")->fetchColumn();
            } catch (Exception $e) {
            }

            $today = [
                'visitors' => 0, 'visits' => 0, 'article_visits' => 0, 'short_visits' => 0,
                'banner_clicks' => 0, 'good_bots' => 0, 'blocked_bots' => 0,
            ];
            $top_posts = [];
            $top_shorts = [];
            $top_banners = [];
            $recent_bots = [];
            $jbBotFilter = bot_sql_exclude_condition();
            $bannerMap = get_banner_catalog_map($pdo);

            try {
                $tRow = $pdo->query("
                    SELECT COUNT(DISTINCT visitor_hash) AS uv,
                           COUNT(*) AS tv,
                           SUM(CASE WHEN page_type = 'article' THEN 1 ELSE 0 END) AS art,
                           SUM(CASE WHEN page_type IN ('short_post','short_link') THEN 1 ELSE 0 END) AS sh
                    FROM site_visits WHERE visit_date = CURDATE()
                ")->fetch() ?: [];
                $today['visitors'] = (int) ($tRow['uv'] ?? 0);
                $today['visits'] = (int) ($tRow['tv'] ?? 0);
                $today['article_visits'] = (int) ($tRow['art'] ?? 0);
                $today['short_visits'] = (int) ($tRow['sh'] ?? 0);

                $today['banner_clicks'] = (int) $pdo->query("SELECT COUNT(*) FROM jb_promo_clicks WHERE DATE(clicked_at) = CURDATE() AND $jbBotFilter")->fetchColumn();

                $bRow = $pdo->query("
                    SELECT SUM(CASE WHEN action_taken = 'allowed' THEN 1 ELSE 0 END) AS g,
                           SUM(CASE WHEN action_taken = 'blocked' THEN 1 ELSE 0 END) AS b
                    FROM bot_logs WHERE visit_date = CURDATE()
                ")->fetch() ?: [];
                $today['good_bots'] = (int) ($bRow['g'] ?? 0);
                $today['blocked_bots'] = (int) ($bRow['b'] ?? 0);

                $top_posts = $pdo->query("
                    SELECT p.id, p.title, p.slug, p.views,
                           (SELECT COUNT(*) FROM site_visits sv WHERE sv.post_id = p.id AND sv.visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)) AS visits_7d
                    FROM news_posts p
                    WHERE p.deleted_at IS NULL AND (p.post_type = 'article' OR p.post_type IS NULL OR p.post_type = '')
                    ORDER BY visits_7d DESC, p.views DESC LIMIT 5
                ")->fetchAll();

                $top_shorts = $pdo->query("
                    SELECT p.id, p.title, p.slug, p.views,
                           (SELECT COUNT(*) FROM site_visits sv WHERE sv.post_id = p.id AND sv.visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)) AS visits_7d
                    FROM news_posts p
                    WHERE p.deleted_at IS NULL AND p.post_type = 'post'
                    ORDER BY visits_7d DESC, p.views DESC LIMIT 5
                ")->fetchAll();

                $bTop = $pdo->query("
                    SELECT product_id, COUNT(*) AS clicks_7d
                    FROM jb_promo_clicks
                    WHERE clicked_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND $jbBotFilter AND product_id IS NOT NULL AND product_id != ''
                    GROUP BY product_id ORDER BY clicks_7d DESC LIMIT 5
                ")->fetchAll();
                foreach ($bTop as $bt) {
                    $pid = (string) $bt['product_id'];
                    $top_banners[] = [
                        'id'        => $pid,
                        'name'      => $bannerMap[$pid]['name'] ?? $pid,
                        'clicks_7d' => (int) $bt['clicks_7d'],
                    ];
                }

                $recent_bots = $pdo->query("
                    SELECT bot_name, classification, action_taken, ip_address, request_uri, created_at
                    FROM bot_logs ORDER BY id DESC LIMIT 6
                ")->fetchAll();
            } catch (Exception $e) {
            }

            echo json_encode([
                'success' => true,
                'stats' => [
                    'posts'       => $total_posts,
                    'shorts'      => $total_shorts,
                    'short_links' => $total_short_links,
                    'views'       => $total_views,
                    'categories'  => $total_cats,
                    'comments'    => $total_comments,
                    'banners'     => $active_banners,
                ],
                'today'       => $today,
                'top_posts'   => $top_posts,
                'top_shorts'  => $top_shorts,
                'top_banners' => $top_banners,
                'recent_bots' => $recent_bots,
            ]);
            break;

        // ================= POSTS CRUD =================
        case 'list_posts':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = max(1, min(50, (int) ($_GET['per_page'] ?? 20)));
            $offset = ($page - 1) * $per_page;
            $search = trim((string) ($_GET['search'] ?? ''));
            $filterStatus = trim((string) ($_GET['status'] ?? ''));
            $filterCat = (int) ($_GET['category_id'] ?? 0);

            $where = ["p.deleted_at IS NULL", "(p.post_type = 'article' OR p.post_type IS NULL OR p.post_type = '')"];
            $params = [];

            if ($search !== '') {
                $where[] = "(p.title LIKE ? OR p.short_code LIKE ? OR p.slug LIKE ?)";
                $like = '%' . $search . '%';
                array_push($params, $like, $like, $like);
            }
            if ($filterStatus !== '' && in_array($filterStatus, ['published', 'draft', 'archived'], true)) {
                $where[] = "p.status = ?";
                $params[] = $filterStatus;
            }
            if ($filterCat > 0) {
                $where[] = "p.category_id = ?";
                $params[] = $filterCat;
            }

            $whereClause = implode(' AND ', $where);
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM news_posts p WHERE $whereClause");
            $cntStmt->execute($params);
            $total = (int) $cntStmt->fetchColumn();
            $total_pages = max(1, (int) ceil($total / $per_page));

            $stmt = $pdo->prepare("
                SELECT p.id, p.title, p.status, p.views, p.created_at, p.image, p.short_code, p.slug, p.post_type, p.category_id,
                    c.name AS category_name
                FROM news_posts p
                LEFT JOIN news_categories c ON c.id = p.category_id
                WHERE $whereClause
                ORDER BY p.id DESC
                LIMIT $per_page OFFSET $offset
            ");
            $stmt->execute($params);

            $categories = $pdo->query("SELECT id, name FROM news_categories WHERE deleted_at IS NULL ORDER BY id ASC")->fetchAll();

            echo json_encode([
                'success' => true,
                'posts' => $stmt->fetchAll(),
                'categories' => $categories,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $total_pages
                ]
            ]);
            break;

        case 'get_post':
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT id, title, category_id, content, excerpt, status, short_code, post_id, image, metas, post_type FROM news_posts WHERE id = ?");
            $stmt->execute([$id]);
            $post = $stmt->fetch();
            if ($post) {
                echo json_encode(['success' => true, 'post' => $post]);
            } else {
                echo json_encode(['success' => false, 'message' => 'الخبر غير موجود.']);
            }
            break;

        case 'save_post':
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            $title = trim($_POST['title'] ?? '');
            $category_id = (int) ($_POST['category_id'] ?? 0);
            $content = trim($_POST['content'] ?? '');
            $excerpt = trim($_POST['excerpt'] ?? '');
            $status = $_POST['status'] ?? 'draft';

            if (empty($title) || empty($content)) {
                echo json_encode(['success' => false, 'message' => 'العنوان والمحتوى حقول إجبارية.']);
                exit;
            }

            // Image upload handling
            $image = handle_image_upload('image');
            if (!$image && !empty($_POST['image_url'])) {
                $image = handle_image_from_url($_POST['image_url']);
            }

            $emailNotice = '';
            $notifyEmail = (string) ($_POST['notify_email_subscribers'] ?? '0') === '1';

            if ($id) {
                // Update
                $slug = generate_post_slug($title, $pdo, $id);
                if ($image) {
                    $stmt = $pdo->prepare("
                        UPDATE news_posts 
                        SET title = ?, category_id = ?, content = ?, excerpt = ?, status = ?, slug = ?, image = ?, post_type = 'article'
                        WHERE id = ?
                    ");
                    $stmt->execute([$title, $category_id, $content, $excerpt, $status, $slug, $image, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE news_posts 
                        SET title = ?, category_id = ?, content = ?, excerpt = ?, status = ?, slug = ?, post_type = 'article'
                        WHERE id = ?
                    ");
                    $stmt->execute([$title, $category_id, $content, $excerpt, $status, $slug, $id]);
                }
                if ($notifyEmail && $status === 'published') {
                    $postImg = $image;
                    if (!$postImg) {
                        $imgStmt = $pdo->prepare("SELECT image FROM news_posts WHERE id = ? LIMIT 1");
                        $imgStmt->execute([$id]);
                        $postImg = (string) ($imgStmt->fetchColumn() ?: '');
                    }
                    require_once __DIR__ . '/../email-helper.php';
                    $mailRes = resend_send_new_post_to_subscribers($pdo, [
                        'title' => $title,
                        'slug' => $slug,
                        'excerpt' => $excerpt,
                        'image' => $postImg,
                    ]);
                    if (!empty($mailRes['sent']) || !empty($mailRes['queued'])) {
                        $emailNotice = ' (' . ($mailRes['message'] ?? ('تم إرسال ' . (int)$mailRes['sent'])) . ')';
                    }
                }
            } else {
                // Insert: Generate unique post_id and short_code
                $slug = generate_post_slug($title, $pdo);

                // post_id uniqueness check
                do {
                    $post_id = sprintf("%05d", rand(1, 99999));
                    $chk = $pdo->prepare("SELECT id FROM news_posts WHERE post_id = ?");
                    $chk->execute([$post_id]);
                } while ($chk->fetch());

                // short_code uniqueness check
                do {
                    $short_code = substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 4);
                    $chk = $pdo->prepare("SELECT id FROM news_posts WHERE short_code = ?");
                    $chk->execute([$short_code]);
                } while ($chk->fetch());

                $stmt = $pdo->prepare("
                    INSERT INTO news_posts (post_id, short_code, auther_id, category_id, title, slug, excerpt, content, metas, image, status, post_type)
                    VALUES (?, ?, 1, ?, ?, ?, ?, ?, '', ?, ?, 'article')
                ");
                $stmt->execute([$post_id, $short_code, $category_id, $title, $slug, $excerpt, $content, $image ?: '', $status]);
                if ($status === 'published') {
                    require_once __DIR__ . '/../push-helper.php';
                    push_notify_new_post($pdo, ['title' => $title, 'slug' => $slug, 'image' => $image ?: '']);
                    if ($notifyEmail) {
                        require_once __DIR__ . '/../email-helper.php';
                        $mailRes = resend_send_new_post_to_subscribers($pdo, [
                            'title' => $title,
                            'slug' => $slug,
                            'excerpt' => $excerpt,
                            'image' => $image ?: '',
                        ]);
                        if (!empty($mailRes['sent']) || !empty($mailRes['queued'])) {
                            $emailNotice = ' (' . ($mailRes['message'] ?? ('تم إرسال ' . (int)$mailRes['sent'])) . ')';
                        }
                    }
                }
            }
            echo json_encode(['success' => true, 'message' => 'تم حفظ الخبر بنجاح.' . $emailNotice]);
            break;

        case 'delete_post':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE news_posts SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم نقل الخبر إلى سلة المهملات.']);
            break;

        case 'bulk_delete_posts':
            $rawIds = $_POST['ids'] ?? '';
            $decoded = is_array($rawIds) ? $rawIds : (json_decode((string) $rawIds, true) ?: explode(',', (string) $rawIds));
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $decoded), fn($v) => $v > 0)));
            if (empty($ids)) {
                echo json_encode(['success' => false, 'message' => 'لم يتم تحديد أي مقال.']);
                break;
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("UPDATE news_posts SET deleted_at = NOW() WHERE id IN ($placeholders) AND deleted_at IS NULL");
            $stmt->execute($ids);
            echo json_encode(['success' => true, 'message' => 'تم نقل ' . $stmt->rowCount() . ' مقال(ات) إلى سلة المهملات.']);
            break;

        // ================= SHORT POSTS CRUD (post_type = 'post') =================
        case 'list_short_posts':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = max(1, min(50, (int) ($_GET['per_page'] ?? 15)));
            $offset = ($page - 1) * $per_page;
            $search = trim($_GET['search'] ?? '');
            $filterStatus = trim($_GET['status'] ?? '');

            $where = ["p.deleted_at IS NULL", "p.post_type = 'post'"];
            $params = [];

            if (!empty($search)) {
                $where[] = "(p.title LIKE ? OR p.excerpt LIKE ? OR p.content LIKE ? OR p.slug LIKE ?)";
                $like = '%' . $search . '%';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }

            if (!empty($filterStatus) && in_array($filterStatus, ['published', 'draft', 'archived'])) {
                $where[] = "p.status = ?";
                $params[] = $filterStatus;
            }

            $whereClause = implode(' AND ', $where);

            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM news_posts p WHERE $whereClause");
            $countStmt->execute($params);
            $total = (int) $countStmt->fetchColumn();
            $total_pages = max(1, (int) ceil($total / $per_page));

            $sql = "
                SELECT p.id, p.title, p.slug, p.excerpt, p.content, p.metas, p.status, p.views, p.created_at, p.image, p.short_code, p.post_type,
                       c.name AS category_name
                FROM news_posts p
                LEFT JOIN news_categories c ON c.id = p.category_id
                WHERE $whereClause
                ORDER BY p.id DESC
                LIMIT $per_page OFFSET $offset
            ";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $posts = $stmt->fetchAll();

            // Decode metas for JSON-friendly payload
            foreach ($posts as &$postItem) {
                if (!empty($postItem['metas'])) {
                    $decoded = json_decode($postItem['metas'], true);
                    $postItem['metas_parsed'] = is_array($decoded) ? $decoded : null;
                } else {
                    $postItem['metas_parsed'] = null;
                }
            }
            unset($postItem);

            echo json_encode([
                'success' => true,
                'posts' => $posts,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $total_pages
                ]
            ]);
            break;

        case 'get_short_post':
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT p.id, p.title, p.slug, p.category_id, p.content, p.excerpt, p.metas, p.status, p.short_code, p.post_id, p.image, p.post_type, p.created_at,
                       c.name AS category_name
                FROM news_posts p
                LEFT JOIN news_categories c ON c.id = p.category_id
                WHERE p.id = ? AND p.post_type = 'post' AND p.deleted_at IS NULL
            ");
            $stmt->execute([$id]);
            $post = $stmt->fetch();
            if ($post) {
                if (!empty($post['metas'])) {
                    $decoded = json_decode($post['metas'], true);
                    $post['metas_parsed'] = is_array($decoded) ? $decoded : null;
                } else {
                    $post['metas_parsed'] = null;
                }
                echo json_encode(['success' => true, 'post' => $post]);
            } else {
                echo json_encode(['success' => false, 'message' => 'المنشور القصير غير موجود.']);
            }
            break;

        case 'generate_short_post_code':
            $code = function_exists('generate_short_post_code') 
                ? generate_short_post_code($pdo) 
                : substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 10);
            echo json_encode(['success' => true, 'slug' => $code]);
            break;

        case 'fetch_youtube_meta':
            $ytUrl = trim((string) ($_GET['url'] ?? $_POST['url'] ?? ''));
            if (!preg_match('/(?:youtube\.com\/(?:shorts\/|embed\/|watch\?.*?v=)|youtu\.be\/)([A-Za-z0-9_-]{11})/i', $ytUrl, $ym)) {
                echo json_encode(['success' => false, 'message' => 'رابط YouTube غير صالح.']);
                break;
            }
            $vid = $ym[1];
            $meta = fetch_youtube_short_metadata($vid);
            echo json_encode([
                'success' => true,
                'video_id' => $vid,
                'title' => $meta['title'],
                'description' => $meta['description'],
                'thumbnail_url' => $meta['thumbnail_url'],
            ]);
            break;

        case 'save_short_post':
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            $title = trim($_POST['title'] ?? '');
            $description = trim($_POST['content'] ?? ($_POST['description'] ?? ''));
            $excerpt = trim($_POST['excerpt'] ?? '');
            $youtubeUrlInput = trim($_POST['youtube_url'] ?? '');
            $category_id = !empty($_POST['category_id']) ? (int) $_POST['category_id'] : null;
            $status = $_POST['status'] ?? 'published';
            if (!in_array($status, ['published', 'draft', 'archived'])) {
                $status = 'published';
            }

            // Auto-fetch title, description & thumbnail when a YouTube URL is provided
            if ($youtubeUrlInput !== '' && preg_match('/(?:youtube\.com\/(?:shorts\/|embed\/|watch\?.*?v=)|youtu\.be\/)([A-Za-z0-9_-]{11})/i', $youtubeUrlInput, $ym)) {
                $ytMeta = fetch_youtube_short_metadata($ym[1]);
                if (empty($title) && !empty($ytMeta['title'])) {
                    $title = $ytMeta['title'];
                }
                if (empty($description) && !empty($ytMeta['description'])) {
                    $description = $ytMeta['description'];
                } elseif (empty($description) && !empty($title)) {
                    $description = $title;
                }
                if (empty($_POST['image_url']) && empty($_FILES['image']['name']) && !empty($ytMeta['thumbnail_url'])) {
                    $_POST['image_url'] = $ytMeta['thumbnail_url'];
                }
            }

            // Description / Content is required unless YouTube URL auto-filled it
            if (empty($description)) {
                echo json_encode(['success' => false, 'message' => 'محتوى أو وصف المنشور حقل إجباري (أو أضف رابط فيديو YouTube).']);
                exit;
            }

            // If title is empty, generate an automatic fallback from description
            if (empty($title)) {
                $plainDesc = trim(strip_tags($description));
                $title = mb_substr($plainDesc, 0, 70, 'UTF-8');
                if (mb_strlen($plainDesc, 'UTF-8') > 70) {
                    $title .= '...';
                }
                if (empty($title)) {
                    $title = 'منشور سريع';
                }
            }

            // Excerpt: use provided excerpt, or first 250 chars of description
            if (empty($excerpt)) {
                $excerpt = mb_substr(strip_tags($description), 0, 250, 'UTF-8');
            }

            // Handle Slug (code like "AjNz6hWej0")
            $slug = trim($_POST['slug'] ?? '');
            if (empty($slug)) {
                $slug = function_exists('generate_short_post_code') ? generate_short_post_code($pdo, $id) : substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 10);
            } else {
                // Clean slug: alphanumeric + dash + underscore
                $slug = preg_replace('/[^a-zA-Z0-9_\-]/', '', $slug);
                if (empty($slug)) {
                    $slug = function_exists('generate_short_post_code') ? generate_short_post_code($pdo, $id) : substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 10);
                }
                // Check uniqueness
                $slugChk = $pdo->prepare("SELECT id FROM news_posts WHERE slug = ?" . ($id ? " AND id != ?" : "") . " LIMIT 1");
                $slugChk->execute($id ? [$slug, $id] : [$slug]);
                if ($slugChk->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'رمز الرابط (Slug) مستخدم بالفعل، المرجو استخدام كود آخر.']);
                    exit;
                }
            }

            // Image handling (upload or external url)
            $image = handle_image_upload('image');
            $imageUrl = trim($_POST['image_url'] ?? '');

            // If an external URL is provided and no file was uploaded, download it to our uploads folder
            if (!$image && !empty($imageUrl)) {
                $downloaded = handle_image_from_url($imageUrl);
                if ($downloaded) {
                    $image = $downloaded;
                } else {
                    echo json_encode([
                        'success' => false,
                        'message' => 'تعذر تحميل وحفظ الصورة من الرابط المدخل. يرجى التأكد من أن الرابط مباشر لصورة صالحة أو رفعها من الجهاز.'
                    ]);
                    exit;
                }
            }

            // Meta tags for Google SEO
            $metaTitle = trim($_POST['meta_title'] ?? '');
            if (empty($metaTitle)) {
                $metaTitle = $title . ' | أخبار المغرب';
            }

            $metaDesc = trim($_POST['meta_description'] ?? '');
            if (empty($metaDesc)) {
                $metaDesc = mb_substr(strip_tags($description), 0, 155, 'UTF-8');
            }

            $metaKeywords = trim($_POST['meta_keywords'] ?? '');
            $youtubeUrl = trim($_POST['youtube_url'] ?? '');
            $targetUrl = trim($_POST['target_url'] ?? '');

            $ogImage = $image ? IMAGE_BASE_URL . $image : FALLBACK_IMAGE;

            $siteUrl = rtrim(get_setting('site_url', 'https://9sty.com'), '/');
            $metasArray = [
                'meta_title'       => $metaTitle,
                'meta_description' => $metaDesc,
                'keywords'         => $metaKeywords,
                'youtube_url'      => $youtubeUrl,
                'target_url'       => $targetUrl,
                'canonical'        => $siteUrl . '/' . $slug,
                'og_title'         => $metaTitle,
                'og_description'   => $metaDesc,
                'og_image'         => $ogImage,
                'robots'           => 'index, follow',
                'google_bot'       => 'index, follow, max-snippet:-1, max-image-preview:large',
                'schema_type'      => 'NewsArticle'
            ];
            $metasJson = json_encode($metasArray, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if ($id) {
                // Update
                if ($image) {
                    $stmt = $pdo->prepare("
                        UPDATE news_posts
                        SET title = ?, slug = ?, category_id = ?, content = ?, excerpt = ?, status = ?, metas = ?, image = ?, post_type = 'post'
                        WHERE id = ? AND post_type = 'post'
                    ");
                    $stmt->execute([$title, $slug, $category_id, $description, $excerpt, $status, $metasJson, $image, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE news_posts
                        SET title = ?, slug = ?, category_id = ?, content = ?, excerpt = ?, status = ?, metas = ?, post_type = 'post'
                        WHERE id = ? AND post_type = 'post'
                    ");
                    $stmt->execute([$title, $slug, $category_id, $description, $excerpt, $status, $metasJson, $id]);
                }
            } else {
                // Insert: Generate unique post_id and short_code
                do {
                    $post_id = sprintf("%05d", rand(1, 99999));
                    $chk = $pdo->prepare("SELECT id FROM news_posts WHERE post_id = ?");
                    $chk->execute([$post_id]);
                } while ($chk->fetch());

                do {
                    $short_code = substr(str_shuffle('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 4);
                    $chk = $pdo->prepare("SELECT id FROM news_posts WHERE short_code = ?");
                    $chk->execute([$short_code]);
                } while ($chk->fetch());

                $chosenImage = $image ?: '';

                $stmt = $pdo->prepare("
                    INSERT INTO news_posts (post_id, short_code, auther_id, category_id, title, slug, excerpt, content, metas, image, status, post_type)
                    VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, 'post')
                ");
                $stmt->execute([$post_id, $short_code, $category_id, $title, $slug, $excerpt, $description, $metasJson, $chosenImage, $status]);
            }

            echo json_encode([
                'success' => true,
                'message' => 'تم حفظ المنشور القصير بنجاح.',
                'slug' => $slug
            ]);
            break;

        case 'delete_short_post':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE news_posts SET deleted_at = NOW() WHERE id = ? AND post_type = 'post' AND deleted_at IS NULL");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم نقل المنشور إلى سلة المهملات.']);
            break;

        // ================= CATEGORIES CRUD =================
        case 'list_categories':
            $stmt = $pdo->query("SELECT id, name, slug, status, show_in_header, meta_title, meta_description FROM news_categories ORDER BY id DESC");
            echo json_encode(['success' => true, 'categories' => $stmt->fetchAll()]);
            break;

        case 'save_category':
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            $name = trim($_POST['name'] ?? '');
            $status = $_POST['status'] ?? 'active';
            $show_in_header = isset($_POST['show_in_header']) ? (int) $_POST['show_in_header'] : 1;
            $meta_title = trim($_POST['meta_title'] ?? '');
            $meta_description = trim($_POST['meta_description'] ?? '');

            if (empty($name)) {
                echo json_encode(['success' => false, 'message' => 'اسم القسم حقل إجباري.']);
                exit;
            }

            if ($id) {
                $slug = generate_cat_slug($name, $pdo, $id);
                $stmt = $pdo->prepare("
                    UPDATE news_categories 
                    SET name = ?, slug = ?, status = ?, show_in_header = ?, meta_title = ?, meta_description = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$name, $slug, $status, $show_in_header, $meta_title, $meta_description, $id]);
            } else {
                $slug = generate_cat_slug($name, $pdo);
                $stmt = $pdo->prepare("
                    INSERT INTO news_categories (name, slug, status, show_in_header, at_home, meta_title, meta_description) 
                    VALUES (?, ?, ?, ?, 0, ?, ?)
                ");
                $stmt->execute([$name, $slug, $status, $show_in_header, $meta_title, $meta_description]);
            }
            echo json_encode(['success' => true, 'message' => 'تم حفظ القسم بنجاح.']);
            break;

        case 'delete_category':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM news_categories WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم حذف القسم بنجاح.']);
            break;

        // ================= ADSENSE CONFIG =================
        case 'list_adsense':
            $stmt = $pdo->query("SELECT id, slot_name, ad_client, ad_slot, ad_format, code, is_active FROM 9s_adsense ORDER BY id ASC");
            echo json_encode(['success' => true, 'adsense' => $stmt->fetchAll()]);
            break;

        case 'save_adsense':
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            $slot_name = trim($_POST['slot_name'] ?? '');
            $ad_client = trim($_POST['ad_client'] ?? '');
            $ad_slot = trim($_POST['ad_slot'] ?? '');
            $ad_format = trim($_POST['ad_format'] ?? 'auto');
            $code = trim($_POST['code'] ?? '');
            $is_active = isset($_POST['is_active']) ? (int) $_POST['is_active'] : 0;

            if (empty($slot_name)) {
                echo json_encode(['success' => false, 'message' => 'اسم المساحة الإعلانية حقل إجباري.']);
                exit;
            }

            // If custom code is empty, client/slot are required
            if (empty($code) && (empty($ad_client) || empty($ad_slot))) {
                echo json_encode(['success' => false, 'message' => 'يجب إدخال كود الإعلان المخصص أو ملء معرفات جوجل أدسنس (Client & Slot).']);
                exit;
            }

            // Uniqueness check for slot_name if new
            if (!$id) {
                $chk = $pdo->prepare("SELECT id FROM 9s_adsense WHERE slot_name = ?");
                $chk->execute([$slot_name]);
                if ($chk->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'اسم المساحة الإعلانية مستخدم بالفعل!']);
                    exit;
                }
            }

            if ($id) {
                $stmt = $pdo->prepare("
                    UPDATE 9s_adsense 
                    SET slot_name = ?, ad_client = ?, ad_slot = ?, ad_format = ?, code = ?, is_active = ? 
                    WHERE id = ?
                ");
                $stmt->execute([$slot_name, $ad_client, $ad_slot, $ad_format, $code ?: null, $is_active, $id]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO 9s_adsense (slot_name, ad_client, ad_slot, ad_format, code, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$slot_name, $ad_client, $ad_slot, $ad_format, $code ?: null, $is_active]);
            }
            echo json_encode(['success' => true, 'message' => 'تم حفظ إعدادات الإعلان بنجاح.']);
            break;

        case 'delete_adsense':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM 9s_adsense WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم حذف المساحة الإعلانية بنجاح.']);
            break;

        // ================= CUSTOM BANNERS CRUD =================
 case 'list_banners':
    try {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per_page = 50;
        $offset = ($page - 1) * $per_page;

        $botFilter = bot_sql_exclude_condition('c');
        $botFilterNoAlias = bot_sql_exclude_condition();

        // 1) Custom banners from 9s_custom_banners
        $stmt = $pdo->query("
            SELECT b.id, b.slug, b.name, b.image, b.url, b.price, b.promo_price, b.is_active, b.created_at,
                (SELECT COUNT(*) FROM jb_promo_clicks c WHERE c.product_id IN (b.slug, CONCAT('cb_', b.id)) AND $botFilter) AS total_clicks,
                (SELECT COUNT(*) FROM jb_promo_clicks c WHERE c.product_id IN (b.slug, CONCAT('cb_', b.id)) AND $botFilter AND c.clicked_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS clicks_7d,
                (SELECT COUNT(*) FROM jb_promo_clicks c WHERE c.product_id IN (b.slug, CONCAT('cb_', b.id)) AND $botFilter AND c.clicked_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS clicks_30d,
                (SELECT COUNT(DISTINCT ip_hash) FROM jb_promo_clicks c WHERE c.product_id IN (b.slug, CONCAT('cb_', b.id)) AND $botFilter) AS unique_ips,
                (SELECT MAX(clicked_at) FROM jb_promo_clicks c WHERE c.product_id IN (b.slug, CONCAT('cb_', b.id)) AND $botFilter) AS last_click
            FROM 9s_custom_banners b
            WHERE b.deleted_at IS NULL
        ");
        $banners = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['is_janabio'] = false;
            $banners[] = $row;
        }

        // 2) JanaBio banners from janabio-products.php + aggregated jb_promo_clicks
        require_once __DIR__ . '/../janabio-products.php';
        $jbProducts = get_janabio_products(false);
        $clickAgg = [];
        try {
            $aggStmt = $pdo->query("
                SELECT product_id,
                       COUNT(*) AS total_clicks,
                       SUM(CASE WHEN clicked_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS clicks_7d,
                       SUM(CASE WHEN clicked_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS clicks_30d,
                       COUNT(DISTINCT ip_hash) AS unique_ips,
                       MAX(clicked_at) AS last_click
                FROM jb_promo_clicks
                WHERE $botFilterNoAlias AND product_id IS NOT NULL AND product_id != ''
                GROUP BY product_id
            ");
            foreach ($aggStmt->fetchAll() as $aggRow) {
                $clickAgg[(string)$aggRow['product_id']] = $aggRow;
            }
        } catch (Exception $e) {}

        $nameMap = [];
        foreach ($banners as $cb) {
            $nameMap[(string)$cb['slug']] = $cb['name'];
            $nameMap['cb_' . $cb['id']] = $cb['name'];
        }

        foreach ($jbProducts as $jp) {
            if (!empty($jp['is_custom'])) continue;
            $pid = (string)($jp['id'] ?? '');
            if ($pid === '') continue;
            $c = $clickAgg[$pid] ?? null;
            $nameMap[$pid] = $jp['name'] ?? $pid;
            $banners[] = [
                'id' => $pid,
                'slug' => $pid,
                'name' => $jp['name'] ?? ('JanaBio #' . $pid),
                'image' => $jp['image'] ?? '',
                'url' => $jp['url'] ?? '',
                'price' => $jp['price'] ?? null,
                'promo_price' => $jp['promo_price'] ?? null,
                'is_active' => !empty($jp['in_stock']) ? 1 : 0,
                'created_at' => null,
                'total_clicks' => (int)($c['total_clicks'] ?? 0),
                'clicks_7d' => (int)($c['clicks_7d'] ?? 0),
                'clicks_30d' => (int)($c['clicks_30d'] ?? 0),
                'unique_ips' => (int)($c['unique_ips'] ?? 0),
                'last_click' => $c['last_click'] ?? null,
                'is_janabio' => true,
            ];
        }

        $affCode = janabio_get_affiliate_code();
        foreach ($banners as &$bItem) {
            if (!empty($bItem['url'])) {
                $bItem['url'] = janabio_append_affiliate_ref((string) $bItem['url'], $affCode);
            }
        }
        unset($bItem);

        usort($banners, function ($a, $b) {
            $cmp = ((int)$b['total_clicks']) <=> ((int)$a['total_clicks']);
            return $cmp !== 0 ? $cmp : strcmp((string)$b['id'], (string)$a['id']);
        });

        $total = count($banners);
        $total_pages = max(1, (int)ceil($total / $per_page));
        $pagedBanners = array_slice($banners, $offset, $per_page);

        // إجمالي النقرات + إحصائيات عامة + توزيع أماكن النقرات (المخصصة + JanaBio)
        $placementLabels = [
            'home_top_banner'     => 'أعلى الرئيسية (تحت الخبر الرئيسي)',
            'home_feed'           => 'داخل خلاصة الرئيسية',
            'category_top_banner' => 'أعلى صفحة القسم',
            'category_feed'       => 'داخل خلاصة القسم',
            'article_top'         => 'بداية المقال (تحت الصورة)',
            'article_inline'      => 'داخل نص المقال',
            'article_bottom'      => 'نهاية المقال',
            'sidebar'             => 'القائمة الجانبية (Sidebar)',
            'mobile_sticky'       => 'الشريط السفلي للموبايل',
            'short_reel'          => 'شريحة عرض صغيرة داخل الريلز',
            'short_reel_slide'    => 'شريحة بانر كاملة داخل الريلز',
            'unknown'             => 'غير محدد (نقرات قديمة)',
        ];
        $stats = ['total_clicks' => 0, 'total_unique_ips' => 0, 'top_banner' => '—', 'top_placement' => '—'];
        $placementStats = [];
        try {
            $s = $pdo->query("
                SELECT COUNT(*) AS total_clicks,
                       COUNT(DISTINCT ip_hash) AS unique_ips
                FROM jb_promo_clicks
                WHERE $botFilterNoAlias
            ")->fetch();
            $stats['total_clicks'] = (int)($s['total_clicks'] ?? 0);
            $stats['total_unique_ips'] = (int)($s['unique_ips'] ?? 0);
            $top = $pdo->query("
                SELECT product_id, COUNT(*) AS c
                FROM jb_promo_clicks
                WHERE $botFilterNoAlias AND product_id IS NOT NULL AND product_id != ''
                GROUP BY product_id ORDER BY c DESC LIMIT 1
            ")->fetch();
            if ($top) {
                $topPid = (string)$top['product_id'];
                $stats['top_banner'] = $nameMap[$topPid] ?? $topPid;
            }
            $plRows = $pdo->query("
                SELECT COALESCE(NULLIF(placement, ''), 'unknown') AS placement,
                       COUNT(*) AS clicks,
                       COUNT(DISTINCT ip_hash) AS unique_ips
                FROM jb_promo_clicks
                WHERE $botFilterNoAlias
                GROUP BY placement
                ORDER BY clicks DESC
            ")->fetchAll();
            $plTotal = max(1, $stats['total_clicks']);
            foreach ($plRows as $pr) {
                $key = (string)$pr['placement'];
                $clicks = (int)$pr['clicks'];
                $placementStats[] = [
                    'placement'  => $key,
                    'label'      => $placementLabels[$key] ?? $key,
                    'clicks'     => $clicks,
                    'unique_ips' => (int)$pr['unique_ips'],
                    'pct'        => round(($clicks / $plTotal) * 100, 1),
                ];
            }
            if (!empty($placementStats)) {
                $stats['top_placement'] = $placementStats[0]['label'];
            }
        } catch (Exception $e) {}

        echo json_encode([
            'success' => true,
            'banners' => $pagedBanners,
            'affiliate_code' => $affCode,
            'stats' => $stats,
            'placement_stats' => $placementStats,
            'placement_labels' => $placementLabels,
            'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'total_pages' => $total_pages],
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'خطأ في تحميل البنرات: ' . $e->getMessage()]);
    }
    break;

        case 'sync_janabio_products':
            require_once __DIR__ . '/../janabio-products.php';
            echo json_encode(janabio_refresh_cache());
            break;

        case 'banner_clicks':
            // تفاصيل نقرات بنر محدد
            $slug = trim($_GET['slug'] ?? '');
            $page = max(1, (int)($_GET['page'] ?? 1));
            $per_page = 20;
            $offset = ($page - 1) * $per_page;
            if ($slug === '') { echo json_encode(['success' => false, 'message' => 'slug مفقود']); break; }

            $botFilter = bot_sql_exclude_condition();
            try {
                $bStmt = $pdo->prepare("SELECT id FROM 9s_custom_banners WHERE slug = ? LIMIT 1");
                $bStmt->execute([$slug]);
                $bRow = $bStmt->fetch();
                $legacyId = $bRow ? ('cb_' . $bRow['id']) : $slug;

                $cnt = $pdo->prepare("SELECT COUNT(*) FROM jb_promo_clicks WHERE product_id IN (?, ?) AND $botFilter");
                $cnt->execute([$slug, $legacyId]);
                $total = (int)$cnt->fetchColumn();

                $placementLabels = [
                    'home_top_banner'     => 'أعلى الرئيسية',
                    'home_feed'           => 'خلاصة الرئيسية',
                    'category_top_banner' => 'أعلى القسم',
                    'category_feed'       => 'خلاصة القسم',
                    'article_top'         => 'بداية المقال',
                    'article_inline'      => 'داخل المقال',
                    'article_bottom'      => 'نهاية المقال',
                    'sidebar'             => 'القائمة الجانبية',
                    'mobile_sticky'       => 'شريط الموبايل',
                    'short_reel'          => 'شريحة عرض بالريلز',
                    'short_reel_slide'    => 'بانر كامل بالريلز',
                    'unknown'             => 'غير محدد',
                ];

                $stmt = $pdo->prepare("
                    SELECT id, COALESCE(NULLIF(placement, ''), 'unknown') AS placement,
                           page_url, device_type, ip_hash, referrer, clicked_at, post_id, user_agent
                    FROM jb_promo_clicks
                    WHERE product_id IN (?, ?) AND $botFilter
                    ORDER BY clicked_at DESC LIMIT $per_page OFFSET $offset
                ");
                $stmt->execute([$slug, $legacyId]);
                $clicks = $stmt->fetchAll();

                $plStmt = $pdo->prepare("
                    SELECT COALESCE(NULLIF(placement, ''), 'unknown') AS placement, COUNT(*) AS clicks
                    FROM jb_promo_clicks
                    WHERE product_id IN (?, ?) AND $botFilter
                    GROUP BY placement
                    ORDER BY clicks DESC
                ");
                $plStmt->execute([$slug, $legacyId]);
                $plBreakdown = [];
                foreach ($plStmt->fetchAll() as $pr) {
                    $key = (string)$pr['placement'];
                    $plBreakdown[] = [
                        'placement' => $key,
                        'label'     => $placementLabels[$key] ?? $key,
                        'clicks'    => (int)$pr['clicks'],
                    ];
                }

                // إحصائيات
                $s = $pdo->prepare("
                    SELECT COUNT(DISTINCT ip_hash) AS ips,
                        COUNT(DISTINCT DATE(clicked_at)) AS days
                    FROM jb_promo_clicks WHERE product_id IN (?, ?) AND $botFilter
                ");
                $s->execute([$slug, $legacyId]);
                $summary = $s->fetch() ?: [];

                echo json_encode([
                    'success' => true,
                    'clicks' => $clicks,
                    'placement_breakdown' => $plBreakdown,
                    'placement_labels' => $placementLabels,
                    'summary' => [
                        'total' => $total,
                        'unique_ips' => (int)($summary['ips'] ?? 0),
                        'active_days' => (int)($summary['days'] ?? 0),
                    ],
                    'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'total_pages' => max(1, (int)ceil($total / $per_page))],
                ]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;
            
        case 'save_banner':
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            $name = trim($_POST['name'] ?? '');
            $url = trim($_POST['url'] ?? '');
            $price = trim($_POST['price'] ?? '');
            $promo_price = trim($_POST['promo_price'] ?? '');
            $is_active = isset($_POST['is_active']) ? (int) $_POST['is_active'] : 0;

            if (empty($name) || empty($url)) {
                echo json_encode(['success' => false, 'message' => 'اسم البنر والرابط حقول إجبارية.']);
                exit;
            }

            require_once __DIR__ . '/../janabio-products.php';
            $url = janabio_append_affiliate_ref($url);

            // Image handling (can upload file or use text input URL)
            $image = handle_image_upload('image');
            if (!$image && !empty($_POST['image_url'])) {
                $downloaded = handle_image_from_url(trim($_POST['image_url']));
                $image = $downloaded ?: trim($_POST['image_url']);
            }

            // If image is still empty and it's a new banner, return error
            if (!$id && !$image) {
                echo json_encode(['success' => false, 'message' => 'يجب رفع صورة للبنر أو وضع رابط صورة خارجي.']);
                exit;
            }

            if ($id) {
                if ($image) {
                    $stmt = $pdo->prepare("
                        UPDATE 9s_custom_banners 
                        SET name = ?, image = ?, url = ?, price = ?, promo_price = ?, is_active = ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $image, $url, $price ?: null, $promo_price ?: null, $is_active, $id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE 9s_custom_banners 
                        SET name = ?, url = ?, price = ?, promo_price = ?, is_active = ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$name, $url, $price ?: null, $promo_price ?: null, $is_active, $id]);
                }
            } else {
                $slug = generate_banner_slug($pdo);
                $stmt = $pdo->prepare("
                    INSERT INTO 9s_custom_banners (slug, name, image, url, price, promo_price, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$slug, $name, $image, $url, $price ?: null, $promo_price ?: null, $is_active]);
            }
            echo json_encode(['success' => true, 'message' => 'تم حفظ البنر بنجاح.']);
            break;

        case 'toggle_banner':
            $id = (int) ($_POST['id'] ?? 0);
            $is_active = (int) ($_POST['is_active'] ?? 0);
            $stmt = $pdo->prepare("UPDATE 9s_custom_banners SET is_active = ? WHERE id = ?");
            $stmt->execute([$is_active, $id]);
            echo json_encode(['success' => true, 'message' => 'تم تعديل حالة النشاط للبنر.']);
            break;

        case 'delete_banner':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE 9s_custom_banners SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم نقل البنر إلى سلة المهملات.']);
            break;

        // ================= COMMENTS MODERATION =================
        case 'list_comments':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = max(1, min(50, (int) ($_GET['per_page'] ?? 20)));
            $offset = ($page - 1) * $per_page;

            $total = (int) $pdo->query("SELECT COUNT(*) FROM news_comments WHERE deleted_at IS NULL")->fetchColumn();
            $total_pages = max(1, (int) ceil($total / $per_page));

            $stmt = $pdo->prepare("
                SELECT c.id, c.name, c.email, c.comment,
                       COALESCE(c.status, 'approved') AS status,
                       c.created_at, c.post_id, p.title AS post_title
                FROM news_comments c
                LEFT JOIN news_posts p ON p.id = c.post_id
                WHERE c.deleted_at IS NULL
                ORDER BY c.id DESC
                LIMIT :lim OFFSET :off
            ");
            $stmt->bindValue(':lim', $per_page, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();

            echo json_encode([
                'success' => true,
                'comments' => $stmt->fetchAll(),
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $total_pages
                ]
            ]);
            break;

        case 'get_comment':
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT id, name, email, comment, COALESCE(status, 'approved') AS status FROM news_comments WHERE id = ?");
            $stmt->execute([$id]);
            $comment = $stmt->fetch();
            if ($comment) {
                echo json_encode(['success' => true, 'comment' => $comment]);
            } else {
                echo json_encode(['success' => false, 'message' => 'التعليق غير موجود.']);
            }
            break;

        case 'save_comment':
            $id = (int) ($_POST['id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $comment = trim($_POST['comment'] ?? '');
            $status = $_POST['status'] ?? 'approved';

            if (!$id || empty($name) || empty($comment)) {
                echo json_encode(['success' => false, 'message' => 'الاسم والتعليق حقول إجبارية.']);
                exit;
            }

            $stmt = $pdo->prepare("UPDATE news_comments SET name = ?, comment = ?, status = ? WHERE id = ?");
            $stmt->execute([$name, $comment, $status, $id]);
            echo json_encode(['success' => true, 'message' => 'تم حفظ تعديل التعليق بنجاح.']);
            break;

        case 'toggle_hide_comment':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT status FROM news_comments WHERE id = ?");
            $stmt->execute([$id]);
            $curr = $stmt->fetchColumn() ?: 'approved';
            $newStatus = ($curr === 'hidden') ? 'approved' : 'hidden';

            $upd = $pdo->prepare("UPDATE news_comments SET status = ? WHERE id = ?");
            $upd->execute([$newStatus, $id]);
            $msg = ($newStatus === 'hidden') ? 'تم إخفاء التعليق من المقال.' : 'تم إظهار التعليق في المقال.';
            echo json_encode(['success' => true, 'message' => $msg, 'new_status' => $newStatus]);
            break;

        case 'delete_comment':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE news_comments SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم نقل التعليق إلى سلة المهملات.']);
            break;

        // ================= USERS MANAGEMENT =================
        case 'list_users':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = 50;
            $offset = ($page - 1) * $per_page;

            $total = (int) $pdo->query("SELECT COUNT(*) FROM 9s_users")->fetchColumn();
            $total_pages = max(1, (int) ceil($total / $per_page));

            $stmt = $pdo->prepare("
                SELECT id, username, email, role, created_at
                FROM 9s_users ORDER BY id DESC
                LIMIT :lim OFFSET :off
            ");
            $stmt->bindValue(':lim', $per_page, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();

            echo json_encode([
                'success' => true,
                'users' => $stmt->fetchAll(),
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $total_pages
                ]
            ]);
            break;

        case 'save_user':
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $role = (int) ($_POST['role'] ?? 0);
            $password = $_POST['password'] ?? '';

            if (empty($username) || empty($email)) {
                echo json_encode(['success' => false, 'message' => 'اسم المستخدم والبريد الإلكتروني حقول إجبارية.']);
                exit;
            }

            if ($id) {
                // Check uniqueness for email/username excluding current ID
                $chk = $pdo->prepare("SELECT id FROM 9s_users WHERE (username = ? OR email = ?) AND id != ?");
                $chk->execute([$username, $email, $id]);
                if ($chk->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'اسم المستخدم أو البريد الإلكتروني مستخدم بالفعل!']);
                    exit;
                }

                if (!empty($password)) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE 9s_users SET username = ?, email = ?, password = ?, role = ? WHERE id = ?");
                    $stmt->execute([$username, $email, $hash, $role, $id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE 9s_users SET username = ?, email = ?, role = ? WHERE id = ?");
                    $stmt->execute([$username, $email, $role, $id]);
                }
            } else {
                if (empty($password)) {
                    echo json_encode(['success' => false, 'message' => 'كلمة المرور حقل إجباري للحساب الجديد.']);
                    exit;
                }

                // Check uniqueness for email/username
                $chk = $pdo->prepare("SELECT id FROM 9s_users WHERE username = ? OR email = ?");
                $chk->execute([$username, $email]);
                if ($chk->fetch()) {
                    echo json_encode(['success' => false, 'message' => 'اسم المستخدم أو البريد الإلكتروني مستخدم بالفعل!']);
                    exit;
                }

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO 9s_users (username, email, password, role) VALUES (?, ?, ?, ?)");
                $stmt->execute([$username, $email, $hash, $role]);
            }
            echo json_encode(['success' => true, 'message' => 'تم حفظ حساب المستخدم بنجاح.']);
            break;

        case 'delete_user':
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === (int) ($_SESSION['admin_user_id'] ?? 0)) {
                echo json_encode(['success' => false, 'message' => 'لا يمكنك حذف حسابك الحالي أثناء تسجيل الدخول!']);
                exit;
            }
            $stmt = $pdo->prepare("DELETE FROM 9s_users WHERE id = ?");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم حذف حساب المستخدم بنجاح.']);
            break;

        // ================= SETTINGS / TRACKING / SOCIAL =================
        case 'get_settings':
            $allSettings = get_all_settings();
            echo json_encode([
                'success' => true,
                'settings' => [
                    'google_analytics_id' => $allSettings['google_analytics_id'] ?? '',
                    'facebook_pixel_id' => $allSettings['facebook_pixel_id'] ?? '',
                    'social_facebook' => $allSettings['social_facebook'] ?? '',
                    'social_twitter' => $allSettings['social_twitter'] ?? '',
                    'social_instagram' => $allSettings['social_instagram'] ?? '',
                    'social_youtube' => $allSettings['social_youtube'] ?? '',
                    'social_telegram' => $allSettings['social_telegram'] ?? '',
                    'social_whatsapp' => $allSettings['social_whatsapp'] ?? '',
                    'social_google_news' => $allSettings['social_google_news'] ?? '',
                    'social_telegram_enabled' => $allSettings['social_telegram_enabled'] ?? '1',
                    'social_whatsapp_enabled' => $allSettings['social_whatsapp_enabled'] ?? '1',
                    'social_google_news_enabled' => $allSettings['social_google_news_enabled'] ?? '1',
                    'site_name' => $allSettings['site_name'] ?? '',
                    'site_url' => $allSettings['site_url'] ?? '',
                    'site_title' => $allSettings['site_title'] ?? '',
                    'site_description' => $allSettings['site_description'] ?? '',
                    'site_keywords' => $allSettings['site_keywords'] ?? '',
                    'contact_email' => $allSettings['contact_email'] ?? '',
                    'target' => $allSettings['target'] ?? '',
                    'adsense_code' => $allSettings['adsense_code'] ?? '',
                    'default_seo_image' => $allSettings['default_seo_image'] ?? '',
                    'site_logo' => $allSettings['site_logo'] ?? '',
                    'janabio_api_url' => $allSettings['janabio_api_url'] ?? '',
                    'janabio_api_key' => $allSettings['janabio_api_key'] ?? '',
                    'janabio_api_secret' => $allSettings['janabio_api_secret'] ?? '',
                    'janabio_affiliate_code' => array_key_exists('janabio_affiliate_code', $allSettings) ? $allSettings['janabio_affiliate_code'] : 'JBDFAE3B',
                    'resend_api_key' => $allSettings['resend_api_key'] ?? '',
                    'resend_from_email' => $allSettings['resend_from_email'] ?? '',
                    'resend_from_name' => $allSettings['resend_from_name'] ?? '',
                    'resend_comment_thankyou_enabled' => $allSettings['resend_comment_thankyou_enabled'] ?? '1',
                    'resend_daily_limit' => $allSettings['resend_daily_limit'] ?? '100',
                ]
            ]);
            break;

        case 'save_settings':
            $keys = [
                'google_analytics_id',
                'facebook_pixel_id',
                'social_facebook',
                'social_twitter',
                'social_instagram',
                'social_youtube',
                'social_telegram',
                'social_whatsapp',
                'social_google_news',
                'social_telegram_enabled',
                'social_whatsapp_enabled',
                'social_google_news_enabled',
                'site_name',
                'site_url',
                'site_title',
                'site_description',
                'site_keywords',
                'contact_email',
                'target',
                'adsense_code',
                'default_seo_image',
                'site_logo',
                'janabio_api_url',
                'janabio_api_key',
                'janabio_api_secret',
                'janabio_affiliate_code',
                'resend_api_key',
                'resend_from_email',
                'resend_from_name',
                'resend_comment_thankyou_enabled',
                'resend_daily_limit'
            ];
            foreach ($keys as $k) {
                if (isset($_POST[$k])) {
                    save_setting($k, trim($_POST[$k]));
                }
            }

            // Handle file upload for site logo (supports PNG/JPG/WEBP/GIF/SVG)
            if (isset($_FILES['site_logo_file']) && $_FILES['site_logo_file']['error'] === UPLOAD_ERR_OK) {
                try {
                    $logo_filename = handle_image_upload('site_logo_file', true);
                    if ($logo_filename) {
                        save_setting('site_logo', IMAGE_BASE_URL . $logo_filename);
                    }
                } catch (Exception $ex) {
                    echo json_encode(['success' => false, 'message' => 'خطأ في رفع الشعار: ' . $ex->getMessage()]);
                    exit;
                }
            }

            // Handle file upload for default SEO image
            if (isset($_FILES['default_seo_image_file']) && $_FILES['default_seo_image_file']['error'] === UPLOAD_ERR_OK) {
                try {
                    $seo_filename = handle_image_upload('default_seo_image_file');
                    if ($seo_filename) {
                        save_setting('default_seo_image', IMAGE_BASE_URL . $seo_filename);
                    }
                } catch (Exception $ex) {
                    echo json_encode(['success' => false, 'message' => 'خطأ في رفع صورة المشاركة الافتراضية: ' . $ex->getMessage()]);
                    exit;
                }
            }

            echo json_encode([
                'success' => true,
                'message' => 'تم حفظ الإعدادات بنجاح!',
                'site_logo' => get_setting('site_logo', ''),
                'default_seo_image' => get_setting('default_seo_image', ''),
            ]);
            break;

        // ================= SHORT LINKS CRUD =================
        case 'list_short_links':
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $per_page = max(1, min(50, (int) ($_GET['per_page'] ?? 20)));
            $offset = ($page - 1) * $per_page;

            $total = (int) $pdo->query("SELECT COUNT(*) FROM short_links WHERE deleted_at IS NULL")->fetchColumn();
            $total_pages = max(1, (int) ceil($total / $per_page));

            $stmt = $pdo->prepare("
                    SELECT id, short_code, destination_url, clicks, created_at
                    FROM short_links
                    WHERE deleted_at IS NULL
                    ORDER BY id DESC
                    LIMIT :lim OFFSET :off
                ");
            $stmt->bindValue(':lim', $per_page, PDO::PARAM_INT);
            $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $stmt->execute();

            echo json_encode([
                'success' => true,
                'short_links' => $stmt->fetchAll(),
                'pagination' => [
                    'page' => $page,
                    'per_page' => $per_page,
                    'total' => $total,
                    'total_pages' => $total_pages
                ]
            ]);
            break;
        case 'save_short_link':
            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            $destination_url = trim($_POST['destination_url'] ?? '');
            $short_code = trim($_POST['short_code'] ?? '');

            if (empty($destination_url)) {
                echo json_encode(['success' => false, 'message' => 'الرابط المستهدف حقل إجباري.']);
                exit;
            }

            if (empty($short_code)) {
                // Generate a unique 5-character alphanumeric short code
                $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
                do {
                    $short_code = '';
                    for ($i = 0; $i < 5; $i++) {
                        $short_code .= $chars[rand(0, strlen($chars) - 1)];
                    }

                    // check in news_posts
                    $stmt = $pdo->prepare("SELECT id FROM news_posts WHERE short_code = ? LIMIT 1");
                    $stmt->execute([$short_code]);
                    $existsInPosts = $stmt->fetch();

                    // check in short_links
                    $stmt = $pdo->prepare("SELECT id FROM short_links WHERE short_code = ? AND (? IS NULL OR id != ?) LIMIT 1");
                    $stmt->execute([$short_code, $id, $id]);
                    $existsInShortLinks = $stmt->fetch();
                } while ($existsInPosts || $existsInShortLinks);
            } else {
                // Validate if user-entered code is already taken
                $stmt = $pdo->prepare("SELECT id FROM news_posts WHERE short_code = ? LIMIT 1");
                $stmt->execute([$short_code]);
                $existsInPosts = $stmt->fetch();

                $stmt = $pdo->prepare("SELECT id FROM short_links WHERE short_code = ? AND (? IS NULL OR id != ?) LIMIT 1");
                $stmt->execute([$short_code, $id, $id]);
                $existsInShortLinks = $stmt->fetch();

                if ($existsInPosts || $existsInShortLinks) {
                    echo json_encode(['success' => false, 'message' => 'هذا الكود المختصر مستخدم بالفعل، يرجى اختيار كود آخر.']);
                    exit;
                }
            }

            if ($id) {
                $stmt = $pdo->prepare("UPDATE short_links SET short_code = ?, destination_url = ? WHERE id = ?");
                $stmt->execute([$short_code, $destination_url, $id]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO short_links (short_code, destination_url, clicks) VALUES (?, ?, 0)");
                $stmt->execute([$short_code, $destination_url]);
            }

            echo json_encode(['success' => true, 'message' => 'تم حفظ الرابط المختصر بنجاح.']);
            break;

        case 'delete_short_link':
            $id = (int) ($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE short_links SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
            $stmt->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم نقل الرابط إلى سلة المهملات.']);
            break;

        // ================= SHARE REFERRAL (SI) TRACKING =================
        case 'list_shares':
            try {
                $page = max(1, (int)($_GET['page'] ?? 1));
                $per_page = 30;
                $offset = ($page - 1) * $per_page;

                $stats = [
                    'total_shares' => 0,
                    'total_visits' => 0,
                    'active_sharers' => 0,
                    'top_platform' => '—',
                ];
                $sRow = $pdo->query("
                    SELECT COUNT(*) AS total_shares,
                           COALESCE(SUM(visits), 0) AS total_visits,
                           SUM(CASE WHEN visits > 0 THEN 1 ELSE 0 END) AS active_sharers
                    FROM post_share_links
                ")->fetch();
                if ($sRow) {
                    $stats['total_shares'] = (int)$sRow['total_shares'];
                    $stats['total_visits'] = (int)$sRow['total_visits'];
                    $stats['active_sharers'] = (int)$sRow['active_sharers'];
                }
                $topPlat = $pdo->query("
                    SELECT COALESCE(NULLIF(platform, ''), 'share') AS p, COUNT(*) AS c
                    FROM post_share_links GROUP BY p ORDER BY c DESC LIMIT 1
                ")->fetch();
                if ($topPlat) {
                    $stats['top_platform'] = $topPlat['p'];
                }

                $total = $stats['total_shares'];
                $total_pages = max(1, (int)ceil($total / $per_page));

                $stmt = $pdo->prepare("
                    SELECT s.id, s.post_id, s.short_code, s.si_code, s.platform, s.visits, s.created_at, s.last_visit_at,
                           p.title AS post_title, p.slug AS post_slug
                    FROM post_share_links s
                    LEFT JOIN news_posts p ON p.id = s.post_id OR p.short_code COLLATE utf8mb4_unicode_ci = s.short_code COLLATE utf8mb4_unicode_ci
                    ORDER BY s.visits DESC, s.created_at DESC
                    LIMIT :lim OFFSET :off
                ");
                $stmt->bindValue(':lim', $per_page, PDO::PARAM_INT);
                $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
                $stmt->execute();

                echo json_encode([
                    'success' => true,
                    'stats' => $stats,
                    'shares' => $stmt->fetchAll(),
                    'pagination' => ['page' => $page, 'per_page' => $per_page, 'total' => $total, 'total_pages' => $total_pages],
                ]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => 'خطأ في تحميل بيانات المشاركات: ' . $e->getMessage()]);
            }
            break;
        // ================= COLOR SETTINGS =================
        case 'get_color_settings':
            echo json_encode([
                'success' => true,
                'colors' => ja_get_theme_colors(),
                'defaults' => ja_get_theme_defaults(),
            ]);
            break;

    case 'save_color_settings':
        $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        if (!is_array($input)) { echo json_encode(['success' => false, 'message' => 'بيانات غير صحيحة']); break; }

        $allowed = array_keys(ja_get_theme_defaults());
        $saved = 0;
        $invalid = [];
        foreach ($allowed as $k) {
            if (!isset($input[$k])) continue;
            $val = trim((string)$input[$k]);
            // validate: hex or rgba() or named color
            if (!preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\([^)]{1,60}\)|[a-zA-Z]{2,25})$/', $val)) {
                $invalid[] = $k;
                continue;
            }
            if (ja_save_setting($k, $val)) $saved++;
        }
        echo json_encode([
            'success' => true,
            'message' => 'تم حفظ ' . $saved . ' لون',
            'invalid' => $invalid,
            'colors' => ja_get_theme_colors(),
        ]);
        break;

    case 'reset_color_settings':
        $defaults = ja_get_theme_defaults();
        foreach ($defaults as $k => $v) ja_save_setting($k, $v);
        echo json_encode([
            'success' => true,
            'message' => 'تم استرجاع الألوان الافتراضية',
            'colors' => $defaults,
        ]);
        break;
        // ================= TRASH MANAGEMENT =================

case 'list_trash':
    $type = $_GET['type'] ?? 'all';
    $page = max(1, (int)($_GET['page'] ?? 1));
    $per = 30;
    $offset = ($page - 1) * $per;
    $search = trim($_GET['search'] ?? '');

    $all = [];

    // Posts / Short posts
    if (in_array($type, ['all', 'post', 'short_post'], true)) {
        try {
            $where = ["deleted_at IS NOT NULL"];
            $params = [];
            if ($type === 'post')        $where[] = "(post_type = 'article' OR post_type IS NULL OR post_type = '')";
            if ($type === 'short_post')  $where[] = "post_type = 'post'";
            if ($search) { $where[] = "title LIKE ?"; $params[] = "%$search%"; }
            $w = implode(' AND ', $where);
            $s = $pdo->prepare("SELECT id, title AS name, slug, post_type, created_at, deleted_at FROM news_posts WHERE $w ORDER BY deleted_at DESC LIMIT 500");
            $s->execute($params);
            foreach ($s->fetchAll() as $row) {
                $row['item_type'] = ($row['post_type'] === 'post') ? 'short_post' : 'post';
                $row['type_label'] = ($row['item_type'] === 'post') ? 'مقال' : 'منشور قصير';
                $all[] = $row;
            }
        } catch (Exception $e) {}
    }

    // Comments
    if (in_array($type, ['all', 'comment'], true)) {
        try {
            $where = ["deleted_at IS NOT NULL"];
            $params = [];
            if ($search) { $where[] = "(name LIKE ? OR comment LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
            $w = implode(' AND ', $where);
            $s = $pdo->prepare("SELECT id, CONCAT(name, ' — ', SUBSTRING(comment, 1, 80)) AS name, email, post_id, created_at, deleted_at FROM news_comments WHERE $w ORDER BY deleted_at DESC LIMIT 500");
            $s->execute($params);
            foreach ($s->fetchAll() as $row) {
                $row['item_type'] = 'comment';
                $row['type_label'] = 'تعليق';
                $all[] = $row;
            }
        } catch (Exception $e) {}
    }

    // Short links
    if (in_array($type, ['all', 'short_link'], true)) {
        try {
            $where = ["deleted_at IS NOT NULL"];
            $params = [];
            if ($search) { $where[] = "(short_code LIKE ? OR destination_url LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
            $w = implode(' AND ', $where);
            $s = $pdo->prepare("SELECT id, short_code AS name, destination_url, clicks, created_at, deleted_at FROM short_links WHERE $w ORDER BY deleted_at DESC LIMIT 500");
            $s->execute($params);
            foreach ($s->fetchAll() as $row) {
                $row['item_type'] = 'short_link';
                $row['type_label'] = 'رابط مختصر';
                $all[] = $row;
            }
        } catch (Exception $e) {}
    }

    // Banners
    if (in_array($type, ['all', 'banner'], true)) {
        try {
            $where = ["deleted_at IS NOT NULL"];
            $params = [];
            if ($search) { $where[] = "name LIKE ?"; $params[] = "%$search%"; }
            $w = implode(' AND ', $where);
            $s = $pdo->prepare("SELECT id, name, image, url, created_at, deleted_at FROM 9s_custom_banners WHERE $w ORDER BY deleted_at DESC LIMIT 500");
            $s->execute($params);
            foreach ($s->fetchAll() as $row) {
                $row['item_type'] = 'banner';
                $row['type_label'] = 'بنر';
                $all[] = $row;
            }
        } catch (Exception $e) {}
    }

    // Email Subscribers
    if (in_array($type, ['all', 'subscriber'], true)) {
        try {
            require_once __DIR__ . '/../email-helper.php';
            email_ensure_schema($pdo);
            $where = ["deleted_at IS NOT NULL"];
            $params = [];
            if ($search) { $where[] = "(email LIKE ? OR name LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; }
            $w = implode(' AND ', $where);
            $s = $pdo->prepare("SELECT id, email AS name, name AS sub_name, source, created_at, deleted_at FROM email_subscribers WHERE $w ORDER BY deleted_at DESC LIMIT 500");
            $s->execute($params);
            foreach ($s->fetchAll() as $row) {
                $row['item_type'] = 'subscriber';
                $row['type_label'] = 'مشترك بريد';
                $all[] = $row;
            }
        } catch (Exception $e) {}
    }

    usort($all, fn($a, $b) => strcmp($b['deleted_at'] ?? '', $a['deleted_at'] ?? ''));

    $counts = ['all' => count($all), 'post' => 0, 'short_post' => 0, 'comment' => 0, 'short_link' => 0, 'banner' => 0, 'subscriber' => 0];
    foreach ($all as $i) $counts[$i['item_type']] = ($counts[$i['item_type']] ?? 0) + 1;

    $items = array_slice($all, $offset, $per);

    echo json_encode([
        'success' => true,
        'items' => $items,
        'counts' => $counts,
        'pagination' => ['page' => $page, 'per_page' => $per, 'total' => $counts['all'], 'total_pages' => max(1, (int)ceil($counts['all'] / $per))],
    ]);
    break;

case 'restore_trash':
    $itemType = $_POST['item_type'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $map = ['post' => 'news_posts', 'short_post' => 'news_posts', 'comment' => 'news_comments', 'short_link' => 'short_links', 'banner' => '9s_custom_banners', 'subscriber' => 'email_subscribers'];
    if (!isset($map[$itemType]) || !$id) { echo json_encode(['success' => false, 'message' => 'بيانات غير صحيحة']); break; }
    try {
        $pdo->prepare("UPDATE `{$map[$itemType]}` SET deleted_at = NULL WHERE id = ?")->execute([$id]);
        echo json_encode(['success' => true, 'message' => 'تمت استعادة العنصر']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    break;

case 'delete_forever':
    $itemType = $_POST['item_type'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    $map = ['post' => 'news_posts', 'short_post' => 'news_posts', 'comment' => 'news_comments', 'short_link' => 'short_links', 'banner' => '9s_custom_banners', 'subscriber' => 'email_subscribers'];
    if (!isset($map[$itemType]) || !$id) { echo json_encode(['success' => false, 'message' => 'بيانات غير صحيحة']); break; }
    try {
        // لو كان بنر → حذف الصورة من السيرفر اختياري
        if ($itemType === 'banner') {
            $st = $pdo->prepare("SELECT image FROM 9s_custom_banners WHERE id = ?");
            $st->execute([$id]);
            $img = $st->fetchColumn();
            if ($img && strpos($img, 'http') !== 0) {
                $file = rtrim(UPLOAD_DIR, '/\\') . DIRECTORY_SEPARATOR . basename($img);
                if (is_file($file)) @unlink($file);
            }
        }
        $pdo->prepare("DELETE FROM `{$map[$itemType]}` WHERE id = ? AND deleted_at IS NOT NULL")->execute([$id]);
        echo json_encode(['success' => true, 'message' => 'تم الحذف النهائي']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    break;

case 'empty_trash':
    $deleted = 0;
    foreach (['news_comments', 'short_links', '9s_custom_banners', 'email_subscribers'] as $tbl) {
        try { $deleted += (int)$pdo->exec("DELETE FROM `$tbl` WHERE deleted_at IS NOT NULL"); } catch (Exception $e) {}
    }
    try { $deleted += (int)$pdo->exec("DELETE FROM news_posts WHERE deleted_at IS NOT NULL"); } catch (Exception $e) {}
    echo json_encode(['success' => true, 'message' => "تم تفريغ السلة ($deleted عنصر)"]);
    break;

        // ================= API KEYS & AUDIT LOGS =================
        case 'list_api_keys':
            try {
                $rows = $pdo->query("
                    SELECT id, name, key_prefix, is_active, last_used_at, created_at, revoked_at
                    FROM api_keys
                    ORDER BY id DESC
                ")->fetchAll();
                echo json_encode(['success' => true, 'keys' => $rows]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;

        case 'create_api_key':
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '') {
                echo json_encode(['success' => false, 'message' => 'اسم المفتاح إجباري.']);
                break;
            }
            $rawKey = '9sty_' . bin2hex(random_bytes(20));
            $prefix = substr($rawKey, 0, 14) . '...';
            $hash = hash('sha256', $rawKey);
            $adminId = (int)($_SESSION['admin_user_id'] ?? 1);
            $stmt = $pdo->prepare("
                INSERT INTO api_keys (name, key_prefix, key_hash, is_active, created_by)
                VALUES (?, ?, ?, 1, ?)
            ");
            $stmt->execute([$name, $prefix, $hash, $adminId]);
            echo json_encode([
                'success' => true,
                'message' => 'تم إنشاء مفتاح API بنجاح. انسخه الآن فلن يظهر كاملاً مرة أخرى.',
                'api_key' => $rawKey,
                'id' => (int)$pdo->lastInsertId(),
            ]);
            break;

        case 'revoke_api_key':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'معرف غير صالح.']);
                break;
            }
            $pdo->prepare("UPDATE api_keys SET is_active = 0, revoked_at = NOW() WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم إلغاء تفعيل المفتاح بنجاح.']);
            break;

        case 'list_api_logs':
            try {
                $page = max(1, (int)($_GET['page'] ?? 1));
                $perPage = 25;
                $offset = ($page - 1) * $perPage;
                $where = ['1=1'];
                $params = [];

                $actionFilter = strtoupper(trim((string)($_GET['action_type'] ?? '')));
                if (in_array($actionFilter, ['CREATE', 'READ', 'UPDATE', 'DELETE'], true)) {
                    $where[] = 'action_type = ?';
                    $params[] = $actionFilter;
                }
                $resourceFilter = strtolower(trim((string)($_GET['resource'] ?? '')));
                if ($resourceFilter !== '') {
                    $where[] = 'resource = ?';
                    $params[] = $resourceFilter;
                }
                $search = trim((string)($_GET['search'] ?? ''));
                if ($search !== '') {
                    $where[] = '(endpoint LIKE ? OR api_key_name LIKE ? OR record_id LIKE ? OR ip_address LIKE ?)';
                    $q = "%$search%";
                    array_push($params, $q, $q, $q, $q);
                }

                $wSql = implode(' AND ', $where);
                $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM api_logs WHERE $wSql");
                $cntStmt->execute($params);
                $total = (int)$cntStmt->fetchColumn();

                $stmt = $pdo->prepare("
                    SELECT id, api_key_id, api_key_name, method, endpoint, resource, record_id, action_type, status_code, payload_summary, ip_address, created_at
                    FROM api_logs
                    WHERE $wSql
                    ORDER BY id DESC
                    LIMIT $perPage OFFSET $offset
                ");
                $stmt->execute($params);

                $stats = $pdo->query("
                    SELECT COUNT(*) AS total_calls,
                           SUM(CASE WHEN action_type = 'CREATE' THEN 1 ELSE 0 END) AS creates,
                           SUM(CASE WHEN action_type = 'UPDATE' THEN 1 ELSE 0 END) AS updates,
                           SUM(CASE WHEN action_type = 'DELETE' THEN 1 ELSE 0 END) AS deletes
                    FROM api_logs
                ")->fetch() ?: ['total_calls' => 0, 'creates' => 0, 'updates' => 0, 'deletes' => 0];

                echo json_encode([
                    'success' => true,
                    'logs' => $stmt->fetchAll(),
                    'stats' => $stats,
                    'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => max(1, (int)ceil($total / $perPage))],
                ]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;

        // ================= RESEND EMAIL & SUBSCRIBERS =================
        case 'check_resend_status':
            require_once __DIR__ . '/../email-helper.php';
            $statusRes = resend_check_status($pdo);
            echo json_encode(['success' => true] + $statusRes);
            break;

        case 'test_resend_email':
            require_once __DIR__ . '/../email-helper.php';
            $statusRes = resend_check_status($pdo);
            if (!$statusRes['ok']) {
                echo json_encode(['success' => false, 'message' => $statusRes['message']]);
                break;
            }
            $to = trim((string)($_POST['to'] ?? get_setting('contact_email', '')));
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['success' => false, 'message' => 'يرجى إدخال بريد إلكتروني صحيح للاختبار.']);
                break;
            }
            $siteName = get_setting('site_name', '9sty.com');
            $siteUrl = rtrim(get_setting('site_url', 'https://9sty.com'), '/');
            $html = email_render_branded_layout($pdo, [
                'heading' => 'تم الربط بنجاح!',
                'subheading' => $siteName . ' • اختبار Resend API',
                'body_html' => '<p style="margin:0;">هذه رسالة اختبار تؤكد أن إعدادات <strong>Resend API</strong> تعمل بشكل صحيح وأن القالب متطابق مع هوية الموقع ولوحة التحكم.</p>',
                'cta_text' => 'زيارة الموقع',
                'cta_url' => $siteUrl !== '' ? $siteUrl : 'https://9sty.com',
            ]);
            $res = resend_send_email(
                $pdo,
                $to,
                "رسالة اختبار من {$siteName} (Resend API)",
                $html,
                "تم الربط بنجاح! هذه رسالة اختبار من {$siteName}."
            );
            if ($res['success']) {
                echo json_encode(['success' => true, 'message' => 'تم إرسال رسالة الاختبار بنجاح إلى ' . $to . ' (ID: ' . $res['id'] . ')']);
            } else {
                echo json_encode(['success' => false, 'message' => 'فشل الإرسال: ' . ($res['error'] ?? 'خطأ غير معروف')]);
            }
            break;

        case 'get_email_subscribers':
            require_once __DIR__ . '/../email-helper.php';
            email_ensure_schema($pdo);
            if ((int)($_GET['sync'] ?? 1) === 1) {
                email_sync_from_comments($pdo);
            }
            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = max(1, min(100, (int)($_GET['per_page'] ?? 25)));
            $offset = ($page - 1) * $perPage;
            $search = trim((string)($_GET['search'] ?? ''));
            $source = trim((string)($_GET['source'] ?? ''));
            $status = trim((string)($_GET['status'] ?? ''));
            $delivery = trim((string)($_GET['delivery'] ?? ''));

            $where = ['s.deleted_at IS NULL'];
            $params = [];
            if ($search !== '') {
                $where[] = '(s.email LIKE ? OR s.name LIKE ?)';
                $like = '%' . $search . '%';
                array_push($params, $like, $like);
            }
            if (in_array($source, ['subscribe', 'comment', 'both'], true)) {
                $where[] = 's.source = ?';
                $params[] = $source;
            }
            if (in_array($status, ['active', 'unsubscribed'], true)) {
                $where[] = 's.status = ?';
                $params[] = $status;
            }
            if ($delivery === 'none') {
                $where[] = '(s.last_email_status IS NULL OR s.last_email_status = "")';
            } elseif ($delivery === 'failed') {
                $where[] = "s.last_email_status IN ('failed', 'bounced', 'complained', 'canceled')";
            } elseif (in_array($delivery, ['delivered', 'sent', 'delivery_delayed'], true)) {
                $where[] = 's.last_email_status = ?';
                $params[] = $delivery;
            }

            $wSql = implode(' AND ', $where);
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM email_subscribers s WHERE $wSql");
            $cntStmt->execute($params);
            $total = (int)$cntStmt->fetchColumn();

            $stmt = $pdo->prepare("
                SELECT s.id, s.email, s.name, s.source, s.post_id, s.status,
                       s.last_email_status, s.last_email_id, s.last_email_error, s.last_email_at,
                       s.created_at, p.title AS post_title
                FROM email_subscribers s
                LEFT JOIN news_posts p ON p.id = s.post_id
                WHERE $wSql
                ORDER BY s.id DESC
                LIMIT $perPage OFFSET $offset
            ");
            $stmt->execute($params);

            $stats = $pdo->query("
                SELECT COUNT(*) AS total,
                       SUM(CASE WHEN source = 'subscribe' THEN 1 ELSE 0 END) AS from_subscribe,
                       SUM(CASE WHEN source = 'comment' THEN 1 ELSE 0 END) AS from_comment,
                       SUM(CASE WHEN source = 'both' THEN 1 ELSE 0 END) AS from_both,
                       SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS active_count,
                       SUM(CASE WHEN last_email_status = 'delivered' THEN 1 ELSE 0 END) AS delivered_count,
                       SUM(CASE WHEN last_email_status = 'sent' THEN 1 ELSE 0 END) AS sent_count,
                       SUM(CASE WHEN last_email_status IN ('failed','bounced','complained','canceled') THEN 1 ELSE 0 END) AS failed_count
                FROM email_subscribers
                WHERE deleted_at IS NULL
            ")->fetch() ?: ['total' => 0, 'from_subscribe' => 0, 'from_comment' => 0, 'from_both' => 0, 'active_count' => 0, 'delivered_count' => 0, 'sent_count' => 0, 'failed_count' => 0];

            $quota = email_get_daily_quota($pdo);
            $queuePending = (int)$pdo->query("SELECT COUNT(*) FROM email_queue WHERE status = 'pending'")->fetchColumn();

            echo json_encode([
                'success' => true,
                'subscribers' => $stmt->fetchAll(),
                'stats' => $stats,
                'queue' => [
                    'pending' => $queuePending,
                    'limit' => $quota['limit'],
                    'sent_today' => $quota['sent_today'],
                    'remaining' => $quota['remaining'],
                ],
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => max(1, (int)ceil($total / $perPage))
                ]
            ]);
            break;

        case 'process_email_queue':
            require_once __DIR__ . '/../email-helper.php';
            echo json_encode(email_process_queue($pdo));
            break;

        case 'clear_email_queue':
            require_once __DIR__ . '/../email-helper.php';
            email_ensure_schema($pdo);
            $pdo->exec("DELETE FROM email_queue WHERE status = 'pending'");
            echo json_encode(['success' => true, 'message' => 'تم إفراغ قائمة الانتظار بنجاح.']);
            break;

        case 'toggle_email_subscriber_status':
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'معرف غير صالح.']);
                break;
            }
            $pdo->prepare("UPDATE email_subscribers SET status = IF(status = 'active', 'unsubscribed', 'active') WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم تحديث حالة المشترك.']);
            break;

        case 'delete_email_subscriber':
            require_once __DIR__ . '/../email-helper.php';
            email_ensure_schema($pdo);
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'معرف غير صالح.']);
                break;
            }
            $emStmt = $pdo->prepare("SELECT email FROM email_subscribers WHERE id = ? LIMIT 1");
            $emStmt->execute([$id]);
            $subEmail = (string)($emStmt->fetchColumn() ?: '');
            $pdo->prepare("UPDATE email_subscribers SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL")->execute([$id]);
            if ($subEmail !== '') {
                $pdo->prepare("DELETE FROM email_queue WHERE to_email = ? AND status = 'pending'")->execute([strtolower(trim($subEmail))]);
            }
            echo json_encode(['success' => true, 'message' => 'تم نقل البريد الإلكتروني إلى سلة المهملات.']);
            break;

        case 'refresh_subscriber_email_status':
            require_once __DIR__ . '/../email-helper.php';
            email_ensure_schema($pdo);
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                echo json_encode(resend_refresh_email_status($pdo, $id));
            } else {
                echo json_encode(resend_refresh_recent_statuses($pdo, 15));
            }
            break;

        case 'export_email_subscribers':
            require_once __DIR__ . '/../email-helper.php';
            email_ensure_schema($pdo);
            email_sync_from_comments($pdo);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="9sty-email-subscribers-' . date('Y-m-d') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Email', 'Name', 'Source', 'Status', 'Last Email Status', 'Last Email At', 'Last Email Error', 'Created At']);
            $rows = $pdo->query("SELECT id, email, name, source, status, last_email_status, last_email_at, last_email_error, created_at FROM email_subscribers WHERE deleted_at IS NULL ORDER BY id DESC");
            while ($r = $rows->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($out, [$r['id'], $r['email'], $r['name'], $r['source'], $r['status'], $r['last_email_status'], $r['last_email_at'], $r['last_email_error'], $r['created_at']]);
            }
            fclose($out);
            exit;

        case 'list_mcp_connections':
            require_once __DIR__ . '/../mcp-server/common.php';
            mcp_ensure_schema($pdo);
            $stmt = $pdo->query("
                SELECT t.id, t.client_id, t.scopes, t.expires_at, t.last_used_at, t.revoked_at, t.created_at,
                       c.client_name
                FROM mcp_oauth_tokens t
                LEFT JOIN mcp_oauth_clients c ON c.client_id = t.client_id
                ORDER BY t.id DESC
                LIMIT 50
            ");
            $connections = $stmt->fetchAll();
            $catalog = mcp_scopes_catalog();
            $baseUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');
            echo json_encode([
                'success' => true,
                'mcp_url' => $baseUrl . '/mcp',
                'authorize_url' => $baseUrl . '/mcp/authorize',
                'scopes_catalog' => $catalog,
                'connections' => $connections,
            ]);
            break;

        case 'revoke_mcp_token':
            require_once __DIR__ . '/../mcp-server/common.php';
            mcp_ensure_schema($pdo);
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'معرف غير صالح.']);
                break;
            }
            $pdo->prepare("UPDATE mcp_oauth_tokens SET revoked_at = NOW() WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم إلغاء صلاحية اتصال الذكاء الاصطناعي بنجاح.']);
            break;

        // ================= META ACCOUNTS (PHASE 1) =================
        case 'meta_get_config':
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/Crypto.php';
            meta_social_ensure_tables($pdo);

            $appId = trim((string) get_setting('meta_app_id', ''));
            $appSecretDec = MetaSocialCrypto::decrypt((string) get_setting('meta_app_secret_enc', ''));
            $userTokenDec = MetaSocialCrypto::decrypt((string) get_setting('meta_user_token_enc', ''));
            $userTokenExpires = trim((string) get_setting('meta_user_token_expires_at', ''));
            $graphVer = trim((string) get_setting('meta_graph_version', 'v27.0')) ?: 'v27.0';

            $rows = $pdo->query("
                SELECT id, page_id, page_name, page_picture, ig_user_id, ig_username, ig_picture,
                       token_expires_at, token_status, token_error, is_enabled, disconnected_at, last_tested_at, created_at
                FROM social_accounts
                WHERE disconnected_at IS NULL
                ORDER BY id DESC
            ")->fetchAll();

            $nowTs = time();
            foreach ($rows as &$acc) {
                $status = (string) ($acc['token_status'] ?? 'valid');
                $expStr = $acc['token_expires_at'] ?? null;
                $daysLeft = null;
                if ($expStr) {
                    $expTs = strtotime((string) $expStr);
                    if ($expTs !== false) {
                        $daysLeft = (int) floor(($expTs - $nowTs) / 86400);
                        if ($expTs <= $nowTs) {
                            $status = 'expired';
                        } elseif ($daysLeft <= 7 && $status === 'valid') {
                            $status = 'expiring';
                        }
                    }
                }
                $acc['computed_health'] = $status;
                $acc['days_until_expiry'] = $daysLeft;
            }
            unset($acc);

            echo json_encode([
                'success' => true,
                'config' => [
                    'app_id' => $appId,
                    'has_app_secret' => $appSecretDec !== '',
                    'app_secret_masked' => MetaSocialCrypto::mask($appSecretDec),
                    'has_user_token' => $userTokenDec !== '',
                    'user_token_masked' => MetaSocialCrypto::mask($userTokenDec),
                    'user_token_expires_at' => $userTokenExpires,
                    'graph_version' => $graphVer,
                ],
                'accounts' => $rows,
            ]);
            break;

        case 'meta_save_credentials':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/Crypto.php';
            meta_social_ensure_tables($pdo);

            $appId = trim((string) ($_POST['meta_app_id'] ?? ''));
            $appSecret = trim((string) ($_POST['meta_app_secret'] ?? ''));
            $userToken = trim((string) ($_POST['meta_user_token'] ?? ''));
            $graphVer = trim((string) ($_POST['meta_graph_version'] ?? 'v27.0'));
            if (!preg_match('/^v\d+\.\d+$/', $graphVer)) {
                $graphVer = 'v27.0';
            }

            if ($appId !== '') {
                save_setting('meta_app_id', $appId);
            }
            if ($appSecret !== '') {
                save_setting('meta_app_secret_enc', MetaSocialCrypto::encrypt($appSecret));
            }
            if ($userToken !== '') {
                save_setting('meta_user_token_enc', MetaSocialCrypto::encrypt($userToken));
            }
            save_setting('meta_graph_version', $graphVer);

            echo json_encode(['success' => true, 'message' => 'تم حفظ بيانات تطبيق Meta مشفّرة بنجاح.']);
            break;

        case 'meta_discover_accounts':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/Crypto.php';
            require_once __DIR__ . '/../meta-social/MetaGraphClient.php';
            meta_social_ensure_tables($pdo);

            $appId = trim((string) ($_POST['meta_app_id'] ?? ''));
            if ($appId === '') {
                $appId = trim((string) get_setting('meta_app_id', ''));
            } else {
                save_setting('meta_app_id', $appId);
            }

            $appSecret = trim((string) ($_POST['meta_app_secret'] ?? ''));
            if ($appSecret === '') {
                $appSecret = MetaSocialCrypto::decrypt((string) get_setting('meta_app_secret_enc', ''));
            } else {
                save_setting('meta_app_secret_enc', MetaSocialCrypto::encrypt($appSecret));
            }

            $userToken = trim((string) ($_POST['meta_user_token'] ?? ''));
            if ($userToken === '') {
                $userToken = MetaSocialCrypto::decrypt((string) get_setting('meta_user_token_enc', ''));
            }

            if ($appId === '' || $appSecret === '' || $userToken === '') {
                echo json_encode(['success' => false, 'message' => 'يرجى إدخال App ID وApp Secret وUser Access Token قبل اكتشاف الحسابات.']);
                break;
            }

            $client = new MetaGraphClient($pdo);

            // 1) Exchange for long-lived user token (~60 days)
            $ex = $client->exchangeLongLivedUserToken($appId, $appSecret, $userToken);
            $effectiveToken = $userToken;
            $userExpiresAt = null;
            if ($ex['ok'] && !empty($ex['data']['access_token'])) {
                $effectiveToken = (string) $ex['data']['access_token'];
                if (!empty($ex['data']['expires_in'])) {
                    $userExpiresAt = gmdate('Y-m-d H:i:s', time() + (int) $ex['data']['expires_in']);
                }
            } elseif (!$ex['ok'] && ($ex['error_code'] ?? 0) === 190) {
                echo json_encode(['success' => false, 'message' => $ex['friendly_error']]);
                break;
            }

            // Save encrypted long-lived user token
            save_setting('meta_user_token_enc', MetaSocialCrypto::encrypt($effectiveToken));

            // 2) Inspect token permissions & expiry via /debug_token
            $missingPerms = [];
            $dbg = $client->debugToken($appId, $appSecret, $effectiveToken);
            if ($dbg['ok'] && !empty($dbg['data']['data'])) {
                $dData = $dbg['data']['data'];
                if (empty($dData['is_valid'])) {
                    echo json_encode(['success' => false, 'message' => 'رمز الوصول (Access Token) غير صالح أو منتهي الصلاحية.']);
                    break;
                }
                if (!empty($dData['expires_at']) && (int) $dData['expires_at'] > 0) {
                    $userExpiresAt = gmdate('Y-m-d H:i:s', (int) $dData['expires_at']);
                }
                $grantedScopes = is_array($dData['scopes'] ?? null) ? $dData['scopes'] : [];
                $recommended = ['pages_show_list', 'pages_manage_posts', 'pages_read_engagement', 'instagram_basic', 'instagram_content_publish', 'instagram_manage_comments'];
                foreach ($recommended as $reqScope) {
                    if (!in_array($reqScope, $grantedScopes, true)) {
                        $missingPerms[] = $reqScope;
                    }
                }
            }
            if ($userExpiresAt !== null) {
                save_setting('meta_user_token_expires_at', $userExpiresAt);
            }

            // 3) Discover Pages + linked Instagram Business profiles (paginated)
            $disc = $client->discoverManagedPages($effectiveToken);
            if (!$disc['ok']) {
                echo json_encode(['success' => false, 'message' => $disc['error'] ?: 'فشل اكتشاف صفحات Meta.']);
                break;
            }

            $existingIds = $pdo->query("SELECT page_id FROM social_accounts WHERE disconnected_at IS NULL")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $sessionCache = [];
            $uiPages = [];

            foreach ($disc['pages'] as $pg) {
                $pid = (string) $pg['page_id'];
                $sessionCache[$pid] = $pg; // Kept server-side in session only; never send raw page tokens to JS
                $uiPages[] = [
                    'page_id'           => $pid,
                    'page_name'         => $pg['page_name'],
                    'page_picture'      => $pg['page_picture'],
                    'ig_user_id'        => $pg['ig_user_id'],
                    'ig_username'       => $pg['ig_username'],
                    'ig_picture'        => $pg['ig_picture'],
                    'already_connected' => in_array($pid, $existingIds, true),
                ];
            }
            $_SESSION['meta_discovered_pages'] = $sessionCache;

            echo json_encode([
                'success'             => true,
                'pages'               => $uiPages,
                'user_token_expires'  => $userExpiresAt,
                'missing_permissions' => $missingPerms,
                'message'             => count($uiPages) > 0
                    ? ('تم اكتشاف ' . count($uiPages) . ' صفحة بنجاح. اختر الصفحات التي تريد ربطها.')
                    : 'لم يتم العثور على أي صفحات فيسبوك مرتبطة بهذا التوكن (تحقق من صلاحية pages_show_list).',
            ]);
            break;

        case 'meta_connect_accounts':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/Crypto.php';
            require_once __DIR__ . '/../meta-social/MetaGraphClient.php';
            meta_social_ensure_tables($pdo);

            $rawIds = $_POST['page_ids'] ?? '';
            $selectedIds = is_array($rawIds) ? $rawIds : (json_decode((string) $rawIds, true) ?: explode(',', (string) $rawIds));
            $selectedIds = array_values(array_unique(array_filter(array_map('trim', (array) $selectedIds))));
            if (empty($selectedIds)) {
                echo json_encode(['success' => false, 'message' => 'يرجى تحديد صفحة واحدة على الأقل للربط.']);
                break;
            }

            $discovered = $_SESSION['meta_discovered_pages'] ?? [];
            if (!is_array($discovered) || empty($discovered)) {
                echo json_encode(['success' => false, 'message' => 'انتهت جلسة الاكتشاف. اضغط «اكتشاف الحسابات» مرة أخرى.']);
                break;
            }

            $appId = trim((string) get_setting('meta_app_id', ''));
            $appSecret = MetaSocialCrypto::decrypt((string) get_setting('meta_app_secret_enc', ''));
            $client = new MetaGraphClient($pdo);

            $upsert = $pdo->prepare("
                INSERT INTO social_accounts
                    (page_id, page_name, page_picture, ig_user_id, ig_username, ig_picture, access_token_enc, token_expires_at, token_status, token_error, is_enabled, disconnected_at, last_tested_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'valid', NULL, 1, NULL, NOW())
                ON DUPLICATE KEY UPDATE
                    page_name = VALUES(page_name),
                    page_picture = VALUES(page_picture),
                    ig_user_id = VALUES(ig_user_id),
                    ig_username = VALUES(ig_username),
                    ig_picture = VALUES(ig_picture),
                    access_token_enc = VALUES(access_token_enc),
                    token_expires_at = VALUES(token_expires_at),
                    token_status = 'valid',
                    token_error = NULL,
                    is_enabled = 1,
                    disconnected_at = NULL,
                    last_tested_at = NOW()
            ");

            $connectedCount = 0;
            foreach ($selectedIds as $pid) {
                if (empty($discovered[$pid])) {
                    continue;
                }
                $pg = $discovered[$pid];
                $pageToken = (string) $pg['access_token'];
                $expAt = null;
                if ($appId !== '' && $appSecret !== '') {
                    $dbg = $client->debugToken($appId, $appSecret, $pageToken);
                    if ($dbg['ok'] && !empty($dbg['data']['data']['expires_at']) && (int) $dbg['data']['data']['expires_at'] > 0) {
                        $expAt = gmdate('Y-m-d H:i:s', (int) $dbg['data']['data']['expires_at']);
                    }
                }
                $upsert->execute([
                    $pid,
                    $pg['page_name'],
                    $pg['page_picture'] ?: null,
                    $pg['ig_user_id'] ?: null,
                    $pg['ig_username'] ?: null,
                    $pg['ig_picture'] ?: null,
                    MetaSocialCrypto::encrypt($pageToken),
                    $expAt,
                ]);
                $connectedCount++;
            }

            echo json_encode([
                'success' => $connectedCount > 0,
                'message' => $connectedCount > 0 ? ('تم ربط ' . $connectedCount . ' حساب(ات) بنجاح.') : 'لم يتم ربط أي حساب.',
            ]);
            break;

        case 'meta_toggle_account':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $id = (int) ($_POST['id'] ?? 0);
            $enabled = !empty($_POST['is_enabled']) ? 1 : 0;
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'معرف غير صالح.']);
                break;
            }
            $pdo->prepare("UPDATE social_accounts SET is_enabled = ? WHERE id = ? AND disconnected_at IS NULL")->execute([$enabled, $id]);
            echo json_encode(['success' => true, 'message' => $enabled ? 'تم تفعيل الحساب.' : 'تم تعطيل الحساب مؤقتاً.']);
            break;

        case 'meta_test_account':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/Crypto.php';
            require_once __DIR__ . '/../meta-social/MetaGraphClient.php';
            meta_social_ensure_tables($pdo);

            $id = (int) ($_POST['id'] ?? 0);
            $st = $pdo->prepare("SELECT * FROM social_accounts WHERE id = ? AND disconnected_at IS NULL LIMIT 1");
            $st->execute([$id]);
            $acc = $st->fetch();
            if (!$acc) {
                echo json_encode(['success' => false, 'message' => 'الحساب غير موجود.']);
                break;
            }

            $token = MetaSocialCrypto::decrypt((string) $acc['access_token_enc']);
            if ($token === '') {
                $pdo->prepare("UPDATE social_accounts SET token_status = 'expired', token_error = 'التوكن مفقود أو تالف', last_tested_at = NOW() WHERE id = ?")->execute([$id]);
                echo json_encode(['success' => false, 'message' => 'تعذر فك تشفير توكن الصفحة. أعد اكتشاف وربط الصفحة.']);
                break;
            }

            $client = new MetaGraphClient($pdo);
            $res = $client->testPageConnection((string) $acc['page_id'], $token, $acc['ig_user_id'] ?: null, $id);

            $expAt = $acc['token_expires_at'];
            $appId = trim((string) get_setting('meta_app_id', ''));
            $appSecret = MetaSocialCrypto::decrypt((string) get_setting('meta_app_secret_enc', ''));
            if ($appId !== '' && $appSecret !== '') {
                $dbg = $client->debugToken($appId, $appSecret, $token);
                if ($dbg['ok'] && isset($dbg['data']['data']['expires_at'])) {
                    $expTs = (int) $dbg['data']['data']['expires_at'];
                    $expAt = $expTs > 0 ? gmdate('Y-m-d H:i:s', $expTs) : null;
                }
            }

            if ($res['ok']) {
                $pdo->prepare("
                    UPDATE social_accounts
                    SET page_name = COALESCE(NULLIF(?, ''), page_name),
                        page_picture = COALESCE(NULLIF(?, ''), page_picture),
                        ig_user_id = ?,
                        ig_username = ?,
                        ig_picture = ?,
                        token_expires_at = ?,
                        token_status = 'valid',
                        token_error = NULL,
                        last_tested_at = NOW()
                    WHERE id = ?
                ")->execute([
                    $res['page_name'],
                    $res['page_picture'],
                    $res['ig_user_id'],
                    $res['ig_username'],
                    $res['ig_picture'],
                    $expAt,
                    $id,
                ]);
                echo json_encode(['success' => true, 'message' => 'الاتصال يعمل بنجاح! تم التحقق من صلاحية التوكن والحساب.']);
            } else {
                $pdo->prepare("UPDATE social_accounts SET token_status = ?, token_error = ?, last_tested_at = NOW() WHERE id = ?")
                    ->execute([$res['token_status'], substr((string) $res['error'], 0, 250), $id]);
                echo json_encode(['success' => false, 'message' => $res['error'] ?: 'فشل اختبار الاتصال.']);
            }
            break;

        case 'meta_refresh_account':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/Crypto.php';
            require_once __DIR__ . '/../meta-social/MetaGraphClient.php';
            meta_social_ensure_tables($pdo);

            $id = (int) ($_POST['id'] ?? 0);
            $st = $pdo->prepare("SELECT * FROM social_accounts WHERE id = ? AND disconnected_at IS NULL LIMIT 1");
            $st->execute([$id]);
            $acc = $st->fetch();
            if (!$acc) {
                echo json_encode(['success' => false, 'message' => 'الحساب غير موجود.']);
                break;
            }
            $userToken = MetaSocialCrypto::decrypt((string) get_setting('meta_user_token_enc', ''));
            if ($userToken === '') {
                echo json_encode(['success' => false, 'message' => 'لا يوجد User Access Token محفوظ. أعد إدخاله واكتشاف الحسابات.']);
                break;
            }
            $client = new MetaGraphClient($pdo);
            $disc = $client->discoverManagedPages($userToken);
            if (!$disc['ok']) {
                echo json_encode(['success' => false, 'message' => $disc['error'] ?: 'تعذر تحديث التوكن من Meta.']);
                break;
            }
            $found = null;
            foreach ($disc['pages'] as $pg) {
                if ((string) $pg['page_id'] === (string) $acc['page_id']) {
                    $found = $pg;
                    break;
                }
            }
            if (!$found) {
                echo json_encode(['success' => false, 'message' => 'لم تعد هذه الصفحة متاحة ضمن التوكن الحالي.']);
                break;
            }
            $pdo->prepare("
                UPDATE social_accounts
                SET page_name = ?, page_picture = ?, ig_user_id = ?, ig_username = ?, ig_picture = ?,
                    access_token_enc = ?, token_status = 'valid', token_error = NULL, last_tested_at = NOW()
                WHERE id = ?
            ")->execute([
                $found['page_name'],
                $found['page_picture'] ?: null,
                $found['ig_user_id'] ?: null,
                $found['ig_username'] ?: null,
                $found['ig_picture'] ?: null,
                MetaSocialCrypto::encrypt((string) $found['access_token']),
                $id,
            ]);
            echo json_encode(['success' => true, 'message' => 'تم تحديث بيانات وتوكن الصفحة بنجاح.']);
            break;

        case 'meta_disconnect_account':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'معرف غير صالح.']);
                break;
            }
            // Keep row and post history intact; clear encrypted token & mark disconnected
            $pdo->prepare("UPDATE social_accounts SET disconnected_at = NOW(), is_enabled = 0, access_token_enc = '' WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم فصل الحساب بنجاح مع الاحتفاظ بسجل المنشورات السابقة.']);
            break;

        // ================= SOCIAL POSTS CRUD & MEDIA (PHASE 2) =================
        case 'social_list_posts':
            require_once __DIR__ . '/../migrations/migrate.php';
            meta_social_ensure_tables($pdo);

            $page = max(1, (int) ($_GET['page'] ?? 1));
            $perPage = max(1, min(50, (int) ($_GET['per_page'] ?? 20)));
            $offset = ($page - 1) * $perPage;
            $status = trim((string) ($_GET['status'] ?? ''));
            $accountId = (int) ($_GET['account_id'] ?? 0);
            $search = trim((string) ($_GET['search'] ?? ''));

            $where = ['p.deleted_at IS NULL'];
            $params = [];
            if ($status !== '' && in_array($status, ['draft', 'pending', 'scheduled', 'publishing', 'published', 'partial', 'failed'], true)) {
                $where[] = 'p.status = ?';
                $params[] = $status;
            }
            if ($accountId > 0) {
                $where[] = 'EXISTS (SELECT 1 FROM social_post_targets t WHERE t.post_id = p.id AND t.account_id = ?)';
                $params[] = $accountId;
            }
            if ($search !== '') {
                $where[] = '(p.caption LIKE ? OR p.first_comment LIKE ?)';
                $like = '%' . $search . '%';
                $params[] = $like;
                $params[] = $like;
            }
            $wSql = implode(' AND ', $where);

            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM social_posts p WHERE $wSql");
            $cntStmt->execute($params);
            $total = (int) $cntStmt->fetchColumn();

            $stmt = $pdo->prepare("
                SELECT p.id, p.caption, p.first_comment, p.status, p.scheduled_at, p.published_at,
                       p.source, p.created_at,
                       (SELECT m.public_url FROM social_post_media m WHERE m.post_id = p.id ORDER BY m.sort_order ASC, m.id ASC LIMIT 1) AS thumb_url,
                       (SELECT m.media_type FROM social_post_media m WHERE m.post_id = p.id ORDER BY m.sort_order ASC, m.id ASC LIMIT 1) AS thumb_type,
                       (SELECT COUNT(*) FROM social_post_media m WHERE m.post_id = p.id) AS media_count
                FROM social_posts p
                WHERE $wSql
                ORDER BY p.id DESC
                LIMIT $perPage OFFSET $offset
            ");
            $stmt->execute($params);
            $posts = $stmt->fetchAll();

            $postIds = array_map(static fn($r) => (int) $r['id'], $posts);
            $targetsByPost = [];
            if (!empty($postIds)) {
                $ph = implode(',', array_fill(0, count($postIds), '?'));
                $tStmt = $pdo->prepare("
                    SELECT t.id, t.post_id, t.account_id, t.platform, t.status, t.remote_post_id, t.permalink,
                           t.views_count, t.views_updated_at,
                           t.comment_status, t.comment_error, t.last_error, t.published_at,
                           a.page_name, a.ig_username
                    FROM social_post_targets t
                    LEFT JOIN social_accounts a ON a.id = t.account_id
                    WHERE t.post_id IN ($ph)
                    ORDER BY t.id ASC
                ");
                $tStmt->execute($postIds);
                foreach ($tStmt->fetchAll() as $tr) {
                    $targetsByPost[(int) $tr['post_id']][] = $tr;
                }
            }

            $tzCasa = new DateTimeZone('Africa/Casablanca');
            $tzUtc = new DateTimeZone('UTC');
            foreach ($posts as &$p) {
                $p['targets'] = $targetsByPost[(int) $p['id']] ?? [];
                $p['scheduled_casa'] = null;
                if (!empty($p['scheduled_at'])) {
                    try {
                        $dt = new DateTimeImmutable((string) $p['scheduled_at'], $tzUtc);
                        $p['scheduled_casa'] = $dt->setTimezone($tzCasa)->format('Y-m-d H:i');
                    } catch (Throwable $e) {
                        $p['scheduled_casa'] = (string) $p['scheduled_at'];
                    }
                }
            }
            unset($p);

            $accounts = $pdo->query("
                SELECT id, page_id, page_name, page_picture, ig_user_id, ig_username, is_enabled
                FROM social_accounts
                WHERE disconnected_at IS NULL
                ORDER BY id DESC
            ")->fetchAll();

            echo json_encode([
                'success' => true,
                'posts' => $posts,
                'accounts' => $accounts,
                'pagination' => [
                    'page' => $page,
                    'per_page' => $perPage,
                    'total' => $total,
                    'total_pages' => max(1, (int) ceil($total / $perPage)),
                ],
            ]);
            break;

        case 'social_get_post':
            require_once __DIR__ . '/../migrations/migrate.php';
            meta_social_ensure_tables($pdo);

            $id = (int) ($_GET['id'] ?? 0);
            $st = $pdo->prepare("SELECT * FROM social_posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$id]);
            $post = $st->fetch();
            if (!$post) {
                echo json_encode(['success' => false, 'message' => 'المنشور غير موجود.']);
                break;
            }
            $mStmt = $pdo->prepare("
                SELECT id, file_path, public_url, jpeg_public_url, media_type, mime_type, width, height, file_size, sort_order
                FROM social_post_media
                WHERE post_id = ?
                ORDER BY sort_order ASC, id ASC
            ");
            $mStmt->execute([$id]);
            $post['media'] = $mStmt->fetchAll();

            $tStmt = $pdo->prepare("
                SELECT id, account_id, platform, status, remote_post_id, permalink, comment_status, comment_error, last_error
                FROM social_post_targets
                WHERE post_id = ?
                ORDER BY id ASC
            ");
            $tStmt->execute([$id]);
            $post['targets'] = $tStmt->fetchAll();

            $post['scheduled_local'] = '';
            if (!empty($post['scheduled_at'])) {
                try {
                    $dt = new DateTimeImmutable((string) $post['scheduled_at'], new DateTimeZone('UTC'));
                    $post['scheduled_local'] = $dt->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('Y-m-d\TH:i');
                } catch (Throwable $e) {
                }
            }

            echo json_encode(['success' => true, 'post' => $post]);
            break;

        case 'social_upload_media':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/MediaManager.php';
            meta_social_ensure_tables($pdo);

            $mgr = new MetaSocialMediaManager($pdo);
            $uploaded = [];
            $errors = [];

            if (!empty($_FILES['files'])) {
                $f = $_FILES['files'];
                $count = is_array($f['name']) ? count($f['name']) : 1;
                for ($i = 0; $i < min(10, $count); $i++) {
                    $single = is_array($f['name']) ? [
                        'name' => $f['name'][$i],
                        'type' => $f['type'][$i],
                        'tmp_name' => $f['tmp_name'][$i],
                        'error' => $f['error'][$i],
                        'size' => $f['size'][$i],
                    ] : $f;
                    try {
                        $uploaded[] = $mgr->uploadFromFile($single);
                    } catch (Throwable $ex) {
                        $errors[] = ($single['name'] ?? 'file') . ': ' . $ex->getMessage();
                    }
                }
            } elseif (!empty($_FILES['file'])) {
                try {
                    $uploaded[] = $mgr->uploadFromFile($_FILES['file']);
                } catch (Throwable $ex) {
                    $errors[] = $ex->getMessage();
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'لم يتم إرسال أي ملف.']);
                break;
            }

            echo json_encode([
                'success' => count($uploaded) > 0,
                'media' => $uploaded,
                'errors' => $errors,
                'message' => count($uploaded) > 0 ? 'تم رفع الوسائط بنجاح.' : implode(' | ', $errors),
            ]);
            break;

        case 'social_media_library':
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/MediaManager.php';
            meta_social_ensure_tables($pdo);
            $mgr = new MetaSocialMediaManager($pdo);
            echo json_encode(['success' => true, 'items' => $mgr->listCmsLibrary(60)]);
            break;

        case 'social_pick_library_media':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/MediaManager.php';
            meta_social_ensure_tables($pdo);
            $name = trim((string) ($_POST['name'] ?? ''));
            try {
                $mgr = new MetaSocialMediaManager($pdo);
                $media = $mgr->importExistingCmsFile($name);
                echo json_encode(['success' => true, 'media' => $media]);
            } catch (Throwable $ex) {
                echo json_encode(['success' => false, 'message' => $ex->getMessage()]);
            }
            break;

        case 'social_save_post':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            meta_social_ensure_tables($pdo);

            $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
            $caption = trim((string) ($_POST['caption'] ?? ''));
            $firstComment = trim((string) ($_POST['first_comment'] ?? ''));
            $requestedStatus = trim((string) ($_POST['status'] ?? 'draft'));
            $scheduledLocal = trim((string) ($_POST['scheduled_at'] ?? ''));

            $mediaIdsRaw = $_POST['media_ids'] ?? '[]';
            $mediaIds = is_array($mediaIdsRaw) ? $mediaIdsRaw : (json_decode((string) $mediaIdsRaw, true) ?: []);
            $mediaIds = array_values(array_unique(array_filter(array_map('intval', (array) $mediaIds), static fn($v) => $v > 0)));

            $targetsRaw = $_POST['targets'] ?? '[]';
            $targets = is_array($targetsRaw) ? $targetsRaw : (json_decode((string) $targetsRaw, true) ?: []);

            if (count($mediaIds) > 10) {
                echo json_encode(['success' => false, 'message' => 'الحد الأقصى للكاروسيل هو 10 وسائط.']);
                break;
            }

            // Validate media mix: either 1 video OR 1..10 images (or 0 media for FB text-only if no IG target)
            $mediaTypes = [];
            if (!empty($mediaIds)) {
                $ph = implode(',', array_fill(0, count($mediaIds), '?'));
                $mChk = $pdo->prepare("SELECT id, media_type FROM social_post_media WHERE id IN ($ph)");
                $mChk->execute($mediaIds);
                foreach ($mChk->fetchAll() as $mr) {
                    $mediaTypes[(int) $mr['id']] = (string) $mr['media_type'];
                }
                $videoCount = count(array_filter($mediaTypes, static fn($t) => $t === 'video'));
                if ($videoCount > 1 || ($videoCount === 1 && count($mediaIds) > 1)) {
                    echo json_encode(['success' => false, 'message' => 'يمكنك رفع فيديو واحد فقط أو صور (حتى 10 صور للكاروسيل) بدون خلط فيديو مع صور.']);
                    break;
                }
            }

            $validTargets = [];
            $hasIgTarget = false;
            foreach ((array) $targets as $t) {
                if (!is_array($t)) continue;
                $accId = (int) ($t['account_id'] ?? 0);
                $plat = strtolower(trim((string) ($t['platform'] ?? '')));
                if ($accId > 0 && in_array($plat, ['facebook', 'instagram'], true)) {
                    $validTargets[$accId . ':' . $plat] = ['account_id' => $accId, 'platform' => $plat];
                    if ($plat === 'instagram') {
                        $hasIgTarget = true;
                    }
                }
            }
            if (empty($validTargets)) {
                echo json_encode(['success' => false, 'message' => 'يرجى اختيار صفحة ومنصة واحدة على الأقل للنشر.']);
                break;
            }
            if ($hasIgTarget && empty($mediaIds)) {
                echo json_encode(['success' => false, 'message' => 'النشر على إنستغرام يتطلب صورة أو فيديو واحد على الأقل.']);
                break;
            }
            if ($hasIgTarget && mb_strlen($caption, 'UTF-8') > 2200) {
                echo json_encode(['success' => false, 'message' => 'نص إنستغرام يتجاوز الحد الأقصى (2200 حرف).']);
                break;
            }

            // Convert Africa/Casablanca scheduled time -> UTC and validate future only
            $scheduledUtc = null;
            if ($requestedStatus === 'scheduled') {
                if ($scheduledLocal === '') {
                    echo json_encode(['success' => false, 'message' => 'يرجى تحديد تاريخ ووقت الجدولة (توقيت الدار البيضاء).']);
                    break;
                }
                try {
                    $dtCasa = new DateTimeImmutable($scheduledLocal, new DateTimeZone('Africa/Casablanca'));
                    $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                    $dtUtc = $dtCasa->setTimezone(new DateTimeZone('UTC'));
                    if ($dtUtc <= $nowUtc) {
                        echo json_encode(['success' => false, 'message' => 'وقت الجدولة يجب أن يكون في المستقبل.']);
                        break;
                    }
                    $scheduledUtc = $dtUtc->format('Y-m-d H:i:s');
                } catch (Throwable $e) {
                    echo json_encode(['success' => false, 'message' => 'صيغة تاريخ الجدولة غير صالحة.']);
                    break;
                }
            }

            $publishNow = ($requestedStatus === 'publish_now');
            $dbStatus = match ($requestedStatus) {
                'pending'     => 'pending',
                'scheduled'   => 'scheduled',
                'publish_now' => 'publishing',
                default       => 'draft',
            };

            $adminId = (int) ($_SESSION['admin_user_id'] ?? 1);
            $pdo->beginTransaction();
            try {
                if ($id) {
                    $upd = $pdo->prepare("
                        UPDATE social_posts
                        SET caption = ?, first_comment = ?, status = ?, scheduled_at = ?
                        WHERE id = ? AND deleted_at IS NULL
                    ");
                    $upd->execute([$caption, $firstComment !== '' ? $firstComment : null, $dbStatus, $scheduledUtc, $id]);
                    $postId = $id;
                    $pdo->prepare("UPDATE social_post_media SET post_id = NULL WHERE post_id = ?")->execute([$postId]);
                    $pdo->prepare("DELETE FROM social_post_targets WHERE post_id = ? AND status != 'published'")->execute([$postId]);
                } else {
                    $ins = $pdo->prepare("
                        INSERT INTO social_posts (caption, first_comment, status, scheduled_at, created_by, source)
                        VALUES (?, ?, ?, ?, ?, 'dashboard')
                    ");
                    $ins->execute([$caption, $firstComment !== '' ? $firstComment : null, $dbStatus, $scheduledUtc, $adminId]);
                    $postId = (int) $pdo->lastInsertId();
                }

                // Link & order media
                $linkMedia = $pdo->prepare("UPDATE social_post_media SET post_id = ?, sort_order = ? WHERE id = ?");
                foreach ($mediaIds as $ord => $mid) {
                    $linkMedia->execute([$postId, $ord, $mid]);
                }

                // Upsert targets
                $insTarget = $pdo->prepare("
                    INSERT IGNORE INTO social_post_targets (post_id, account_id, platform, status, comment_status)
                    VALUES (?, ?, ?, 'pending', ?)
                ");
                $initCommentStatus = $firstComment !== '' ? 'pending' : 'none';
                foreach ($validTargets as $vt) {
                    $insTarget->execute([$postId, $vt['account_id'], $vt['platform'], $initCommentStatus]);
                }

                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }

            // If Publish Now was requested and Phase 3 engine exists, execute immediately; otherwise mark ready
            $publishReport = null;
            if ($publishNow) {
                if (file_exists(__DIR__ . '/../meta-social/MetaPublisherService.php')) {
                    require_once __DIR__ . '/../meta-social/MetaPublisherService.php';
                    $svc = new MetaPublisherService($pdo);
                    $publishReport = $svc->publishPost($postId);
                } else {
                    $pdo->prepare("UPDATE social_posts SET status = 'pending' WHERE id = ?")->execute([$postId]);
                    $publishReport = ['note' => 'تم حفظ المنشور بنجاح. سيتم تفعيل النشر الفعلي في المرحلة 3 (محرك النشر).'];
                }
            }

            echo json_encode([
                'success' => true,
                'id' => $postId,
                'publish_report' => $publishReport,
                'message' => $publishNow
                    ? ($publishReport['message'] ?? $publishReport['note'] ?? 'تم إرسال المنشور للنشر.')
                    : 'تم حفظ المنشور بنجاح.',
            ]);
            break;

        case 'social_duplicate_post':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            meta_social_ensure_tables($pdo);

            $id = (int) ($_POST['id'] ?? 0);
            $st = $pdo->prepare("SELECT * FROM social_posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$id]);
            $orig = $st->fetch();
            if (!$orig) {
                echo json_encode(['success' => false, 'message' => 'المنشور غير موجود.']);
                break;
            }

            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare("
                    INSERT INTO social_posts (caption, first_comment, status, scheduled_at, created_by, source)
                    VALUES (?, ?, 'draft', NULL, ?, 'dashboard')
                ");
                $ins->execute([$orig['caption'], $orig['first_comment'], (int) ($_SESSION['admin_user_id'] ?? 1)]);
                $newId = (int) $pdo->lastInsertId();

                // Clone media rows referencing the same stored files
                $mRows = $pdo->prepare("SELECT * FROM social_post_media WHERE post_id = ? ORDER BY sort_order ASC");
                $mRows->execute([$id]);
                $insM = $pdo->prepare("
                    INSERT INTO social_post_media (post_id, file_path, public_url, jpeg_path, jpeg_public_url, media_type, mime_type, width, height, file_size, sort_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                foreach ($mRows->fetchAll() as $m) {
                    $insM->execute([$newId, $m['file_path'], $m['public_url'], $m['jpeg_path'], $m['jpeg_public_url'], $m['media_type'], $m['mime_type'], $m['width'], $m['height'], $m['file_size'], $m['sort_order']]);
                }

                // Clone targets
                $tRows = $pdo->prepare("SELECT account_id, platform FROM social_post_targets WHERE post_id = ?");
                $tRows->execute([$id]);
                $insT = $pdo->prepare("INSERT INTO social_post_targets (post_id, account_id, platform, status, comment_status) VALUES (?, ?, ?, 'pending', ?)");
                $cStat = !empty($orig['first_comment']) ? 'pending' : 'none';
                foreach ($tRows->fetchAll() as $t) {
                    $insT->execute([$newId, $t['account_id'], $t['platform'], $cStat]);
                }
                $pdo->commit();
                echo json_encode(['success' => true, 'id' => $newId, 'message' => 'تم تكرار المنشور كمسودة جديدة.']);
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            break;

        case 'social_approve_post':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $id = (int) ($_POST['id'] ?? 0);
            $st = $pdo->prepare("SELECT id, status, scheduled_at FROM social_posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$id]);
            $p = $st->fetch();
            if (!$p) {
                echo json_encode(['success' => false, 'message' => 'المنشور غير موجود.']);
                break;
            }
            $hasFutureSched = !empty($p['scheduled_at']) && strtotime((string) $p['scheduled_at'] . ' UTC') > time();
            if ($hasFutureSched) {
                $pdo->prepare("UPDATE social_posts SET status = 'scheduled' WHERE id = ?")->execute([$id]);
                echo json_encode(['success' => true, 'message' => 'تمت الموافقة وجدولة المنشور بنجاح.']);
            } elseif (file_exists(__DIR__ . '/../meta-social/MetaPublisherService.php')) {
                require_once __DIR__ . '/../meta-social/MetaPublisherService.php';
                $svc = new MetaPublisherService($pdo);
                $res = $svc->publishPost($id);
                echo json_encode(['success' => !empty($res['ok']), 'message' => $res['message'] ?? 'تمت الموافقة والنشر.']);
            } else {
                $pdo->prepare("UPDATE social_posts SET status = 'draft' WHERE id = ?")->execute([$id]);
                echo json_encode(['success' => true, 'message' => 'تمت الموافقة على المنشور (سيُفعَّل النشر التلقائي في المرحلة 3).']);
            }
            break;

        case 'social_delete_post':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("UPDATE social_posts SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'تم حذف المنشور من لوحة التحكم (لم يُحذف من فيسبوك أو إنستغرام).']);
            break;

        case 'social_publish_post':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/MetaPublisherService.php';
            meta_social_ensure_tables($pdo);

            $id = (int) ($_POST['id'] ?? 0);
            $retryOnly = !empty($_POST['retry_failed_only']);
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'معرف المنشور غير صالح.']);
                break;
            }
            $svc = new MetaPublisherService($pdo);
            $res = $svc->publishPost($id, $retryOnly, false);
            echo json_encode([
                'success' => !empty($res['ok']),
                'status'  => $res['status'] ?? null,
                'results' => $res['results'] ?? [],
                'message' => $res['message'] ?? 'اكتملت عملية النشر.',
            ]);
            break;

        case 'social_retry_comment':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/MetaPublisherService.php';
            meta_social_ensure_tables($pdo);

            $targetId = (int) ($_POST['target_id'] ?? 0);
            if ($targetId <= 0) {
                echo json_encode(['success' => false, 'message' => 'معرف الهدف غير صالح.']);
                break;
            }
            $svc = new MetaPublisherService($pdo);
            $res = $svc->retryTargetComment($targetId);
            echo json_encode([
                'success' => !empty($res['ok']),
                'message' => $res['message'] ?? 'تمت محاولة إرسال التعليق الأول.',
            ]);
            break;

        case 'social_sync_views':
            require_valid_csrf();
            require_once __DIR__ . '/../migrations/migrate.php';
            require_once __DIR__ . '/../meta-social/Crypto.php';
            require_once __DIR__ . '/../meta-social/MetaGraphClient.php';
            meta_social_ensure_tables($pdo);

            $force = !empty($_POST['force']);
            $postIdsRaw = $_POST['post_ids'] ?? '';
            $postIds = [];
            if (is_array($postIdsRaw)) {
                $postIds = array_values(array_unique(array_filter(array_map('intval', $postIdsRaw), static fn($v) => $v > 0)));
            } elseif (is_string($postIdsRaw) && trim($postIdsRaw) !== '') {
                $decodedIds = json_decode($postIdsRaw, true);
                if (is_array($decodedIds)) {
                    $postIds = array_values(array_unique(array_filter(array_map('intval', $decodedIds), static fn($v) => $v > 0)));
                } else {
                    $postIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $postIdsRaw)), static fn($v) => $v > 0)));
                }
            }
            $singlePostId = (int) ($_POST['post_id'] ?? 0);
            if ($singlePostId > 0) {
                $postIds = [$singlePostId];
            }

            $where = [
                "t.platform = 'facebook'",
                "t.status = 'published'",
                "t.remote_post_id IS NOT NULL",
                "t.remote_post_id != ''",
                "p.deleted_at IS NULL",
                "a.is_enabled = 1",
                "a.disconnected_at IS NULL",
            ];
            $qParams = [];
            if (!empty($postIds)) {
                $postIds = array_slice($postIds, 0, 20);
                $ph = implode(',', array_fill(0, count($postIds), '?'));
                $where[] = "t.post_id IN ($ph)";
                $qParams = array_merge($qParams, $postIds);
            }
            if (!$force) {
                $where[] = "(t.views_updated_at IS NULL OR t.views_updated_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE))";
            }

            $sql = "
                SELECT t.id, t.post_id, t.account_id, t.remote_post_id, a.page_id, a.access_token_enc
                FROM social_post_targets t
                JOIN social_posts p ON p.id = t.post_id
                JOIN social_accounts a ON a.id = t.account_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY t.post_id DESC
                LIMIT 20
            ";
            $st = $pdo->prepare($sql);
            $st->execute($qParams);
            $rows = $st->fetchAll();

            $client = new MetaGraphClient($pdo);
            $updStmt = $pdo->prepare("UPDATE social_post_targets SET views_count = ?, views_updated_at = NOW() WHERE id = ?");
            $updated = [];
            $permissionMissing = false;
            $lastError = null;

            foreach ($rows as $row) {
                $token = MetaSocialCrypto::decrypt((string) $row['access_token_enc']);
                if ($token === '') {
                    continue;
                }
                $res = $client->getFacebookPostViews(
                    (string) $row['remote_post_id'],
                    $token,
                    (string) ($row['page_id'] ?? ''),
                    [
                        'post_id'    => (int) $row['post_id'],
                        'target_id'  => (int) $row['id'],
                        'account_id' => (int) $row['account_id'],
                    ]
                );
                if (!empty($res['ok']) && $res['views'] !== null) {
                    $viewsVal = max(0, (int) $res['views']);
                    $updStmt->execute([$viewsVal, (int) $row['id']]);
                    $updated[(int) $row['id']] = [
                        'post_id'          => (int) $row['post_id'],
                        'views_count'      => $viewsVal,
                        'views_updated_at' => date('Y-m-d H:i:s'),
                    ];
                } elseif (!empty($res['permission_missing'])) {
                    $permissionMissing = true;
                    $lastError = $res['error'] ?: 'صلاحية read_insights غير مفعّلة في توكن Meta.';
                    break;
                } else {
                    $lastError = $res['error'] ?? $lastError;
                }
            }

            if ($permissionMissing) {
                echo json_encode([
                    'success'            => false,
                    'permission_missing' => true,
                    'updated_count'      => count($updated),
                    'updated'            => $updated,
                    'message'            => 'يتطلب جلب مشاهدات منشورات فيسبوك صلاحية read_insights في توكن Meta (أضفها عند توليد التوكن ثم أعد ربط الصفحة).',
                ]);
                break;
            }

            echo json_encode([
                'success'            => true,
                'permission_missing' => false,
                'checked_count'      => count($rows),
                'updated_count'      => count($updated),
                'updated'            => $updated,
                'message'            => count($updated) > 0
                    ? ('تم تحديث مشاهدات ' . count($updated) . ' منشور بنجاح.')
                    : (count($rows) === 0 ? 'المشاهدات محدّثة بالفعل.' : ($lastError ?: 'لم تتوفر بيانات مشاهدات جديدة بعد.')),
            ]);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'الطلب غير معروف.']);
            break;
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'خطأ في الخادم: ' . $e->getMessage()]);
}
