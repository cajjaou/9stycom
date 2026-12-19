<?php
require_once 'db.php';
require_once __DIR__ . '/bot-guard.php';

// التحقق من وجود short_code في الرابط
$short_code = $_GET['c'] ?? '';
$si_code = trim((string)($_GET['si'] ?? ''));
if (!preg_match('/^[A-Za-z0-9]{5,16}$/', $si_code)) {
    $si_code = '';
}

try {
    $pdo = get_db();
} catch (Exception $e) {
    die("Database connection failed.");
}

$guard = bot_guard_enforce($pdo);

if (empty($short_code)) {
    header("Location: /");
    exit;
}

// 1) البحث عن الرابط في جدول المقالات news_posts
$stmt = $pdo->prepare("SELECT id, slug FROM news_posts WHERE short_code = ? AND deleted_at IS NULL LIMIT 1");
$stmt->execute([$short_code]);
$post = $stmt->fetch();

$target_url = null;
$is_post = false;
$post_id = null;

if ($post) {
    $target_url = "/" . urlencode($post['slug']);
    $is_post = true;
    $post_id = $post['id'];
} else {
    // 2) إذا لم يوجد في المقالات، نبحث عنه في جدول الروابط المختصرة short_links
    $stmt = $pdo->prepare("SELECT destination_url FROM short_links WHERE short_code = ? LIMIT 1");
    $stmt->execute([$short_code]);
    $link = $stmt->fetch();
    
    if ($link) {
        $target_url = $link['destination_url'];
    }
}

if ($target_url) {
    // 🔹 تحديث المشاهدات والتتبع للبشر فقط (البوتات يتم تصفيتها عبر bot-guard.php)
    if (!empty($guard['is_human'])) {
        if ($is_post) {
            // Note: templates/post.php increments news_posts.views on redirect landing;
            // we still update short_links / post_share_links & news_tracking here.
        } else {
            $stmt_upd = $pdo->prepare("UPDATE short_links SET clicks = clicks + 1 WHERE short_code = ?");
            $stmt_upd->execute([$short_code]);
        }

        // 🔹 جمع معلومات الزائر
        $ip         = bot_guard_client_ip();
        $user_agent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
        $referer    = substr($_SERVER['HTTP_REFERER'] ?? '', 0, 500);

        // 🔹 جلب معلومات الدولة والمدينة بطريقة آمنة وسريعة
        $country = bot_guard_resolve_country_from_headers() ?? '';
        $city    = '';
        if ($country === '' && !empty($ip) && $ip !== '127.0.0.1' && $ip !== '::1' && $ip !== '0.0.0.0') {
            $ctx = stream_context_create(['http' => ['timeout' => 1.5]]);
            $geo_json = @file_get_contents("http://ip-api.com/json/" . $ip, false, $ctx);
            if ($geo_json) {
                $geo = json_decode($geo_json, true);
                if (is_array($geo)) {
                    $country = $geo['country'] ?? '';
                    $city    = $geo['city'] ?? '';
                }
            }
        }

        // 🔹 حفظ البيانات في جدول التتبع + تحديث عداد المشاركات (si)
        if ($si_code !== '') {
            try {
                $stmt_si_ins = $pdo->prepare("
                    INSERT IGNORE INTO post_share_links (post_id, short_code, si_code, platform, visits, last_visit_at)
                    VALUES (?, ?, ?, 'direct', 0, NOW())
                ");
                $stmt_si_ins->execute([$post_id, $short_code, $si_code]);

                $stmt_si_upd = $pdo->prepare("
                    UPDATE post_share_links SET visits = visits + 1, last_visit_at = NOW() WHERE si_code = ?
                ");
                $stmt_si_upd->execute([$si_code]);
            } catch (Exception $e) {
                error_log('post_share_links update failed: ' . $e->getMessage());
            }
        }

        try {
            $stmt_track = $pdo->prepare("
                INSERT INTO news_tracking (short_code, si_code, ip_address, user_agent, referer, country, city, is_bot)
                VALUES (?, ?, ?, ?, ?, ?, ?, 0)
            ");
            $stmt_track->execute([$short_code, $si_code !== '' ? $si_code : null, $ip, $user_agent, $referer, $country, $city]);
        } catch (Exception $e) {
            error_log('news_tracking insert failed: ' . $e->getMessage());
        }

        // Log external short_links click in site_visits (post redirects are tracked on landing in index.php)
        if (!$is_post) {
            bot_guard_track_visit($pdo, [
                'page_type'  => 'short_link',
                'short_code' => $short_code,
                'page_url'   => '/s/' . $short_code,
                'country'    => $country !== '' ? $country : null,
                'city'       => $city !== '' ? $city : null,
            ]);
        }
    }

    // 🔹 تحويل الزائر إلى الرابط المستهدف (مع إضافة كود أفلييت JanaBio لأي رابط تابع لها)
    if (!$is_post && file_exists(__DIR__ . '/janabio-products.php')) {
        require_once __DIR__ . '/janabio-products.php';
        $target_url = janabio_append_affiliate_ref((string) $target_url);
    }
    header("Location: " . $target_url, true, 302);
    exit;

} else {
    header("Location: /404");
    exit;
}
?>
