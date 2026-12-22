<?php
/**
 * shorts-api.php — Infinite Scroll & Visit Tracking API for Reels-style Short Posts.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/bot-guard.php';

$pdo = get_db();
bot_guard_enforce($pdo, ['json' => true]);

$action = $_GET['action'] ?? 'list';

if ($action === 'track') {
    $postId = (int) ($_GET['id'] ?? 0);
    if ($postId > 0 && bot_guard_is_human()) {
        try {
            $st = $pdo->prepare("SELECT id, slug, short_code, category_id FROM news_posts WHERE id = ? AND status = 'published' AND deleted_at IS NULL LIMIT 1");
            $st->execute([$postId]);
            $p = $st->fetch();
            if ($p) {
                $pdo->prepare("UPDATE news_posts SET views = views + 1 WHERE id = ?")->execute([$p['id']]);
                bot_guard_track_visit($pdo, [
                    'page_type'   => 'short_post',
                    'post_id'     => $p['id'],
                    'short_code'  => $p['short_code'] ?? null,
                    'category_id' => $p['category_id'] ?? null,
                    'page_url'    => '/' . $p['slug'],
                ]);
            }
        } catch (Throwable $e) {
        }
    }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'spam_challenge') {
    $num1 = rand(1, 9);
    $num2 = rand(1, 9);
    $ans = $num1 + $num2;
    $time = time();
    $salt = '9sty_comment_anti_spam_2026';
    $hash = hash('sha256', $ans . '|' . $time . '|' . $salt);
    echo json_encode([
        'success' => true,
        'question' => "$num1 + $num2 = ?",
        'spam_time' => $time,
        'spam_hash' => $hash,
    ]);
    exit;
}

/**
 * Find the best target full-article URL for a short post's CTA button.
 */
function resolve_reel_article_link(PDO $pdo, array $post): array
{
    $siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');
    $content = (string) ($post['content'] ?? '');

    // 1) If author linked a full article directly inside the short post HTML, honor it
    if (preg_match('/href=["\']((?:https?:\/\/(?:www\.)?9sty\.com)?\/[^"\'\s#]+)["\']/i', $content, $m)) {
        $href = $m[1];
        if (!str_starts_with($href, 'http')) {
            $href = $siteUrl . $href;
        }
        return ['url' => $href, 'title' => 'اقرأ المقال الكامل'];
    }

    // 2) Otherwise pick latest published full article in the same category
    $catId = (int) ($post['category_id'] ?? 0);
    if ($catId > 0) {
        $st = $pdo->prepare("
            SELECT slug, title FROM news_posts
            WHERE status = 'published' AND deleted_at IS NULL
              AND category_id = ?
              AND (post_type = 'article' OR post_type IS NULL OR post_type = '')
            ORDER BY id DESC LIMIT 1
        ");
        $st->execute([$catId]);
        $row = $st->fetch();
        if ($row) {
            return ['url' => '/' . $row['slug'], 'title' => $row['title']];
        }
    }

    // 3) Fallback to latest published full article overall
    $st = $pdo->query("
        SELECT slug, title FROM news_posts
        WHERE status = 'published' AND deleted_at IS NULL
          AND (post_type = 'article' OR post_type IS NULL OR post_type = '')
        ORDER BY id DESC LIMIT 1
    ");
    $row = $st ? $st->fetch() : null;
    if ($row) {
        return ['url' => '/' . $row['slug'], 'title' => $row['title']];
    }

    return ['url' => '/', 'title' => 'تصفح آخر الأخبار'];
}

$limit = max(1, min(10, (int) ($_GET['limit'] ?? 5)));
$rawExclude = (string) ($_GET['exclude'] ?? '');
$excludeIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawExclude)), fn($v) => $v > 0)));

$where = ["p.status = 'published'", "p.deleted_at IS NULL", "p.post_type = 'post'"];
$params = [];
if (!empty($excludeIds)) {
    $ph = implode(',', array_fill(0, count($excludeIds), '?'));
    $where[] = "p.id NOT IN ($ph)";
    $params = $excludeIds;
}

try {
    $stmt = $pdo->prepare("
        SELECT p.id, p.slug, p.short_code, p.title, p.excerpt, p.content, p.image,
               p.category_id, p.views, p.created_at, c.name AS category_name,
               (SELECT COUNT(*) FROM news_comments nc WHERE nc.post_id = p.id AND (nc.status != 'hidden' OR nc.status IS NULL)) AS comments_count
        FROM news_posts p
        LEFT JOIN news_categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY p.id DESC
        LIMIT $limit
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'items' => [], 'has_more' => false]);
    exit;
}

$siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');
$items = [];
foreach ($rows as $r) {
    $target = resolve_reel_article_link($pdo, $r);
    $plainExcerpt = trim((string) ($r['excerpt'] ?? ''));
    if ($plainExcerpt === '') {
        $plainExcerpt = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($r['content'] ?? ''))) ?? ''), 0, 140, 'UTF-8');
    }
    $items[] = [
        'id'             => (int) $r['id'],
        'slug'           => (string) $r['slug'],
        'short_code'     => (string) ($r['short_code'] ?? ''),
        'short_url'      => !empty($r['short_code']) ? ($siteUrl . '/s/' . $r['short_code']) : ($siteUrl . '/' . $r['slug']),
        'title'          => (string) $r['title'],
        'excerpt'        => $plainExcerpt,
        'image'          => post_thumb($r['image'] ?? ''),
        'category_id'    => (int) ($r['category_id'] ?? 0),
        'category_name'  => (string) ($r['category_name'] ?? 'أخبار المغرب'),
        'category_color' => category_color((int) ($r['category_id'] ?? 0)),
        'comments_count' => (int) ($r['comments_count'] ?? 0),
        'article_url'    => $target['url'],
        'article_title'  => $target['title'],
        'created_ago'    => time_ago($r['created_at']),
    ];
}

echo json_encode([
    'success'  => true,
    'items'    => $items,
    'has_more' => count($items) === $limit,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
