<?php
/**
 * shorts-api.php — Infinite Scroll & Visit Tracking API for the Reels-style Feed.
 * Serves BOTH Short Posts (post_type='post') and Full Articles (post_type='article'),
 * prioritized by the visitor's category interests, recency, and popularity so scrolling never ends.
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
            $st = $pdo->prepare("SELECT id, slug, short_code, category_id, post_type FROM news_posts WHERE id = ? AND status = 'published' AND deleted_at IS NULL LIMIT 1");
            $st->execute([$postId]);
            $p = $st->fetch();
            if ($p) {
                $pdo->prepare("UPDATE news_posts SET views = views + 1 WHERE id = ?")->execute([$p['id']]);
                $isShort = (($p['post_type'] ?? 'article') === 'post');
                bot_guard_track_visit($pdo, [
                    'page_type'   => $isShort ? 'short_post' : 'article',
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
        'success'   => true,
        'question'  => "$num1 + $num2 = ?",
        'spam_time' => $time,
        'spam_hash' => $hash,
    ]);
    exit;
}

/**
 * Resolve the target article button URL & label for a Reel item.
 * - Full articles link directly to themselves.
 * - Short posts link to an explicit href inside content, or latest related full article in same category.
 */
function resolve_reel_article_link(PDO $pdo, array $post): array
{
    $siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');
    $isShort = (($post['post_type'] ?? 'article') === 'post');

    if (!$isShort && !empty($post['slug'])) {
        return ['url' => '/' . $post['slug'], 'label' => 'اقرأ المقال الكامل ←'];
    }

    $content = (string) ($post['content'] ?? '');
    if (preg_match('/href=["\']((?:https?:\/\/(?:www\.)?9sty\.com)?\/[^"\'\s#]+)["\']/i', $content, $m)) {
        $href = $m[1];
        if (!str_starts_with($href, 'http')) {
            $href = $siteUrl . $href;
        }
        return ['url' => $href, 'label' => 'اقرأ المقال الكامل ←'];
    }

    $catId = (int) ($post['category_id'] ?? 0);
    if ($catId > 0) {
        $st = $pdo->prepare("
            SELECT slug FROM news_posts
            WHERE status = 'published' AND deleted_at IS NULL
              AND category_id = ?
              AND (post_type = 'article' OR post_type IS NULL OR post_type = '')
            ORDER BY id DESC LIMIT 1
        ");
        $st->execute([$catId]);
        $slug = $st->fetchColumn();
        if ($slug) {
            return ['url' => '/' . $slug, 'label' => 'اقرأ المقال الكامل ←'];
        }
    }

    $slug = $pdo->query("
        SELECT slug FROM news_posts
        WHERE status = 'published' AND deleted_at IS NULL
          AND (post_type = 'article' OR post_type IS NULL OR post_type = '')
        ORDER BY id DESC LIMIT 1
    ")->fetchColumn();
    if ($slug) {
        return ['url' => '/' . $slug, 'label' => 'اقرأ المقال الكامل ←'];
    }

    return ['url' => '/', 'label' => 'تصفح آخر الأخبار ←'];
}

function generate_reel_si_code(): string
{
    $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $out = '';
    for ($i = 0; $i < 7; $i++) {
        $out .= $chars[random_int(0, 61)];
    }
    return $out;
}

$limit = max(1, min(12, (int) ($_GET['limit'] ?? 6)));
$rawExclude = (string) ($_GET['exclude'] ?? '');
$excludeIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawExclude)), fn($v) => $v > 0)));

// Parse preferred category IDs sorted by visitor interest score (e.g., "3,7,1")
$rawInterests = (string) ($_GET['interests'] ?? '');
$interestCats = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawInterests)), fn($v) => $v > 0)));
$interestCats = array_slice($interestCats, 0, 5);

$where = ["p.status = 'published'", "p.deleted_at IS NULL"];
$params = [];
if (!empty($excludeIds)) {
    $ph = implode(',', array_fill(0, count($excludeIds), '?'));
    $where[] = "p.id NOT IN ($ph)";
    $params = $excludeIds;
}

// Build interest-weighted ORDER BY:
// 1) Matching visitor's favorite categories come first (ranked by interest order),
// 2) Short posts get a gentle boost if fresh, then latest & popular news.
$orderParts = [];
if (!empty($interestCats)) {
    $caseSql = "CASE p.category_id ";
    foreach ($interestCats as $idx => $cid) {
        $weight = count($interestCats) - $idx;
        $caseSql .= "WHEN " . (int) $cid . " THEN " . $weight . " ";
    }
    $caseSql .= "ELSE 0 END DESC";
    $orderParts[] = $caseSql;
}
$orderParts[] = "(p.id DESC)";
$orderSql = implode(', ', $orderParts);

try {
    $stmt = $pdo->prepare("
        SELECT p.id, p.slug, p.short_code, p.title, p.excerpt, p.content, p.image,
               p.category_id, p.post_type, p.views, p.created_at, c.name AS category_name,
               (SELECT COUNT(*) FROM news_comments nc WHERE nc.post_id = p.id AND (nc.status != 'hidden' OR nc.status IS NULL)) AS comments_count
        FROM news_posts p
        LEFT JOIN news_categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY $orderSql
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
    $shortCode = (string) ($r['short_code'] ?? '');
    $baseShortUrl = $shortCode !== '' ? ($siteUrl . '/s/' . $shortCode) : ($siteUrl . '/' . $r['slug']);
    $siCode = generate_reel_si_code();

    $items[] = [
        'id'             => (int) $r['id'],
        'slug'           => (string) $r['slug'],
        'short_code'     => $shortCode,
        'base_short_url' => $baseShortUrl,
        'si_code'        => $siCode,
        'short_url'      => $baseShortUrl . (str_contains($baseShortUrl, '?') ? '&' : '?') . 'si=' . $siCode,
        'post_type'      => (($r['post_type'] ?? 'article') === 'post') ? 'post' : 'article',
        'title'          => (string) $r['title'],
        'excerpt'        => $plainExcerpt,
        'image'          => post_thumb($r['image'] ?? ''),
        'category_id'    => (int) ($r['category_id'] ?? 0),
        'category_name'  => (string) ($r['category_name'] ?? 'أخبار المغرب'),
        'category_color' => category_color((int) ($r['category_id'] ?? 0)),
        'comments_count' => (int) ($r['comments_count'] ?? 0),
        'article_url'    => $target['url'],
        'cta_label'      => $target['label'],
        'created_ago'    => time_ago($r['created_at']),
    ];
}

echo json_encode([
    'success'  => true,
    'items'    => $items,
    'has_more' => count($items) === $limit,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
