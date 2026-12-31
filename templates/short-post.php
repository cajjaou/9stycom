<?php
/**
 * templates/short-post.php — Infinite Reels Viewer for Short Posts, Articles & YouTube Shorts.
 * Features:
 *  - Bright, uncropped image framing (ambient blurred backdrop + sharp centered media)
 *  - True infinite looping scroll prioritized by topic keywords + cookies + random shuffle
 *  - Full-screen sponsored banner slide every 3 scrolled items (with Skip button & placement tracking)
 *  - YouTube Shorts playback when metas.youtube_url is configured
 *  - Slide-up Comments Bottom Sheet + full `si` share/copy tracking
 */

require_once __DIR__ . '/../seo-helper.php';

if (!function_exists('bot_guard_is_human') || bot_guard_is_human()) {
    try {
        $pdo->prepare("UPDATE news_posts SET views = views + 1 WHERE id = ?")->execute([$article['id']]);
    } catch (Throwable $e) {
    }
}

$siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');

// Resolve active AdSense configuration so Reels monetize with Google AdSense
$reelAds = function_exists('get_adsense_ads') ? get_adsense_ads() : [];
$reelAdClient = 'ca-pub-6640038478463387';
$reelAdSlot = '';
$reelAdFormat = 'auto';
foreach (['article_middle', 'article_top', 'home_top', 'sidebar_top'] as $prefSlot) {
    if (!empty($reelAds[$prefSlot]['ad_client']) && !empty($reelAds[$prefSlot]['ad_slot'])) {
        $reelAdClient = (string) $reelAds[$prefSlot]['ad_client'];
        $reelAdSlot = (string) $reelAds[$prefSlot]['ad_slot'];
        $reelAdFormat = (string) ($reelAds[$prefSlot]['ad_format'] ?: 'auto');
        break;
    }
}
if ($reelAdSlot === '' && !empty($reelAds)) {
    $firstAd = reset($reelAds);
    if (!empty($firstAd['ad_client'])) {
        $reelAdClient = (string) $firstAd['ad_client'];
    }
    if (!empty($firstAd['ad_slot'])) {
        $reelAdSlot = (string) $firstAd['ad_slot'];
    }
}

function reel_tpl_youtube_id(string $url): string
{
    if (preg_match('/(?:youtube\.com\/(?:shorts\/|embed\/|watch\?.*?v=)|youtu\.be\/)([A-Za-z0-9_-]{11})/i', trim($url), $m)) {
        return $m[1];
    }
    return '';
}

function reel_tpl_target_article(PDO $pdo, array $post, array $metas, string $siteUrl): string
{
    $explicit = trim((string) ($metas['target_url'] ?? ''));
    if ($explicit !== '' && preg_match('#^(https?://|/)#i', $explicit)) {
        return $explicit;
    }
    $isShort = (($post['post_type'] ?? 'article') === 'post');
    if (!$isShort && !empty($post['slug'])) {
        return '/' . $post['slug'];
    }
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

$siChars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
$makeSi = function () use ($siChars): string {
    $out = '';
    for ($i = 0; $i < 7; $i++) {
        $out .= $siChars[random_int(0, 61)];
    }
    return $out;
};

// Initial post item
$cntStmt = $pdo->prepare("SELECT COUNT(*) FROM news_comments WHERE post_id = ? AND (status != 'hidden' OR status IS NULL)");
$cntStmt->execute([(int) $article['id']]);
$initialCommentsCount = (int) $cntStmt->fetchColumn();

$initMetas = json_decode((string) ($article['metas'] ?? '{}'), true);
if (!is_array($initMetas)) {
    $initMetas = [];
}
$initExcerpt = trim((string) ($article['excerpt'] ?? ''));
if ($initExcerpt === '') {
    $initExcerpt = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($article['content'] ?? ''))) ?? ''), 0, 140, 'UTF-8');
}
$initShortCode = (string) ($article['short_code'] ?? '');
$initBaseShort = $initShortCode !== '' ? ($siteUrl . '/s/' . $initShortCode) : ($siteUrl . '/' . $article['slug']);
$initSi = $makeSi();

$initialItems = [[
    'id'             => (int) $article['id'],
    'slug'           => (string) $article['slug'],
    'short_code'     => $initShortCode,
    'base_short_url' => $initBaseShort,
    'si_code'        => $initSi,
    'short_url'      => $initBaseShort . (str_contains($initBaseShort, '?') ? '&' : '?') . 'si=' . $initSi,
    'post_type'      => (($article['post_type'] ?? 'article') === 'post') ? 'post' : 'article',
    'title'          => (string) $article['title'],
    'excerpt'        => $initExcerpt,
    'image'          => post_thumb($article['image'] ?? ''),
    'youtube_id'     => reel_tpl_youtube_id((string) ($initMetas['youtube_url'] ?? '')),
    'category_id'    => (int) ($article['category_id'] ?? 0),
    'category_name'  => (string) ($article['category_name'] ?? 'أخبار المغرب'),
    'category_color' => category_color((int) ($article['category_id'] ?? 0)),
    'comments_count' => $initialCommentsCount,
    'article_url'    => reel_tpl_target_article($pdo, $article, $initMetas, $siteUrl),
    'cta_label'      => 'اقرأ المقال الكامل ←',
    'created_ago'    => time_ago($article['created_at']),
]];

// Preload 5 related/shuffled items immediately (same category + cookie interests + random!)
$initialCatId = (int) ($article['category_id'] ?? 0);
$nextStmt = $pdo->prepare("
    SELECT p.id, p.slug, p.short_code, p.title, p.excerpt, p.content, p.metas, p.image,
           p.category_id, p.post_type, p.views, p.created_at, c.name AS category_name,
           (SELECT COUNT(*) FROM news_comments nc WHERE nc.post_id = p.id AND (nc.status != 'hidden' OR nc.status IS NULL)) AS comments_count
    FROM news_posts p
    LEFT JOIN news_categories c ON c.id = p.category_id
    WHERE p.status = 'published' AND p.deleted_at IS NULL
      AND p.id != ?
    ORDER BY (CASE WHEN p.category_id = ? THEN 1 ELSE 0 END) DESC, RAND()
    LIMIT 5
");
$nextStmt->execute([(int) $article['id'], $initialCatId]);
foreach ($nextStmt->fetchAll() as $r) {
    $mArr = json_decode((string) ($r['metas'] ?? '{}'), true);
    if (!is_array($mArr)) {
        $mArr = [];
    }
    $ex = trim((string) ($r['excerpt'] ?? ''));
    if ($ex === '') {
        $ex = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($r['content'] ?? ''))) ?? ''), 0, 140, 'UTF-8');
    }
    $sc = (string) ($r['short_code'] ?? '');
    $baseShort = $sc !== '' ? ($siteUrl . '/s/' . $sc) : ($siteUrl . '/' . $r['slug']);
    $siCode = $makeSi();
    $isShortRow = (($r['post_type'] ?? 'article') === 'post');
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
        'youtube_id'     => reel_tpl_youtube_id((string) ($mArr['youtube_url'] ?? '')),
        'category_id'    => (int) ($r['category_id'] ?? 0),
        'category_name'  => (string) ($r['category_name'] ?? 'أخبار المغرب'),
        'category_color' => category_color((int) ($r['category_id'] ?? 0)),
        'comments_count' => (int) ($r['comments_count'] ?? 0),
        'article_url'    => reel_tpl_target_article($pdo, $r, $mArr, $siteUrl),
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
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=<?= htmlspecialchars($reelAdClient) ?>" crossorigin="anonymous"></script>
<?= render_tracking_codes() ?>
<style>
  :root {
    --navy: #1c3452;
    --navy-dark: #0f1d2e;
    --yellow: #f1d025;
    --yellow-grad: linear-gradient(135deg, #f7e46a 0%, #f1d025 55%, #d4b01e 100%);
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
    background: #13253a;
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

  /* Top Bar */
  .reels-topbar {
    position: absolute;
    top: 0; left: 0; right: 0;
    z-index: 25;
    padding: calc(12px + env(safe-area-inset-top, 0px)) 14px 12px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: linear-gradient(180deg, rgba(15, 29, 46, 0.58) 0%, transparent 100%);
    pointer-events: none;
  }
  .reels-topbar > * { pointer-events: auto; }
  .reels-back {
    width: 38px; height: 38px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.3);
    background: rgba(28, 52, 82, 0.65);
    backdrop-filter: blur(8px);
    color: #fff;
    display: grid; place-items: center;
    cursor: pointer;
  }
  .reels-brand-pill {
    display: inline-flex; align-items: center; gap: 7px;
    background: rgba(255, 255, 255, 0.94);
    color: var(--navy);
    padding: 5px 13px;
    border-radius: 999px;
    font-size: 12.5px; font-weight: 800;
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.22);
  }
  .reels-brand-pill .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--yellow); box-shadow: 0 0 0 2px var(--navy); }
  .reels-brand-pill .sep { opacity: 0.35; }

  /* Snap-Scroll Vertical Feed */
  .reels-feed {
    width: 100%; height: 100%;
    overflow-y: scroll;
    scroll-snap-type: y mandatory;
    scroll-behavior: smooth;
    scrollbar-width: none;
  }
  .reels-feed::-webkit-scrollbar { display: none; }

  .reel-slide {
    position: relative;
    width: 100%; height: 100%;
    scroll-snap-align: start;
    scroll-snap-stop: always;
    overflow: hidden;
    background: #14273d;
  }

  /* Smart Bright Media Framing: ambient blurred background + crisp uncropped foreground photo */
  .reel-bg-blur {
    position: absolute;
    inset: -12px;
    width: calc(100% + 24px);
    height: calc(100% + 24px);
    object-fit: cover;
    filter: blur(22px) brightness(0.72) saturate(1.1);
    pointer-events: none;
  }
  .reel-media-wrap {
    position: absolute;
    top: 56px;
    left: 0;
    right: 0;
    bottom: 205px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 8px 12px;
    z-index: 2;
  }
  .reel-media-img {
    max-width: 100%;
    max-height: 100%;
    width: auto;
    height: auto;
    object-fit: contain;
    border-radius: 14px;
    box-shadow: 0 10px 28px rgba(0, 0, 0, 0.32);
    background: rgba(255, 255, 255, 0.04);
  }
  .reel-yt-frame {
    width: 100%;
    height: 100%;
    max-height: 560px;
    border: none;
    border-radius: 16px;
    background: #000;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.45);
  }

  /* Lighter, shorter bottom gradient so photos stay vibrant */
  .reel-gradient {
    position: absolute;
    left: 0; right: 0; bottom: 0;
    height: 46%;
    background: linear-gradient(180deg, transparent 0%, rgba(15, 29, 46, 0.72) 48%, rgba(15, 29, 46, 0.96) 100%);
    pointer-events: none;
    z-index: 5;
  }

  /* Action Rail (left edge for RTL thumb ergonomics) */
  .reel-actions {
    position: absolute;
    left: 12px;
    bottom: calc(158px + env(safe-area-inset-bottom, 0px));
    z-index: 15;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 14px;
  }
  .reel-action-btn {
    display: flex; flex-direction: column; align-items: center; gap: 3px;
    background: none; border: none; color: #fff; cursor: pointer; padding: 0;
    font-size: 11px; font-weight: 700;
    text-shadow: 0 2px 6px rgba(0, 0, 0, 0.65);
  }
  .reel-action-circle {
    position: relative;
    width: 46px; height: 46px;
    border-radius: 50%;
    background: rgba(28, 52, 82, 0.75);
    border: 1.5px solid rgba(255, 255, 255, 0.28);
    backdrop-filter: blur(8px);
    display: grid; place-items: center;
    transition: transform .15s ease, background .15s ease, border-color .15s ease;
  }
  .reel-action-btn:hover .reel-action-circle { transform: scale(1.08); background: var(--navy); border-color: var(--yellow); }
  .reel-action-badge {
    position: absolute; top: -4px; right: -4px;
    background: var(--yellow); color: var(--navy);
    font-size: 10.5px; font-weight: 800;
    min-width: 20px; height: 20px; padding: 0 5px;
    border-radius: 999px; display: grid; place-items: center;
  }

  /* Bottom Content Overlay */
  .reel-content {
    position: absolute;
    left: 0; right: 0; bottom: 0;
    z-index: 12;
    padding: 14px 16px calc(16px + env(safe-area-inset-bottom, 0px));
    display: flex; flex-direction: column; gap: 8px;
  }
  .reel-meta-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; padding-left: 58px; }
  .reel-cat { display: inline-flex; align-items: center; background: var(--yellow); color: var(--navy); font-size: 11px; font-weight: 800; padding: 3px 10px; border-radius: 999px; }
  .reel-promo-chip {
    display: inline-flex; align-items: center; gap: 5px;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(241, 208, 37, 0.72);
    backdrop-filter: blur(8px);
    color: #fff; padding: 3px 10px; border-radius: 999px;
    font-size: 11px; font-weight: 700;
    max-width: 215px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
  }
  .reel-promo-chip strong { color: var(--yellow); }
  .reel-title {
    margin: 0; padding-left: 58px;
    font-size: 18px; font-weight: 800; line-height: 1.42; color: #fff;
    text-shadow: 0 2px 8px rgba(0, 0, 0, 0.5);
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }
  .reel-excerpt {
    margin: 0; padding-left: 58px;
    font-size: 12.5px; line-height: 1.5; color: rgba(240, 247, 250, 0.92);
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }
  .reel-cta-btn {
    margin-top: 4px; width: 100%; height: 46px;
    border-radius: 13px; background: var(--yellow-grad); color: var(--navy);
    font-size: 14.5px; font-weight: 800;
    display: flex; align-items: center; justify-content: center; gap: 8px;
    box-shadow: 0 8px 20px rgba(241, 208, 37, 0.32);
  }
  .reel-swipe-hint { text-align: center; color: rgba(255, 255, 255, 0.65); font-size: 11px; line-height: 1; animation: reelBounce 1.8s infinite; }
  @keyframes reelBounce { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-4px); } }

  /* Full-screen AdSense Reel Slide */
  .reel-slide.reel-adsense-slide {
    background: #102135;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 72px 16px 88px;
  }
  .reel-adsense-box {
    width: 100%;
    max-width: 390px;
    min-height: 280px;
    background: rgba(255, 255, 255, 0.96);
    border-radius: 16px;
    padding: 12px;
    text-align: center;
    box-shadow: 0 16px 40px rgba(0, 0, 0, 0.35);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
  }
  .reel-adsense-label {
    font-size: 11px;
    font-weight: 800;
    color: #556b86;
    margin-bottom: 8px;
    letter-spacing: 0.5px;
  }

  /* Full-screen Sponsored Banner Slide */
  .reel-slide.reel-ad-slide { background: #13253a; }
  .reel-ad-badge { display: inline-flex; align-items: center; gap: 5px; background: var(--yellow); color: var(--navy); font-size: 11.5px; font-weight: 800; padding: 4px 12px; border-radius: 999px; }
  .reel-ad-discount { display: inline-flex; align-items: center; background: #ef4444; color: #fff; font-size: 11.5px; font-weight: 800; padding: 4px 10px; border-radius: 999px; }
  .reel-ad-price { font-size: 22px; font-weight: 800; color: var(--yellow); display: flex; align-items: baseline; gap: 10px; }
  .reel-ad-price s { font-size: 14px; font-weight: 500; color: rgba(255, 255, 255, 0.7); }
  .reel-ad-actions-row { display: flex; gap: 10px; margin-top: 4px; }
  .reel-ad-actions-row .reel-cta-btn { flex: 1; margin-top: 0; }
  .reel-skip-btn {
    height: 46px; padding: 0 16px; border-radius: 13px;
    border: 1.5px solid rgba(255, 255, 255, 0.4);
    background: rgba(28, 52, 82, 0.75); backdrop-filter: blur(8px);
    color: #fff; font-size: 13px; font-weight: 800; cursor: pointer; white-space: nowrap;
  }

  /* Desktop prev/next arrows */
  .reels-desktop-nav {
    display: none; position: absolute; left: calc(50% - 280px); top: 50%;
    transform: translateY(-50%); flex-direction: column; gap: 12px; z-index: 20;
  }
  @media (min-width: 720px) { .reels-desktop-nav { display: flex; } }
  .reels-desktop-nav button {
    width: 46px; height: 46px; border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.22);
    background: rgba(28, 52, 82, 0.85); color: var(--yellow);
    display: grid; place-items: center; cursor: pointer;
  }
  .reels-desktop-nav button:hover { background: var(--yellow); color: var(--navy); }

  /* Toast */
  .reel-toast {
    position: fixed; top: 68px; left: 50%; transform: translateX(-50%) translateY(-10px);
    background: var(--yellow); color: var(--navy); font-size: 12.5px; font-weight: 800;
    padding: 8px 18px; border-radius: 999px; box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3);
    opacity: 0; pointer-events: none; transition: all .22s ease; z-index: 100;
  }
  .reel-toast.show { opacity: 1; transform: translateX(-50%) translateY(0); }

  /* Comments Bottom Sheet */
  .comments-backdrop {
    position: fixed; inset: 0; background: rgba(10, 20, 32, 0.52); backdrop-filter: blur(2px);
    z-index: 60; opacity: 0; pointer-events: none; transition: opacity .25s ease;
  }
  .comments-backdrop.open { opacity: 1; pointer-events: auto; }
  .comments-sheet {
    position: fixed; left: 50%; bottom: 0; width: 100%; max-width: 440px; height: 68dvh;
    background: var(--surface); color: var(--text); border-radius: 24px 24px 0 0;
    box-shadow: 0 -12px 40px rgba(0, 0, 0, 0.35); z-index: 70;
    display: flex; flex-direction: column;
    transform: translate(-50%, 100%); transition: transform .3s cubic-bezier(.32, .72, 0, 1);
  }
  .comments-sheet.open { transform: translate(-50%, 0); }
  .sheet-handle { width: 42px; height: 4px; background: var(--border); border-radius: 999px; margin: 10px auto 4px; flex-shrink: 0; }
  .sheet-head { display: flex; align-items: center; justify-content: space-between; padding: 8px 18px 12px; border-bottom: 1px solid var(--border); flex-shrink: 0; }
  .sheet-head h3 { margin: 0; font-size: 16px; font-weight: 800; color: var(--navy); }
  .sheet-close { width: 32px; height: 32px; border-radius: 50%; border: 1px solid var(--border); background: var(--surface-2); color: var(--navy); font-size: 18px; display: grid; place-items: center; cursor: pointer; }
  .sheet-list { flex: 1; overflow-y: auto; padding: 14px 16px; display: flex; flex-direction: column; gap: 10px; }
  .sheet-list .comment { display: flex; gap: 10px; padding: 10px 12px; border-radius: 12px; background: var(--surface-2); border: 1px solid var(--border); }
  .sheet-list .avatar { width: 34px; height: 34px; border-radius: 50%; background: var(--navy); color: var(--yellow); font-size: 13px; font-weight: 800; display: grid; place-items: center; flex-shrink: 0; }
  .sheet-list .comment-body { flex: 1; min-width: 0; }
  .sheet-list .comment-head { display: flex; gap: 8px; align-items: baseline; margin-bottom: 3px; flex-wrap: wrap; }
  .sheet-list .comment-head b { font-size: 13px; color: var(--navy); }
  .sheet-list .comment-head span { font-size: 11px; color: var(--muted); }
  .sheet-list .comment-body p { margin: 0; font-size: 13px; color: var(--text); line-height: 1.5; }
  .sheet-list .comment-actions { display: none; }
  .sheet-form { padding: 10px 14px calc(12px + env(safe-area-inset-bottom, 0px)); border-top: 1px solid var(--border); background: var(--surface); display: flex; flex-direction: column; gap: 8px; flex-shrink: 0; }
  .sheet-form-row { display: flex; gap: 6px; }
  .sheet-form input { font-family: inherit; font-size: 12.5px; border: 1px solid var(--border); background: var(--surface-2); color: var(--text); border-radius: 10px; padding: 8px 10px; outline: none; width: 100%; }
  .sheet-form input:focus { border-color: var(--navy); background: #fff; }
  .sheet-submit-row { display: flex; gap: 8px; align-items: center; }
  .sheet-spam-pill { display: inline-flex; align-items: center; gap: 5px; background: var(--surface-2); border: 1px solid var(--border); border-radius: 10px; padding: 4px 8px; font-size: 12px; font-weight: 700; color: var(--navy); white-space: nowrap; }
  .sheet-spam-pill input { width: 46px; padding: 4px; text-align: center; background: #fff; }
  .sheet-send-btn { width: 42px; height: 40px; border-radius: 12px; border: none; background: var(--navy); color: var(--yellow); display: grid; place-items: center; cursor: pointer; flex-shrink: 0; }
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

    <div class="reels-feed" id="reels-feed"></div>
  </div>
</div>

<div class="reel-toast" id="reel-toast"></div>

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
  var initialTitle = <?= json_encode((string) $article['title'], JSON_UNESCAPED_UNICODE) ?>;
  var seenIds = [];
  var recentIds = [];
  var trackedIds = {};
  var isLoadingMore = false;
  var jbProducts = [];
  var activeCommentPostId = 0;
  var contentSlidesCount = 0;
  var adSlideCursor = 0;
  var ADSENSE_EVERY_N_SLIDES = 3;
  var AD_EVERY_N_SLIDES = 8;
  var REEL_AD_CLIENT = <?= json_encode($reelAdClient) ?>;
  var REEL_AD_SLOT = <?= json_encode($reelAdSlot) ?>;
  var REEL_AD_FORMAT = <?= json_encode($reelAdFormat) ?>;

  function esc(v) {
    return String(v == null ? '' : v)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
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

  // Interests stored in BOTH cookie (for server-side personalization) AND localStorage
  function readInterestMap() {
    try {
      var fromLs = JSON.parse(localStorage.getItem('9sty_reels_interests') || '{}');
      if (fromLs && typeof fromLs === 'object') return fromLs;
    } catch (e) {}
    return {};
  }
  function recordCategoryInterest(catId) {
    if (!catId || Number(catId) <= 0) return;
    try {
      var map = readInterestMap();
      var k = String(catId);
      map[k] = (Number(map[k]) || 0) + 1;
      var serialized = JSON.stringify(map);
      localStorage.setItem('9sty_reels_interests', serialized);
      var exp = new Date(Date.now() + 30 * 86400 * 1000).toUTCString();
      document.cookie = '9sty_interests=' + encodeURIComponent(serialized) + '; expires=' + exp + '; path=/; SameSite=Lax';
    } catch (e) {}
  }
  function getInterestCatsParam() {
    var map = readInterestMap();
    var keys = Object.keys(map).filter(function (k) { return Number(k) > 0; });
    keys.sort(function (a, b) { return (map[b] || 0) - (map[a] || 0); });
    return keys.slice(0, 5).join(',');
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
    var fullUrl = baseUrl + (siCode ? ((baseUrl.indexOf('?') !== -1 ? '&' : '?') + 'si=' + encodeURIComponent(siCode)) : '');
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
      fetch('/share-api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: payload, keepalive: true }).catch(function () {});
    }
  }

  function buildPromoTrackUrl(productId, postId, placement) {
    var payload = JSON.stringify({ p: productId, art: postId || '', pl: placement || 'short_reel', u: window.location.pathname || '/' });
    var encoded = btoa(unescape(encodeURIComponent(payload))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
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

  function createAdsenseSlide() {
    var sec = document.createElement('section');
    sec.className = 'reel-slide reel-adsense-slide';
    sec.setAttribute('data-is-adsense', '1');
    var slotAttr = REEL_AD_SLOT ? (' data-ad-slot="' + esc(REEL_AD_SLOT) + '"') : '';
    sec.innerHTML =
      '<div class="reel-adsense-box">' +
        '<span class="reel-adsense-label">إعلان — Google AdSense</span>' +
        '<ins class="adsbygoogle" style="display:block;width:100%;min-height:250px;" data-ad-client="' + esc(REEL_AD_CLIENT) + '"' + slotAttr + ' data-ad-format="' + esc(REEL_AD_FORMAT) + '" data-full-width-responsive="true"></ins>' +
      '</div>' +
      '<div class="reel-content" style="background:none;">' +
        '<div class="reel-ad-actions-row">' +
          '<button type="button" class="reel-cta-btn" data-action="skip-ad" style="margin-top:0;">متابعة الأخبار ↓</button>' +
        '</div>' +
      '</div>';
    var skipBtn = sec.querySelector('[data-action="skip-ad"]');
    if (skipBtn) {
      skipBtn.addEventListener('click', function () {
        feed.scrollBy({ top: feed.clientHeight, behavior: 'smooth' });
      });
    }
    return sec;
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
      '<img class="reel-bg-blur" src="' + esc(product.image) + '" alt="" aria-hidden="true">' +
      '<div class="reel-media-wrap">' +
        '<img class="reel-media-img" src="' + esc(product.image) + '" alt="' + esc(product.name) + '" loading="lazy" onerror="this.onerror=null;this.src=\'<?= FALLBACK_IMAGE ?>\';">' +
      '</div>' +
      '<div class="reel-gradient"></div>' +
      '<div class="reel-content">' +
        '<div class="reel-meta-row" style="padding-left:0;">' +
          '<span class="reel-ad-badge"><img src="assets/icons/star-fill.svg" alt="" width="12" height="12" style="vertical-align:middle;margin-inline-end:4px;"> ' + esc(badgeLabel) + '</span>' +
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
        slide.parentNode.insertBefore(createAdSlide(prod), slide.nextSibling);
      }
    });
  }

  function createSlide(item) {
    if (seenIds.indexOf(item.id) === -1) seenIds.push(item.id);
    recentIds.push(item.id);
    if (recentIds.length > 6) recentIds.shift();

    var shareInfo = resolveShareData(item);
    var sec = document.createElement('section');
    sec.className = 'reel-slide';
    sec.setAttribute('data-post-id', String(item.id));
    sec.setAttribute('data-category-id', String(item.category_id || 0));
    sec.setAttribute('data-slug', item.slug);
    sec.setAttribute('data-title', item.title);
    sec.setAttribute('data-comments-count', String(item.comments_count || 0));

    var mediaHtml = '';
    if (item.youtube_id) {
      var ytEmbedBase = 'https://www.youtube-nocookie.com/embed/' + esc(item.youtube_id) + '?enablejsapi=1&rel=0&modestbranding=1&playsinline=1&loop=1&playlist=' + esc(item.youtube_id);
      mediaHtml =
        '<img class="reel-bg-blur" src="' + esc(item.image) + '" alt="" aria-hidden="true" onerror="this.style.display=\'none\';">' +
        '<div class="reel-media-wrap">' +
          '<iframe class="reel-yt-frame" data-yt-id="' + esc(item.youtube_id) + '" data-yt-src="' + ytEmbedBase + '" data-muted="1" src="" title="' + esc(item.title) + '" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>' +
        '</div>';
    } else {
      mediaHtml =
        '<img class="reel-bg-blur" src="' + esc(item.image) + '" alt="" aria-hidden="true" onerror="this.style.display=\'none\';">' +
        '<div class="reel-media-wrap">' +
          '<img class="reel-media-img" src="' + esc(item.image) + '" alt="' + esc(item.title) + '" loading="lazy" onerror="this.onerror=null;this.src=\'<?= FALLBACK_IMAGE ?>\';">' +
        '</div>';
    }

    sec.innerHTML =
      mediaHtml +
      '<div class="reel-gradient"></div>' +
      '<div class="reel-actions">' +
        (item.youtube_id
          ? '<button type="button" class="reel-action-btn" data-action="mute" aria-label="تبديل الصوت">' +
              '<span class="reel-action-circle"><i data-lucide="volume-x"></i></span>' +
              '<span data-mute-label>صامت</span>' +
            '</button>'
          : '') +
        '<button type="button" class="reel-action-btn" data-action="comment">' +
          '<span class="reel-action-circle"><i data-lucide="message-circle"></i><span class="reel-action-badge reel-cmt-badge-' + item.id + '">' + Number(item.comments_count || 0) + '</span></span>' +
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
          (item.youtube_id ? '<span class="reel-cat" style="background:#ef4444;color:#fff;">▶ فيديو</span>' : '') +
          '<span class="reel-promo-slot" data-post-id="' + item.id + '"></span>' +
        '</div>' +
        '<h2 class="reel-title">' + esc(item.title) + '</h2>' +
        (item.excerpt ? '<p class="reel-excerpt">' + esc(item.excerpt) + '</p>' : '') +
        '<a class="reel-cta-btn" href="' + esc(item.article_url || '/') + '">' + esc(item.cta_label || 'اقرأ المقال الكامل ←') + '</a>' +
        '<div class="reel-swipe-hint">⌃</div>' +
      '</div>';

    var muteBtn = sec.querySelector('[data-action="mute"]');
    if (muteBtn) {
      muteBtn.addEventListener('click', function () {
        var iframe = sec.querySelector('iframe.reel-yt-frame');
        if (!iframe) return;
        var isMuted = iframe.getAttribute('data-muted') !== '0';
        var label = muteBtn.querySelector('[data-mute-label]');
        var iconWrap = muteBtn.querySelector('.reel-action-circle');
        if (isMuted) {
          iframe.setAttribute('data-muted', '0');
          sendYtCommand(iframe, 'unMute');
          sendYtCommand(iframe, 'playVideo');
          if (label) label.textContent = 'صوت';
          if (iconWrap) iconWrap.innerHTML = '<i data-lucide="volume-2"></i>';
        } else {
          iframe.setAttribute('data-muted', '1');
          sendYtCommand(iframe, 'mute');
          if (label) label.textContent = 'صامت';
          if (iconWrap) iconWrap.innerHTML = '<i data-lucide="volume-x"></i>';
        }
        refreshIcons();
      });
    }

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

  function sendYtCommand(iframe, func) {
    if (!iframe || !iframe.contentWindow) return;
    try {
      iframe.contentWindow.postMessage(JSON.stringify({ event: 'command', func: func, args: [] }), '*');
    } catch (e) {}
  }

  function stopAllYouTubeExcept(activeSlide) {
    feed.querySelectorAll('.reel-slide iframe.reel-yt-frame').forEach(function (iframe) {
      var owner = iframe.closest('.reel-slide');
      if (owner === activeSlide) return;
      if (iframe.getAttribute('src')) {
        sendYtCommand(iframe, 'mute');
        sendYtCommand(iframe, 'pauseVideo');
        sendYtCommand(iframe, 'stopVideo');
        // Unload src completely so background audio can never leak on mobile browsers
        iframe.setAttribute('src', '');
      }
    });
  }

  function playSlideYouTube(slide) {
    var iframe = slide ? slide.querySelector('iframe.reel-yt-frame') : null;
    if (!iframe) return;
    var baseSrc = iframe.getAttribute('data-yt-src') || '';
    if (!baseSrc) return;
    var mutedFlag = iframe.getAttribute('data-muted') === '0' ? '0' : '1';
    if (!iframe.getAttribute('src')) {
      iframe.setAttribute('src', baseSrc + '&autoplay=1&mute=' + mutedFlag);
    } else {
      sendYtCommand(iframe, mutedFlag === '1' ? 'mute' : 'unMute');
      sendYtCommand(iframe, 'playVideo');
    }
  }

  var slideObserver = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      var slide = entry.target;
      if (!entry.isIntersecting || entry.intersectionRatio < 0.55) {
        var leavingIframe = slide.querySelector('iframe.reel-yt-frame');
        if (leavingIframe && leavingIframe.getAttribute('src')) {
          sendYtCommand(leavingIframe, 'mute');
          sendYtCommand(leavingIframe, 'pauseVideo');
          sendYtCommand(leavingIframe, 'stopVideo');
          leavingIframe.setAttribute('src', '');
        }
        return;
      }

      // Stop every other YouTube Reel immediately and play this one automatically
      stopAllYouTubeExcept(slide);
      playSlideYouTube(slide);

      var allSlides = feed.querySelectorAll('.reel-slide');
      var idx = Array.prototype.indexOf.call(allSlides, slide);

      // Prefetch more slides proactively — ALWAYS infinite!
      if (!isLoadingMore && idx >= allSlides.length - 3) {
        loadMoreReels();
      }

      // Activate AdSense unit immediately when its Reel slide enters view
      if (slide.getAttribute('data-is-adsense') === '1') {
        var ins = slide.querySelector('ins.adsbygoogle:not([data-adsbygoogle-status])');
        if (ins) {
          try {
            (window.adsbygoogle = window.adsbygoogle || []).push({});
          } catch (e) {}
        }
        return;
      }

      var postId = Number(slide.getAttribute('data-post-id') || 0);
      if (!postId) return; // Ad slide

      var catId = Number(slide.getAttribute('data-category-id') || 0);
      var slug = slide.getAttribute('data-slug');
      var title = slide.getAttribute('data-title');

      if (slug && window.location.pathname !== '/' + slug) {
        try { history.replaceState({ postId: postId }, title, '/' + slug); } catch (e) {}
      }
      if (title) document.title = title + ' — 9sty';

      if (!trackedIds[postId]) {
        trackedIds[postId] = true;
        recordCategoryInterest(catId);
        if (postId !== Number(initialItems[0].id)) {
          fetch('/shorts-api.php?action=track&id=' + postId).catch(function () {});
        }
      }
    });
  }, { root: feed, threshold: 0.55 });

  function appendItems(items) {
    items.forEach(function (item) {
      var node = createSlide(item);
      if (node) {
        contentSlidesCount++;
        feed.appendChild(node);
        slideObserver.observe(node);
        if (REEL_AD_SLOT && contentSlidesCount % ADSENSE_EVERY_N_SLIDES === 0) {
          var adsNode = createAdsenseSlide();
          feed.appendChild(adsNode);
          slideObserver.observe(adsNode);
        } else if (jbProducts.length && contentSlidesCount % AD_EVERY_N_SLIDES === 0) {
          node.setAttribute('data-ad-after', '1');
          var prod = jbProducts[adSlideCursor % jbProducts.length];
          adSlideCursor++;
          var adNode = createAdSlide(prod);
          feed.appendChild(adNode);
          slideObserver.observe(adNode);
        }
      }
    });
    applyPromoChips();
    refreshIcons();
  }

  function loadMoreReels() {
    if (isLoadingMore) return;
    isLoadingMore = true;
    var interests = getInterestCatsParam();
    var params = [
      'action=list',
      'limit=6',
      'exclude=' + encodeURIComponent(seenIds.join(',')),
      'recent=' + encodeURIComponent(recentIds.join(',')),
      'q=' + encodeURIComponent(initialTitle)
    ];
    if (interests) params.push('interests=' + encodeURIComponent(interests));

    fetch('/shorts-api.php?' + params.join('&'))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        isLoadingMore = false;
        if (!d.success || !d.items || !d.items.length) return;
        // If API recycled posts, keep seenIds trimmed so next wave rotates nicely too
        if (seenIds.length > 40) seenIds = seenIds.slice(-15);
        appendItems(d.items);
      })
      .catch(function () { isLoadingMore = false; });
  }

  // Initial render
  recordCategoryInterest(initialItems[0].category_id);
  appendItems(initialItems);
  trackedIds[initialItems[0].id] = true;

  // Fetch promo products for compact sponsor chips AND full-screen banner slides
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

  // Desktop prev/next buttons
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
          var newCnt = Number(countEl.textContent || 0) + 1;
          countEl.textContent = String(newCnt);
          document.querySelectorAll('.reel-cmt-badge-' + activeCommentPostId).forEach(function (el) { el.textContent = String(newCnt); });
          document.querySelectorAll('.reel-slide[data-post-id="' + activeCommentPostId + '"]').forEach(function (s) { s.setAttribute('data-comments-count', String(newCnt)); });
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
