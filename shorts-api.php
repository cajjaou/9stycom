<?php
/**
 * shorts-api.php — Infinite Looping, Cookie & Topic-Aware Reels API.
 * Serves BOTH Short Posts (post_type='post') and Full Articles (post_type='article')
 * plus YouTube Shorts stored in metas.youtube_url.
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

function reel_extract_youtube_id(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (preg_match('/(?:youtube\.com\/(?:shorts\/|embed\/|watch\?.*?v=)|youtu\.be\/)([A-Za-z0-9_-]{11})/i', $url, $m)) {
        return $m[1];
    }
    return '';
}

function reel_extract_keywords(string $text): array
{
    $stopWords = [
        'في', 'من', 'على', 'إلى', 'عن', 'مع', 'هذا', 'هذه', 'التي', 'الذي', 'أن', 'إن',
        'كان', 'يكون', 'بعد', 'قبل', 'كل', 'بين', 'حول', 'عند', 'كما', 'أو', 'ثم', 'حتى',
        'بشكل', 'خلال', 'عبر', 'الخبر', 'أخبار', 'المغرب', 'جديد', 'اليوم', 'منشور', 'قصير',
    ];
    $clean = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text) ?? '';
    $tokens = preg_split('/\s+/u', trim($clean)) ?: [];
    $keywords = [];
    foreach ($tokens as $tok) {
        if (mb_strlen($tok, 'UTF-8') < 4) {
            continue;
        }
        if (in_array($tok, $stopWords, true)) {
            continue;
        }
        $keywords[$tok] = true;
        if (count($keywords) >= 5) {
            break;
        }
    }
    return array_keys($keywords);
}

function resolve_reel_article_link(PDO $pdo, array $post, array $metas = []): array
{
    $siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');

    // 1) Explicit target_url from short post editor (highest priority!)
    $explicitTarget = trim((string) ($metas['target_url'] ?? ''));
    if ($explicitTarget !== '' && preg_match('#^(https?://|/)#i', $explicitTarget)) {
        return ['url' => $explicitTarget, 'label' => 'اقرأ المقال الكامل ←'];
    }

    $isShort = (($post['post_type'] ?? 'article') === 'post');
    if (!$isShort && !empty($post['slug'])) {
        return ['url' => '/' . $post['slug'], 'label' => 'اقرأ المقال الكامل ←'];
    }

    // 2) Link embedded inside content
    $content = (string) ($post['content'] ?? '');
    if (preg_match('/href=["\']((?:https?:\/\/(?:www\.)?9sty\.com)?\/[^"\'\s#]+)["\']/i', $content, $m)) {
        $href = $m[1];
        if (!str_starts_with($href, 'http')) {
            $href = $siteUrl . $href;
        }
        return ['url' => $href, 'label' => 'اقرأ المقال الكامل ←'];
    }

    // 3) Latest related full article in same category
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

function query_reel_rows(PDO $pdo, array $excludeIds, array $interestCats, array $keywords, int $limit): array
{
    $where = ["p.status = 'published'", "p.deleted_at IS NULL"];
    $params = [];
    if (!empty($excludeIds)) {
        $ph = implode(',', array_fill(0, count($excludeIds), '?'));
        $where[] = "p.id NOT IN ($ph)";
        $params = array_merge($params, $excludeIds);
    }

    // Score relevance: keyword match in title/content + favorite category cookie + randomized discovery!
    $scoreExprParts = [];
    $scoreParams = [];
    foreach ($keywords as $kw) {
        $scoreExprParts[] = "(CASE WHEN p.title LIKE ? THEN 6 WHEN p.content LIKE ? THEN 2 ELSE 0 END)";
        $like = '%' . $kw . '%';
        $scoreParams[] = $like;
        $scoreParams[] = $like;
    }
    if (!empty($interestCats)) {
        $catScore = "(CASE p.category_id ";
        foreach ($interestCats as $idx => $cid) {
            $weight = max(1, count($interestCats) - $idx) * 2;
            $catScore .= "WHEN " . (int) $cid . " THEN " . $weight . " ";
        }
        $catScore .= "ELSE 0 END)";
        $scoreExprParts[] = $catScore;
    }

    $orderSql = !empty($scoreExprParts)
        ? '(' . implode(' + ', $scoreExprParts) . ') DESC, RAND()'
        : 'RAND()';

    $sql = "
        SELECT p.id, p.slug, p.short_code, p.title, p.excerpt, p.content, p.metas, p.image,
               p.category_id, p.post_type, p.views, p.created_at, c.name AS category_name,
               (SELECT COUNT(*) FROM news_comments nc WHERE nc.post_id = p.id AND (nc.status != 'hidden' OR nc.status IS NULL)) AS comments_count
        FROM news_posts p
        LEFT JOIN news_categories c ON c.id = p.category_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY $orderSql
        LIMIT $limit
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge($params, $scoreParams));
    return $stmt->fetchAll();
}

$limit = max(1, min(12, (int) ($_GET['limit'] ?? 6)));
$rawExclude = (string) ($_GET['exclude'] ?? '');
$excludeIds = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawExclude)), fn($v) => $v > 0)));
$recentIds = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['recent'] ?? ''))), fn($v) => $v > 0)));

// Interests from query param AND/OR cookie
$interestCats = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_GET['interests'] ?? ''))), fn($v) => $v > 0)));
if (empty($interestCats) && !empty($_COOKIE['9sty_interests'])) {
    $cookieMap = json_decode((string) $_COOKIE['9sty_interests'], true);
    if (is_array($cookieMap)) {
        arsort($cookieMap);
        $interestCats = array_values(array_filter(array_map('intval', array_keys($cookieMap)), fn($v) => $v > 0));
    }
}
$interestCats = array_slice($interestCats, 0, 5);

$keywords = reel_extract_keywords((string) ($_GET['q'] ?? ''));

$rows = [];
try {
    // 1) Try unseen posts first (topic & interest prioritized + shuffled)
    $rows = query_reel_rows($pdo, $excludeIds, $interestCats, $keywords, $limit);

    // 2) Infinite loop recycle: if fewer than $limit unseen posts remain, recycle randomly
    //    (skipping only the most recent 2–3 shown so back-to-back repeats don't happen)
    if (count($rows) < $limit) {
        $skip = !empty($recentIds) ? array_slice($recentIds, -3) : array_slice($excludeIds, -3);
        foreach ($rows as $r) {
            $skip[] = (int) $r['id'];
        }
        $skip = array_values(array_unique($skip));
        $need = $limit - count($rows);
        $more = query_reel_rows($pdo, $skip, $interestCats, $keywords, $need);
        if (empty($more) && !empty($skip)) {
            $more = query_reel_rows($pdo, [], [], [], $need);
        }
        $rows = array_merge($rows, $more);
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'items' => [], 'has_more' => false]);
    exit;
}

$siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');
$items = [];
foreach ($rows as $r) {
    $metas = json_decode((string) ($r['metas'] ?? '{}'), true);
    if (!is_array($metas)) {
        $metas = [];
    }
    $target = resolve_reel_article_link($pdo, $r, $metas);
    $plainExcerpt = trim((string) ($r['excerpt'] ?? ''));
    if ($plainExcerpt === '') {
        $plainExcerpt = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($r['content'] ?? ''))) ?? ''), 0, 140, 'UTF-8');
    }
    $shortCode = (string) ($r['short_code'] ?? '');
    $baseShortUrl = $shortCode !== '' ? ($siteUrl . '/s/' . $shortCode) : ($siteUrl . '/' . $r['slug']);
    $siCode = generate_reel_si_code();
    $ytId = reel_extract_youtube_id((string) ($metas['youtube_url'] ?? ''));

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
        'youtube_id'     => $ytId,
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
    'has_more' => count($items) > 0, // Always infinite loop as long as DB has content!
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
