<?php
/**
 * templates/short-post.php — Full-screen Reels-style vertical Short Posts viewer for 9sty.com.
 * Uses deep navy (#1c3452) + vibrant yellow/amber (#f1d025) matching the site & dashboard design.
 */

require_once __DIR__ . '/../seo-helper.php';

// +1 view for the initial short post (humans only)
if (!function_exists('bot_guard_is_human') || bot_guard_is_human()) {
    try {
        $pdo->prepare("UPDATE news_posts SET views = views + 1 WHERE id = ?")->execute([$article['id']]);
    } catch (Throwable $e) {
    }
}

$siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');

// Resolve best linked full article for CTA button
function reel_find_target_article(PDO $pdo, array $post, string $siteUrl): string
{
    $content = (string) ($post['content'] ?? '');
    if (preg_match('/href=["\']((?:https?:\/\/(?:www\.)?9sty\.com)?\/[^"\'\s#]+)["\']/i', $content, $m)) {
        $href = $m[1];
        return str_starts_with($href, 'http') ? $href : ($siteUrl . $href);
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
            return '/' . $slug;
        }
    }
    $slug = $pdo->query("
        SELECT slug FROM news_posts
        WHERE status = 'published' AND deleted_at IS NULL
          AND (post_type = 'article' OR post_type IS NULL OR post_type = '')
        ORDER BY id DESC LIMIT 1
    ")->fetchColumn();
    return $slug ? ('/' . $slug) : '/';
}

// Fetch comments count for initial short post
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM news_comments WHERE post_id = ? AND (status != 'hidden' OR status IS NULL)");
$cntStmt->execute([(int) $article['id']]);
$initialCommentsCount = (int) $cntStmt->fetchColumn();

$initialExcerpt = trim((string) ($article['excerpt'] ?? ''));
if ($initialExcerpt === '') {
    $initialExcerpt = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($article['content'] ?? ''))) ?? ''), 0, 140, 'UTF-8');
}

$initialItems = [[
    'id'             => (int) $article['id'],
    'slug'           => (string) $article['slug'],
    'short_code'     => (string) ($article['short_code'] ?? ''),
    'short_url'      => !empty($article['short_code']) ? ($siteUrl . '/s/' . $article['short_code']) : ($siteUrl . '/' . $article['slug']),
    'title'          => (string) $article['title'],
    'excerpt'        => $initialExcerpt,
    'image'          => post_thumb($article['image'] ?? ''),
    'category_id'    => (int) ($article['category_id'] ?? 0),
    'category_name'  => (string) ($article['category_name'] ?? 'أخبار المغرب'),
    'category_color' => category_color((int) ($article['category_id'] ?? 0)),
    'comments_count' => $initialCommentsCount,
    'article_url'    => reel_find_target_article($pdo, $article, $siteUrl),
    'created_ago'    => time_ago($article['created_at']),
]];

// Preload next 4 items (same category first across ALL published posts/articles, then latest news)
$initialCatId = (int) ($article['category_id'] ?? 0);
$nextStmt = $pdo->prepare("
    SELECT p.id, p.slug, p.short_code, p.title, p.excerpt, p.content, p.image,
           p.category_id, p.post_type, p.views, p.created_at, c.name AS category_name,
           (SELECT COUNT(*) FROM news_comments nc WHERE nc.post_id = p.id AND (nc.status != 'hidden' OR nc.status IS NULL)) AS comments_count
    FROM news_posts p
    LEFT JOIN news_categories c ON c.id = p.category_id
    WHERE p.status = 'published' AND p.deleted_at IS NULL
      AND p.id != ?
    ORDER BY (CASE WHEN p.category_id = ? THEN 1 ELSE 0 END) DESC, p.id DESC
    LIMIT 4
");
$nextStmt->execute([(int) $article['id'], $initialCatId]);
$siChars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
$makeSi = function () use ($siChars): string {
    $out = '';
    for ($i = 0; $i < 7; $i++) {
        $out .= $siChars[random_int(0, 61)];
    }
    return $out;
};

$initShortCode = (string) ($article['short_code'] ?? '');
$initBaseShort = $initShortCode !== '' ? ($siteUrl . '/s/' . $initShortCode) : ($siteUrl . '/' . $article['slug']);
$initSi = $makeSi();
$initialItems[0]['base_short_url'] = $initBaseShort;
$initialItems[0]['si_code'] = $initSi;
$initialItems[0]['short_url'] = $initBaseShort . (str_contains($initBaseShort, '?') ? '&' : '?') . 'si=' . $initSi;
$initialItems[0]['post_type'] = (($article['post_type'] ?? 'article') === 'post') ? 'post' : 'article';
$initialItems[0]['cta_label'] = 'اقرأ المقال الكامل ←';

foreach ($nextStmt->fetchAll() as $r) {
    $ex = trim((string) ($r['excerpt'] ?? ''));
    if ($ex === '') {
        $ex = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($r['content'] ?? ''))) ?? ''), 0, 140, 'UTF-8');
    }
    $sc = (string) ($r['short_code'] ?? '');
    $baseShort = $sc !== '' ? ($siteUrl . '/s/' . $sc) : ($siteUrl . '/' . $r['slug']);
    $siCode = $makeSi();
    $isShortRow = (($r['post_type'] ?? 'article') === 'post');
    $targetUrl = $isShortRow ? reel_find_target_article($pdo, $r, $siteUrl) : ('/' . $r['slug']);

    $initialItems[] = [
        'id'             => (int) $r['id'],
        'slug'           => (string) $r['slug'],
        'short_code'     => $sc,
        'base_short_url' => $baseShort,
        'si_code'        => $siCode,
        'short_url'      => $baseShort . (str_contains($baseShort, '?') ? '&' : '?') . 'si=' . $siCode,
        'post_type'      => $isShortRow ? 'post' : 'article',
        'title'          => (string) $r['title'],
        'excerpt'        => $ex,
        'image'          => post_thumb($r['image'] ?? ''),
        'category_id'    => (int) ($r['category_id'] ?? 0),
        'category_name'  => (string) ($r['category_name'] ?? 'أخبار المغرب'),
        'category_color' => category_color((int) ($r['category_id'] ?? 0)),
        'comments_count' => (int) ($r['comments_count'] ?? 0),
        'article_url'    => $targetUrl,
        'cta_label'      => 'اقرأ المقال الكامل ←',
        'created_ago'    => time_ago($r['created_at']),
    ];
}

// Initial anti-spam math challenge
$num1 = rand(1, 9);
$num2 = rand(1, 9);
$spamTime = time();
$spamHash = hash('sha256', ($num1 + $num2) . '|' . $spamTime . '|9sty_comment_anti_spam_2026');
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<?= render_seo_tags() ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@500;600;700;800&display=swap" rel="stylesheet">
<script defer src="https://cdn.jsdelivr.net/npm/lucide@0.400.0/dist/umd/lucide.min.js"></script>
<?= render_tracking_codes() ?>
<style>
  :root {
    --navy: #1c3452;
    --navy-dark: #0f1d2e;
    --yellow: #f1d025;
    --yellow-grad: linear-gradient(135deg, #f7e46a 0%, #f1d025 55%, #d4b01e 100%);
    --bg: #f0f7fa;
    --surface: #ffffff;
    --surface-2: #f6fafd;
    --border: #dcebf2;
    --text: #1c3452;
    --muted: #556b86;
  }
  *, *::before, *::after { box-sizing: border-box; }
  html, body {
    margin: 0;
    padding: 0;
    height: 100%;
    overflow: hidden;
    background: var(--navy-dark);
    font-family: 'Cairo', system-ui, -apple-system, sans-serif;
    color: #fff;
    -webkit-font-smoothing: antialiased;
  }
  a { color: inherit; text-decoration: none; }
  button { font-family: inherit; }

  /* Centered mobile-reel frame on desktop, full viewport on phones */
  .reels-stage {
    position: relative;
    width: 100%;
    height: 100dvh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: radial-gradient(circle at top, #1c3452 0%, #0f1d2e 70%);
  }
  .reels-phone {
    position: relative;
    width: 100%;
    max-width: 440px;
    height: 100dvh;
    background: #0b1623;
    overflow: hidden;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.5);
  }
  @media (min-width: 641px) {
    .reels-phone {
      height: calc(100dvh - 28px);
      max-height: 880px;
      border-radius: 26px;
      border: 1px solid rgba(255, 255, 255, 0.14);
    }
  }

  /* Fixed Top Bar inside Reels frame */
  .reels-topbar {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    z-index: 25;
    padding: calc(14px + env(safe-area-inset-top, 0px)) 16px 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: linear-gradient(180deg, rgba(15, 29, 46, 0.72) 0%, transparent 100%);
    pointer-events: none;
  }
  .reels-topbar > * { pointer-events: auto; }
  .reels-back {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.25);
    background: rgba(28, 52, 82, 0.65);
    backdrop-filter: blur(8px);
    color: #fff;
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: transform .15s ease, background .15s ease;
  }
  .reels-back:hover { background: var(--navy); transform: scale(1.05); }
  .reels-brand-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255, 255, 255, 0.92);
    color: var(--navy);
    padding: 5px 12px;
    border-radius: 999px;
    font-size: 12.5px;
    font-weight: 800;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.2);
  }
  .reels-brand-pill .dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--yellow);
    box-shadow: 0 0 0 2px var(--navy);
  }
  .reels-brand-pill .sep { opacity: 0.35; }

  /* Vertical snap-scroll feed */
  .reels-feed {
    width: 100%;
    height: 100%;
    overflow-y: scroll;
    scroll-snap-type: y mandatory;
    scroll-behavior: smooth;
    scrollbar-width: none;
  }
  .reels-feed::-webkit-scrollbar { display: none; }

  /* Single Reel Slide */
  .reel-slide {
    position: relative;
    width: 100%;
    height: 100%;
    scroll-snap-align: start;
    scroll-snap-stop: always;
    overflow: hidden;
    background: #0b1623;
  }
  .reel-bg {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    user-select: none;
  }
  .reel-gradient {
    position: absolute;
    inset: 0;
    background:
      linear-gradient(180deg, rgba(15, 29, 46, 0.42) 0%, transparent 24%, transparent 45%, rgba(15, 29, 46, 0.88) 76%, rgba(15, 29, 46, 0.98) 100%);
    pointer-events: none;
  }

  /* Left-side vertical action rail (ergonomic for RTL Arabic thumb) */
  .reel-actions {
    position: absolute;
    left: 14px;
    bottom: calc(156px + env(safe-area-inset-bottom, 0px));
    z-index: 15;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 16px;
  }
  .reel-action-btn {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    background: none;
    border: none;
    color: #fff;
    cursor: pointer;
    padding: 0;
    font-size: 11px;
    font-weight: 700;
    text-shadow: 0 2px 6px rgba(0, 0, 0, 0.55);
  }
  .reel-action-circle {
    position: relative;
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: rgba(28, 52, 82, 0.62);
    border: 1.5px solid rgba(255, 255, 255, 0.25);
    backdrop-filter: blur(8px);
    display: grid;
    place-items: center;
    transition: transform .15s ease, background .15s ease, border-color .15s ease;
  }
  .reel-action-btn:hover .reel-action-circle {
    transform: scale(1.08);
    background: var(--navy);
    border-color: var(--yellow);
  }
  .reel-action-badge {
    position: absolute;
    top: -4px;
    right: -4px;
    background: var(--yellow);
    color: var(--navy);
    font-size: 10.5px;
    font-weight: 800;
    min-width: 20px;
    height: 20px;
    padding: 0 5px;
    border-radius: 999px;
    display: grid;
    place-items: center;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
  }

  /* Bottom content overlay */
  .reel-content {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 12;
    padding: 18px 18px calc(18px + env(safe-area-inset-bottom, 0px));
    display: flex;
    flex-direction: column;
    gap: 10px;
  }
  .reel-meta-row {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    padding-left: 62px;
  }
  .reel-cat {
    display: inline-flex;
    align-items: center;
    background: var(--yellow);
    color: var(--navy);
    font-size: 11px;
    font-weight: 800;
    padding: 3px 10px;
    border-radius: 999px;
  }
  .reel-promo-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(241, 208, 37, 0.65);
    backdrop-filter: blur(8px);
    color: #fff;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    max-width: 220px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .reel-promo-chip strong { color: var(--yellow); }
  .reel-title {
    margin: 0;
    padding-left: 62px;
    font-size: 20px;
    font-weight: 800;
    line-height: 1.42;
    color: #fff;
    text-shadow: 0 2px 10px rgba(0, 0, 0, 0.45);
  }
  .reel-excerpt {
    margin: 0;
    padding-left: 62px;
    font-size: 13px;
    line-height: 1.55;
    color: rgba(232, 244, 249, 0.9);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .reel-cta-btn {
    margin-top: 4px;
    width: 100%;
    height: 48px;
    border-radius: 14px;
    background: var(--yellow-grad);
    color: var(--navy);
    font-size: 15px;
    font-weight: 800;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    box-shadow: 0 10px 24px rgba(241, 208, 37, 0.32);
    transition: transform .15s ease, filter .15s ease;
  }
  .reel-cta-btn:hover { transform: translateY(-1px); filter: brightness(1.04); }
  .reel-swipe-hint {
    text-align: center;
    color: rgba(255, 255, 255, 0.65);
    font-size: 11px;
    line-height: 1;
    animation: reelBounce 1.8s infinite;
  }
  @keyframes reelBounce {
    0%, 100% { transform: translateY(0); }
    50% { transform: translateY(-4px); }
  }

  /* Full-screen Sponsored Banner Reel Slide */
  .reel-slide.reel-ad-slide {
    background: #102135;
  }
  .reel-ad-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: var(--yellow);
    color: var(--navy);
    font-size: 11.5px;
    font-weight: 800;
    padding: 4px 12px;
    border-radius: 999px;
    box-shadow: 0 4px 12px rgba(241, 208, 37, 0.35);
  }
  .reel-ad-discount {
    display: inline-flex;
    align-items: center;
    background: #ef4444;
    color: #fff;
    font-size: 11.5px;
    font-weight: 800;
    padding: 4px 10px;
    border-radius: 999px;
  }
  .reel-ad-price {
    font-size: 22px;
    font-weight: 800;
    color: var(--yellow);
    display: flex;
    align-items: baseline;
    gap: 10px;
    text-shadow: 0 2px 8px rgba(0, 0, 0, 0.45);
  }
  .reel-ad-price s {
    font-size: 14px;
    font-weight: 500;
    color: rgba(255, 255, 255, 0.65);
  }
  .reel-ad-actions-row {
    display: flex;
    gap: 10px;
    margin-top: 6px;
  }
  .reel-ad-actions-row .reel-cta-btn {
    flex: 1;
    margin-top: 0;
  }
  .reel-skip-btn {
    height: 48px;
    padding: 0 16px;
    border-radius: 14px;
    border: 1.5px solid rgba(255, 255, 255, 0.35);
    background: rgba(28, 52, 82, 0.72);
    backdrop-filter: blur(8px);
    color: #fff;
    font-size: 13px;
    font-weight: 800;
    cursor: pointer;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    transition: background .15s ease, border-color .15s ease;
  }
  .reel-skip-btn:hover { background: rgba(28, 52, 82, 0.95); border-color: var(--yellow); }

  /* Desktop prev/next navigation arrows */
  .reels-desktop-nav {
    display: none;
    position: absolute;
    left: calc(50% - 280px);
    top: 50%;
    transform: translateY(-50%);
    flex-direction: column;
    gap: 12px;
    z-index: 20;
  }
  @media (min-width: 720px) { .reels-desktop-nav { display: flex; } }
  .reels-desktop-nav button {
    width: 46px;
    height: 46px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.22);
    background: rgba(28, 52, 82, 0.85);
    color: var(--yellow);
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: transform .15s ease, background .15s ease;
  }
  .reels-desktop-nav button:hover { background: var(--yellow); color: var(--navy); transform: scale(1.06); }

  /* Toast */
  .reel-toast {
    position: fixed;
    top: 70px;
    left: 50%;
    transform: translateX(-50%) translateY(-12px);
    background: var(--yellow);
    color: var(--navy);
    font-size: 12.5px;
    font-weight: 800;
    padding: 8px 18px;
    border-radius: 999px;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3);
    opacity: 0;
    pointer-events: none;
    transition: opacity .22s ease, transform .22s ease;
    z-index: 100;
  }
  .reel-toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }

  /* Slide-up Comments Bottom Sheet */
  .comments-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(10, 20, 32, 0.55);
    backdrop-filter: blur(2px);
    z-index: 60;
    opacity: 0;
    pointer-events: none;
    transition: opacity .25s ease;
  }
  .comments-backdrop.open { opacity: 1; pointer-events: auto; }

  .comments-sheet {
    position: fixed;
    left: 50%;
    bottom: 0;
    width: 100%;
    max-width: 440px;
    height: 68dvh;
    background: var(--surface);
    color: var(--text);
    border-radius: 24px 24px 0 0;
    box-shadow: 0 -12px 40px rgba(0, 0, 0, 0.35);
    z-index: 70;
    display: flex;
    flex-direction: column;
    transform: translate(-50%, 100%);
    transition: transform .3s cubic-bezier(.32, .72, 0, 1);
  }
  .comments-sheet.open { transform: translate(-50%, 0); }
  .sheet-handle {
    width: 42px;
    height: 4px;
    background: var(--border);
    border-radius: 999px;
    margin: 10px auto 4px;
    flex-shrink: 0;
  }
  .sheet-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 8px 18px 12px;
    border-bottom: 1px solid var(--border);
    flex-shrink: 0;
  }
  .sheet-head h3 { margin: 0; font-size: 16px; font-weight: 800; color: var(--navy); }
  .sheet-close {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    border: 1px solid var(--border);
    background: var(--surface-2);
    color: var(--navy);
    font-size: 18px;
    line-height: 1;
    display: grid;
    place-items: center;
    cursor: pointer;
  }
  .sheet-list {
    flex: 1;
    overflow-y: auto;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    gap: 10px;
  }
  .sheet-list .comment {
    display: flex;
    gap: 10px;
    padding: 10px 12px;
    border-radius: 12px;
    background: var(--surface-2);
    border: 1px solid var(--border);
  }
  .sheet-list .avatar {
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: var(--navy);
    color: var(--yellow);
    font-size: 13px;
    font-weight: 800;
    display: grid;
    place-items: center;
    flex-shrink: 0;
  }
  .sheet-list .comment-body { flex: 1; min-width: 0; }
  .sheet-list .comment-head { display: flex; gap: 8px; align-items: baseline; margin-bottom: 3px; flex-wrap: wrap; }
  .sheet-list .comment-head b { font-size: 13px; color: var(--navy); }
  .sheet-list .comment-head span { font-size: 11px; color: var(--muted); }
  .sheet-list .comment-body p { margin: 0; font-size: 13px; color: var(--text); line-height: 1.5; }
  .sheet-list .comment-actions { display: none; }

  .sheet-form {
    padding: 10px 14px calc(12px + env(safe-area-inset-bottom, 0px));
    border-top: 1px solid var(--border);
    background: var(--surface);
    display: flex;
    flex-direction: column;
    gap: 8px;
    flex-shrink: 0;
  }
  .sheet-form-row { display: flex; gap: 6px; }
  .sheet-form input {
    font-family: inherit;
    font-size: 12.5px;
    border: 1px solid var(--border);
    background: var(--surface-2);
    color: var(--text);
    border-radius: 10px;
    padding: 8px 10px;
    outline: none;
    width: 100%;
  }
  .sheet-form input:focus { border-color: var(--navy); background: #fff; }
  .sheet-submit-row { display: flex; gap: 8px; align-items: center; }
  .sheet-spam-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: var(--surface-2);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 4px 8px;
    font-size: 12px;
    font-weight: 700;
    color: var(--navy);
    white-space: nowrap;
  }
  .sheet-spam-pill input { width: 46px; padding: 4px; text-align: center; background: #fff; }
  .sheet-send-btn {
    width: 42px;
    height: 40px;
    border-radius: 12px;
    border: none;
    background: var(--navy);
    color: var(--yellow);
    display: grid;
    place-items: center;
    cursor: pointer;
    flex-shrink: 0;
  }
  .sheet-msg { font-size: 12px; font-weight: 700; display: none; }
</style>
</head>
<body>

<div class="reels-stage">
  <div class="reels-desktop-nav" aria-label="التنقل بين المنشورات">
    <button type="button" id="reel-prev-btn" title="السابق"><i data-lucide="chevron-up"></i></button>
    <button type="button" id="reel-next-btn" title="التالي"><i data-lucide="chevron-down"></i></button>
  </div>

  <div class="reels-phone">
    <!-- Floating Top Bar -->
    <div class="reels-topbar">
      <a href="/" class="reels-back" title="العودة للرئيسية" aria-label="العودة للرئيسية">
        <i data-lucide="arrow-right"></i>
      </a>
      <div class="reels-brand-pill">
        <span class="dot"></span>
        <span>9sty</span>
        <span class="sep">|</span>
        <span>منشورات قصيرة</span>
      </div>
      <div style="width:38px;"></div>
    </div>

    <!-- Snap-Scroll Vertical Reels Feed -->
    <div class="reels-feed" id="reels-feed"></div>
  </div>
</div>

<!-- Toast Notification -->
<div class="reel-toast" id="reel-toast"></div>

<!-- Comments Bottom Sheet Drawer -->
<div class="comments-backdrop" id="comments-backdrop"></div>
<div class="comments-sheet" id="comments-sheet" role="dialog" aria-modal="true" aria-label="التعليقات">
  <div class="sheet-handle"></div>
  <div class="sheet-head">
    <h3>التعليقات (<span id="sheet-comments-count">0</span>)</h3>
    <button type="button" class="sheet-close" id="sheet-close-btn" aria-label="إغلاق">×</button>
  </div>
  <div class="sheet-list" id="sheet-comments-list">
    <div style="text-align:center;color:var(--muted);padding:30px;font-size:13px;">جارٍ تحميل التعليقات...</div>
  </div>
  <form class="sheet-form" id="sheet-comment-form">
    <input type="hidden" name="post_id" id="sheet-post-id" value="">
    <input type="hidden" name="spam_time" id="sheet-spam-time" value="<?= (int) $spamTime ?>">
    <input type="hidden" name="spam_hash" id="sheet-spam-hash" value="<?= htmlspecialchars($spamHash) ?>">
    <div class="sheet-form-row">
      <input type="text" name="name" placeholder="اسمك" required maxlength="100">
      <input type="email" name="email" placeholder="بريدك الإلكتروني" required>
    </div>
    <div class="sheet-submit-row">
      <input type="text" name="comment" placeholder="اكتب تعليقك..." required style="flex:1;">
      <label class="sheet-spam-pill" title="تحقق سريع">
        <span id="sheet-spam-q"><?= $num1 ?> + <?= $num2 ?> =</span>
        <input type="number" name="spam_answer" required placeholder="?">
      </label>
      <button type="submit" class="sheet-send-btn" title="إرسال التعليق">
        <i data-lucide="send"></i>
      </button>
    </div>
    <div class="sheet-msg" id="sheet-form-msg"></div>
  </form>
</div>

<script>
(function () {
  var feed = document.getElementById('reels-feed');
  var toast = document.getElementById('reel-toast');
  var initialItems = <?= json_encode($initialItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  var loadedIds = [];
  var trackedIds = {};
  var isLoadingMore = false;
  var hasMore = true;
  var jbProducts = [];
  var activeCommentPostId = 0;
  var contentSlidesCount = 0;
  var adSlideCursor = 0;
  var AD_EVERY_N_SLIDES = 4;

  function esc(v) {
    return String(v == null ? '' : v)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function showToast(msg) {
    toast.textContent = msg;
    toast.classList.add('show');
    setTimeout(function () { toast.classList.remove('show'); }, 2000);
  }

  function refreshIcons() {
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  }

  function buildPromoTrackUrl(productId, postId, placement) {
    var payload = JSON.stringify({
      p: productId,
      art: postId || '',
      pl: placement || 'short_reel',
      u: window.location.pathname || '/'
    });
    var encoded = btoa(unescape(encodeURIComponent(payload)))
      .replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
    return '/go/JBpid' + encoded;
  }

  function applyPromoChips() {
    if (!jbProducts.length) return;
    document.querySelectorAll('.reel-promo-slot:not(.filled)').forEach(function (el, idx) {
      var p = jbProducts[idx % jbProducts.length];
      var postId = el.getAttribute('data-post-id') || '';
      var priceTxt = p.price ? (' — <strong>' + esc(p.price) + ' DH</strong>') : '';
      el.innerHTML = '<a class="reel-promo-chip" href="' + buildPromoTrackUrl(p.id, postId, 'short_reel') + '" target="_blank" rel="nofollow sponsored">عرض مميز: ' + esc(p.name) + priceTxt + '</a>';
      el.classList.add('filled');
    });
  }

  function createAdSlide(product) {
    var sec = document.createElement('section');
    sec.className = 'reel-slide reel-ad-slide';
    sec.setAttribute('data-is-ad', '1');

    var price = parseFloat(product.price);
    var oldPrice = parseFloat(product.promo_price);
    var pct = (price > 0 && oldPrice > price) ? Math.round(((oldPrice - price) / oldPrice) * 100) : 0;
    var discHtml = pct > 0 ? '<span class="reel-ad-discount">تخفيض -' + pct + '%</span>' : '';
    var priceHtml = product.price
      ? '<div class="reel-ad-price">' + esc(product.price) + ' MAD' + (product.promo_price ? '<s>' + esc(product.promo_price) + ' MAD</s>' : '') + '</div>'
      : '';
    var trackHref = buildPromoTrackUrl(product.id, '', 'short_reel_slide');
    var ctaText = (price > 0) ? 'اطلب الآن ←' : 'اكتشف العرض ←';
    var badgeLabel = product.tag || 'إعلان • عرض مميز';

    sec.innerHTML =
      '<img class="reel-bg" src="' + esc(product.image) + '" alt="' + esc(product.name) + '" loading="lazy" onerror="this.onerror=null;this.src=\'<?= FALLBACK_IMAGE ?>\';">' +
      '<div class="reel-gradient"></div>' +
      '<div class="reel-content">' +
        '<div class="reel-meta-row" style="padding-left:0;">' +
          '<span class="reel-ad-badge">★ ' + esc(badgeLabel) + '</span>' +
          discHtml +
        '</div>' +
        '<h2 class="reel-title" style="padding-left:0;">' + esc(product.name) + '</h2>' +
        priceHtml +
        '<div class="reel-ad-actions-row">' +
          '<a class="reel-cta-btn" href="' + trackHref + '" target="_blank" rel="nofollow sponsored">' + ctaText + '</a>' +
          '<button type="button" class="reel-skip-btn" data-action="skip-ad">تخطي ↓</button>' +
        '</div>' +
        '<div class="reel-swipe-hint">⌃</div>' +
      '</div>';

    var skipBtn = sec.querySelector('[data-action="skip-ad"]');
    if (skipBtn) {
      skipBtn.addEventListener('click', function () {
        feed.scrollBy({ top: feed.clientHeight, behavior: 'smooth' });
      });
    }
    return sec;
  }

  function injectPendingAdSlides() {
    if (!jbProducts.length) return;
    var contentSlides = feed.querySelectorAll('.reel-slide[data-post-id]');
    contentSlides.forEach(function (slide, idx) {
      var pos = idx + 1;
      if (pos % AD_EVERY_N_SLIDES === 0 && !slide.getAttribute('data-ad-after')) {
        slide.setAttribute('data-ad-after', '1');
        var prod = jbProducts[adSlideCursor % jbProducts.length];
        adSlideCursor++;
        var adNode = createAdSlide(prod);
        slide.parentNode.insertBefore(adNode, slide.nextSibling);
      }
    });
  }

  function getInterestCatsParam() {
    try {
      var map = JSON.parse(localStorage.getItem('9sty_reels_interests') || '{}') || {};
      var entries = Object.keys(map).filter(function (k) { return Number(k) > 0; });
      entries.sort(function (a, b) { return (map[b] || 0) - (map[a] || 0); });
      return entries.slice(0, 5).join(',');
    } catch (e) {
      return '';
    }
  }

  function recordCategoryInterest(catId) {
    if (!catId || Number(catId) <= 0) return;
    try {
      var map = JSON.parse(localStorage.getItem('9sty_reels_interests') || '{}') || {};
      map[String(catId)] = (Number(map[String(catId)]) || 0) + 1;
      localStorage.setItem('9sty_reels_interests', JSON.stringify(map));
    } catch (e) {}
  }

  function resolveShareData(item) {
    var shortCode = item.short_code || '';
    var baseUrl = item.base_short_url || (window.location.origin + '/' + item.slug);
    var siCode = item.si_code || '';
    if (shortCode) {
      try {
        var key = '9sty_si_' + shortCode;
        var saved = localStorage.getItem(key);
        if (saved && /^[A-Za-z0-9]{5,16}$/.test(saved)) {
          siCode = saved;
        } else if (siCode) {
          localStorage.setItem(key, siCode);
        }
      } catch (e) {}
    }
    var fullUrl = baseUrl;
    if (siCode) {
      fullUrl += (fullUrl.indexOf('?') !== -1 ? '&' : '?') + 'si=' + encodeURIComponent(siCode);
    }
    return { shortCode: shortCode, siCode: siCode, url: fullUrl };
  }

  function trackReelShare(item, shareInfo, platform) {
    var payload = JSON.stringify({
      post_id: item.id,
      short_code: shareInfo.shortCode,
      si_code: shareInfo.siCode,
      platform: platform || 'share'
    });
    if (navigator.sendBeacon) {
      navigator.sendBeacon('/share-api.php', new Blob([payload], { type: 'application/json' }));
    } else if (window.fetch) {
      fetch('/share-api.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
        keepalive: true
      }).catch(function () {});
    }
  }

  function createSlide(item) {
    if (loadedIds.indexOf(item.id) !== -1) return null;
    loadedIds.push(item.id);
    var shareInfo = resolveShareData(item);

    var sec = document.createElement('section');
    sec.className = 'reel-slide';
    sec.setAttribute('data-post-id', String(item.id));
    sec.setAttribute('data-category-id', String(item.category_id || 0));
    sec.setAttribute('data-slug', item.slug);
    sec.setAttribute('data-short-url', shareInfo.url);
    sec.setAttribute('data-title', item.title);
    sec.setAttribute('data-comments-count', String(item.comments_count || 0));

    sec.innerHTML =
      '<img class="reel-bg" src="' + esc(item.image) + '" alt="' + esc(item.title) + '" loading="lazy" onerror="this.onerror=null;this.src=\'<?= FALLBACK_IMAGE ?>\';">' +
      '<div class="reel-gradient"></div>' +
      '<div class="reel-actions">' +
        '<button type="button" class="reel-action-btn" data-action="comment">' +
          '<span class="reel-action-circle"><i data-lucide="message-circle"></i><span class="reel-action-badge" id="reel-cmt-cnt-' + item.id + '">' + Number(item.comments_count || 0) + '</span></span>' +
          '<span>تعليق</span>' +
        '</button>' +
        '<button type="button" class="reel-action-btn" data-action="share">' +
          '<span class="reel-action-circle"><i data-lucide="share-2"></i></span>' +
          '<span>مشاركة</span>' +
        '</button>' +
        '<button type="button" class="reel-action-btn" data-action="copy">' +
          '<span class="reel-action-circle"><i data-lucide="link-2"></i></span>' +
          '<span>نسخ</span>' +
        '</button>' +
      '</div>' +
      '<div class="reel-content">' +
        '<div class="reel-meta-row">' +
          '<span class="reel-cat">' + esc(item.category_name || 'أخبار المغرب') + '</span>' +
          '<span class="reel-promo-slot" data-post-id="' + item.id + '"></span>' +
        '</div>' +
        '<h2 class="reel-title">' + esc(item.title) + '</h2>' +
        (item.excerpt ? '<p class="reel-excerpt">' + esc(item.excerpt) + '</p>' : '') +
        '<a class="reel-cta-btn" href="' + esc(item.article_url || '/') + '">' + esc(item.cta_label || 'اقرأ المقال الكامل ←') + '</a>' +
        '<div class="reel-swipe-hint">⌃</div>' +
      '</div>';

    // Action button listeners
    sec.querySelector('[data-action="comment"]').addEventListener('click', function () {
      openCommentsSheet(item.id, Number(sec.getAttribute('data-comments-count') || 0));
    });
    sec.querySelector('[data-action="share"]').addEventListener('click', function () {
      trackReelShare(item, shareInfo, 'share');
      if (navigator.share) {
        navigator.share({ title: item.title, url: shareInfo.url }).catch(function () {});
      } else {
        window.open('https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(shareInfo.url), '_blank', 'noopener');
      }
    });
    sec.querySelector('[data-action="copy"]').addEventListener('click', function () {
      trackReelShare(item, shareInfo, 'copy');
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(shareInfo.url).then(function () { showToast('تم نسخ الرابط مع كود التتبع!'); });
      } else {
        var inp = document.createElement('input');
        inp.value = shareInfo.url;
        document.body.appendChild(inp);
        inp.select();
        document.execCommand('copy');
        document.body.removeChild(inp);
        showToast('تم نسخ الرابط مع كود التتبع!');
      }
    });

    return sec;
  }

  // Observe active slide for URL sync, interest tracking, visit tracking & infinite scroll prefetch
  var slideObserver = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (!entry.isIntersecting || entry.intersectionRatio < 0.6) return;
      var slide = entry.target;
      var postId = Number(slide.getAttribute('data-post-id'));
      var catId = Number(slide.getAttribute('data-category-id') || 0);
      var slug = slide.getAttribute('data-slug');
      var title = slide.getAttribute('data-title');

      if (slug && window.location.pathname !== '/' + slug) {
        try { history.replaceState({ postId: postId }, title, '/' + slug); } catch (e) {}
      }
      if (title) document.title = title + ' — 9sty';

      if (postId && !trackedIds[postId]) {
        trackedIds[postId] = true;
        recordCategoryInterest(catId);
        if (postId !== Number(initialItems[0].id)) {
          fetch('/shorts-api.php?action=track&id=' + postId).catch(function () {});
        }
      }

      // Prefetch more news/shorts when 2 slides from bottom
      var allSlides = feed.querySelectorAll('.reel-slide');
      var idx = Array.prototype.indexOf.call(allSlides, slide);
      if (hasMore && !isLoadingMore && idx >= allSlides.length - 2) {
        loadMoreReels();
      }
    });
  }, { root: feed, threshold: 0.6 });

  function appendItems(items) {
    items.forEach(function (item) {
      var node = createSlide(item);
      if (node) {
        contentSlidesCount++;
        feed.appendChild(node);
        slideObserver.observe(node);
        if (jbProducts.length && contentSlidesCount % AD_EVERY_N_SLIDES === 0) {
          node.setAttribute('data-ad-after', '1');
          var prod = jbProducts[adSlideCursor % jbProducts.length];
          adSlideCursor++;
          feed.appendChild(createAdSlide(prod));
        }
      }
    });
    applyPromoChips();
    refreshIcons();
  }

  function loadMoreReels() {
    isLoadingMore = true;
    var interests = getInterestCatsParam();
    var url = '/shorts-api.php?action=list&limit=6&exclude=' + encodeURIComponent(loadedIds.join(',')) + (interests ? '&interests=' + encodeURIComponent(interests) : '');
    fetch(url)
      .then(function (r) { return r.json(); })
      .then(function (d) {
        isLoadingMore = false;
        if (!d.success || !d.items || !d.items.length) {
          hasMore = false;
          return;
        }
        hasMore = Boolean(d.has_more);
        appendItems(d.items);
      })
      .catch(function () { isLoadingMore = false; });
  }

  // Initial render
  recordCategoryInterest(initialItems[0].category_id);
  appendItems(initialItems);
  trackedIds[initialItems[0].id] = true;

  // Fetch promo products for compact sponsor chips AND full-screen banner slides inside Reels
  fetch('/banners-api.php')
    .then(function (r) { return r.json(); })
    .then(function (products) {
      if (Array.isArray(products) && products.length) {
        products.sort(function () { return Math.random() - 0.5; });
        jbProducts = products;
        applyPromoChips();
        injectPendingAdSlides();
      }
    })
    .catch(function () {});

  // Desktop prev/next arrow buttons
  var prevBtn = document.getElementById('reel-prev-btn');
  var nextBtn = document.getElementById('reel-next-btn');
  if (prevBtn) prevBtn.addEventListener('click', function () { feed.scrollBy({ top: -feed.clientHeight, behavior: 'smooth' }); });
  if (nextBtn) nextBtn.addEventListener('click', function () { feed.scrollBy({ top: feed.clientHeight, behavior: 'smooth' }); });

  // ---------- Comments Bottom Sheet ----------
  var backdrop = document.getElementById('comments-backdrop');
  var sheet = document.getElementById('comments-sheet');
  var closeBtn = document.getElementById('sheet-close-btn');
  var listBox = document.getElementById('sheet-comments-list');
  var countEl = document.getElementById('sheet-comments-count');
  var form = document.getElementById('sheet-comment-form');
  var postIdInput = document.getElementById('sheet-post-id');
  var msgBox = document.getElementById('sheet-form-msg');

  function openCommentsSheet(postId, count) {
    activeCommentPostId = postId;
    postIdInput.value = String(postId);
    countEl.textContent = String(count);
    msgBox.style.display = 'none';
    listBox.innerHTML = '<div style="text-align:center;color:var(--muted);padding:30px;font-size:13px;">جارٍ تحميل التعليقات...</div>';
    backdrop.classList.add('open');
    sheet.classList.add('open');

    fetch('/comment-api.php?action=load_more&post_id=' + encodeURIComponent(postId) + '&offset=0')
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.success && d.html && d.html.trim() !== '') {
          listBox.innerHTML = d.html;
        } else {
          listBox.innerHTML = '<div style="text-align:center;color:var(--muted);padding:36px 16px;font-size:13.5px;">لا توجد تعليقات بعد. كن أول من يعلّق!</div>';
        }
      })
      .catch(function () {
        listBox.innerHTML = '<div style="text-align:center;color:#ef4444;padding:30px;font-size:13px;">تعذّر تحميل التعليقات.</div>';
      });
  }

  function closeCommentsSheet() {
    backdrop.classList.remove('open');
    sheet.classList.remove('open');
  }
  backdrop.addEventListener('click', closeCommentsSheet);
  closeBtn.addEventListener('click', closeCommentsSheet);

  function refreshSpamChallenge() {
    fetch('/shorts-api.php?action=spam_challenge')
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.success) {
          document.getElementById('sheet-spam-q').textContent = d.question.replace('?', '');
          document.getElementById('sheet-spam-time').value = d.spam_time;
          document.getElementById('sheet-spam-hash').value = d.spam_hash;
        }
      }).catch(function () {});
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var fd = new FormData(form);
    msgBox.style.display = 'none';
    fetch('/comment-api.php', { method: 'POST', body: fd })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        msgBox.style.display = 'block';
        if (d.success) {
          msgBox.style.color = '#059669';
          msgBox.textContent = d.message || 'تم نشر تعليقك بنجاح!';
          form.comment.value = '';
          form.spam_answer.value = '';
          // Update counters live
          var newCnt = Number(countEl.textContent || 0) + 1;
          countEl.textContent = String(newCnt);
          var badge = document.getElementById('reel-cmt-cnt-' + activeCommentPostId);
          if (badge) badge.textContent = String(newCnt);
          var slide = feed.querySelector('.reel-slide[data-post-id="' + activeCommentPostId + '"]');
          if (slide) slide.setAttribute('data-comments-count', String(newCnt));
          // Reload comments list & refresh spam challenge
          openCommentsSheet(activeCommentPostId, newCnt);
          refreshSpamChallenge();
        } else {
          msgBox.style.color = '#ef4444';
          msgBox.textContent = d.message || 'تعذّر إرسال التعليق.';
        }
      })
      .catch(function () {
        msgBox.style.display = 'block';
        msgBox.style.color = '#ef4444';
        msgBox.textContent = 'خطأ في الاتصال بالخادم.';
      });
  });

  window.addEventListener('load', refreshIcons);
})();
</script>
</body>
</html>
