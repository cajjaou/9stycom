<?php
/**
 * templates/header.php — Partagé bin home.php / post.php / category.php.
 * Variables mn9adin lih: $pageTitle (optionnel), $showTicker (optionnel bool).
 * $pdo khass ykon mawjoud (mjib mn index.php).
 */
require_once __DIR__ . '/../seo-helper.php';

$navCategories = $pdo->query("
    SELECT name, slug FROM news_categories
    WHERE status = 'active' AND (show_in_header IS NULL OR show_in_header = 1)
    ORDER BY id ASC
")->fetchAll();

// Retrieve active AdSense client ID from database
$ads = get_adsense_ads();
$adClient = 'ca-pub-6640038478463387'; // Real publisher ID fallback matching ads.txt
if (!empty($ads)) {
    $firstAd = reset($ads);
    if (!empty($firstAd['ad_client'])) {
        $adClient = $firstAd['ad_client'];
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta name="p:domain_verify" content="377c5e6bb787dc3ade089adb2fc853ad"/>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?= render_seo_tags() ?>
<script>
(function() {
    var theme = localStorage.getItem('theme');
    if (theme === 'dark') {
        document.documentElement.classList.add('dark-mode');
    } else {
        document.documentElement.classList.remove('dark-mode');
    }
})();
</script>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=<?= htmlspecialchars($adClient) ?>" crossorigin="anonymous"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;500;600;700;800&family=Outfit:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<script defer src="https://cdn.jsdelivr.net/npm/lucide@0.400.0/dist/umd/lucide.min.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" />
<link rel="stylesheet" href="/assets/css/social-share.css">
<?= render_tracking_codes() ?>
<style>
  :root {
    /* Dashboard-matched Design Tokens */
    --bg: #f0f7fa;
    --surface: #ffffff;
    --surface-2: #f6fafd;
    --border: #dcebf2;
    --border-strong: #b8d4e3;
    --text: #1c3452;
    --text-muted: #556b86;
    --text-faint: #8fa5ba;

    --brand: #f1d025;
    --brand-600: #8a6e0a;
    --brand-50: #fefbe8;
    --brand-100: #fbf0a8;
    --brand-grad: linear-gradient(135deg, #f7e46a 0%, #f1d025 55%, #d4b01e 100%);

    --success: #10b981;
    --danger: #ef4444;
    --info: #3a7ca5;

    --radius-sm: 8px;
    --radius: 12px;
    --radius-md: 14px;
    --radius-lg: 18px;
    --radius-full: 999px;

    --shadow-xs: 0 1px 2px rgba(28, 52, 82, 0.04);
    --shadow-sm: 0 1px 3px rgba(28, 52, 82, 0.06), 0 1px 2px rgba(28, 52, 82, 0.04);
    --shadow: 0 4px 14px rgba(28, 52, 82, 0.06), 0 2px 4px rgba(28, 52, 82, 0.03);
    --shadow-md: 0 10px 26px rgba(28, 52, 82, 0.09), 0 4px 8px rgba(28, 52, 82, 0.04);
    --shadow-brand: 0 6px 18px -4px rgba(212, 176, 30, 0.45);

    /* Mapped legacy variable names for full template compatibility */
    --paper: var(--bg);
    --ink: var(--text);
    --ink-soft: var(--text-muted);
    --line: var(--border);
    --accent: #1c3452;
    --panel: var(--surface-2);
    --white: var(--surface);
    --logo-accent: var(--info);
    --topbar-bg: #1c3452;
    --topbar-text: #d1ebf3;
    --ticker-bg: var(--brand);
    --ticker-text: #1c3452;
    --btn-text: #ffffff;
    --comments-border: var(--border);
    --article-text: #1c3452;

    --shimmer-start: #e6f0f5;
    --shimmer-middle: #d7e6ee;
    --shimmer-end: #e6f0f5;
  }

  html.dark-mode {
    --bg: #0f1d2e;
    --surface: #1c3452;
    --surface-2: #182c47;
    --border: #2a4560;
    --border-strong: #3d5a78;
    --text: #e8f4f9;
    --text-muted: #a0bfd4;
    --text-faint: #7a96b0;
    --brand-600: #f1d025;
    --brand-50: rgba(241, 208, 37, 0.12);
    --brand-100: rgba(241, 208, 37, 0.28);

    --accent: #f1d025;
    --topbar-bg: #132740;
    --topbar-text: #a0bfd4;
    --ticker-bg: #f1d025;
    --ticker-text: #132740;
    --btn-text: #132740;
    --article-text: #e8f4f9;

    --shadow-sm: 0 2px 6px rgba(0, 0, 0, 0.25);
    --shadow: 0 6px 18px rgba(0, 0, 0, 0.28);
    --shadow-md: 0 12px 30px rgba(0, 0, 0, 0.36);

    --shimmer-start: #162a40;
    --shimmer-middle: #223f5e;
    --shimmer-end: #162a40;
  }

  *, *::before, *::after { box-sizing: border-box; }
  html, body { overflow-x: hidden; max-width: 100%; }
  body {
    margin: 0;
    font-family: 'Cairo', 'Outfit', system-ui, -apple-system, sans-serif;
    background: var(--bg);
    color: var(--text);
    line-height: 1.65;
    -webkit-font-smoothing: antialiased;
    transition: background-color .25s ease, color .25s ease;
  }
  img, svg, video, iframe { max-width: 100%; }
  a { color: inherit; text-decoration: none; }
  button { font-family: inherit; }
  .lucide { width: 15px; height: 15px; vertical-align: -2px; flex-shrink: 0; }
  .sidebar-title, .art-meta span, .post-meta .comments { display: inline-flex; align-items: center; gap: 6px; }
  .sidebar-title { display: flex; align-items: center; gap: 8px; }

  /* ---------- Top bar ---------- */
  .topbar {
    background: var(--topbar-bg);
    color: var(--topbar-text);
    font-size: 12px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  }
  .topbar-inner {
    max-width: 1240px;
    margin: 0 auto;
    padding: 7px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
  }
  .topbar-socials { display: flex; align-items: center; gap: 6px; }
  .social-label { font-size: 11.5px; margin-left: 4px; opacity: 0.85; }
  .top-social-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.1);
    color: var(--topbar-text);
    font-size: 12px;
    transition: background .2s ease, transform .15s ease, color .2s ease;
  }
  .top-social-btn:hover { transform: translateY(-1px); color: #fff; }
  .top-social-btn.fb:hover { background: #1877F2; }
  .top-social-btn.tw:hover { background: #000000; }
  .top-social-btn.ig:hover { background: #E4405F; }
  .top-social-btn.yt:hover { background: #FF0000; }
  .top-social-btn.tg:hover { background: #0088cc; }
  .top-social-btn.wa:hover { background: #25D366; }

  /* ---------- Header ---------- */
  header {
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    position: sticky;
    top: 0;
    z-index: 900;
    box-shadow: var(--shadow-xs);
  }
  .header-inner {
    max-width: 1240px;
    margin: 0 auto;
    padding: 10px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
  }
  .logo-img-wrapper { display: inline-flex; align-items: center; gap: 10px; flex-shrink: 0; }
  .header-logo { height: 48px; width: auto; aspect-ratio: 1/1; display: block; border-radius: 10px; }
  nav.desktop-nav {
    display: flex;
    align-items: center;
    gap: 6px;
    overflow-x: auto;
    flex: 1;
    justify-content: flex-start;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
  }
  nav.desktop-nav::-webkit-scrollbar { display: none; }
  nav.desktop-nav a {
    font-weight: 700;
    font-size: 13.5px;
    white-space: nowrap;
    padding: 7px 14px;
    border-radius: var(--radius-sm);
    color: var(--text-muted);
    border: 1px solid transparent;
    transition: all .16s ease;
  }
  nav.desktop-nav a:hover {
    background: var(--surface-2);
    color: var(--text);
    border-color: var(--border);
  }
  nav.desktop-nav a.active {
    background: #1c3452;
    color: #f1d025;
    border-color: #1c3452;
    box-shadow: var(--shadow-xs);
  }
  html.dark-mode nav.desktop-nav a.active {
    background: var(--brand);
    color: #132740;
    border-color: var(--brand);
  }
  .mobile-menu-btn {
    display: none;
    align-items: center;
    justify-content: center;
    gap: 6px;
    background: var(--surface-2);
    color: var(--text);
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    padding: 8px 12px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
  }
  .mobile-menu-btn .lucide { width: 18px; height: 18px; }

  /* ---------- Mobile Quick Category Strip ---------- */
  .mobile-cat-strip {
    display: none;
    gap: 8px;
    overflow-x: auto;
    padding: 8px 14px 10px;
    background: var(--surface);
    border-bottom: 1px solid var(--border);
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
  }
  .mobile-cat-strip::-webkit-scrollbar { display: none; }
  .mobile-cat-strip a {
    flex-shrink: 0;
    font-size: 12.5px;
    font-weight: 700;
    padding: 5px 13px;
    border-radius: var(--radius-full);
    background: var(--surface-2);
    border: 1px solid var(--border);
    color: var(--text-muted);
    white-space: nowrap;
  }
  .mobile-cat-strip a.active {
    background: #1c3452;
    color: var(--brand);
    border-color: #1c3452;
  }
  html.dark-mode .mobile-cat-strip a.active {
    background: var(--brand);
    color: #132740;
    border-color: var(--brand);
  }

  /* ---------- Mobile Side Drawer ---------- */
  .mobile-drawer-backdrop {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(15, 29, 46, 0.58);
    backdrop-filter: blur(3px);
    z-index: 9990;
  }
  .mobile-drawer-backdrop.open { display: block; }
  .mobile-drawer {
    position: fixed;
    top: 0;
    right: 0;
    bottom: 0;
    width: 295px;
    max-width: 85vw;
    background: var(--surface);
    color: var(--text);
    z-index: 9995;
    transform: translateX(100%);
    transition: transform .26s cubic-bezier(.4, 0, .2, 1);
    display: flex;
    flex-direction: column;
    box-shadow: -10px 0 32px rgba(15, 29, 46, 0.2);
    border-left: 1px solid var(--border);
  }
  .mobile-drawer.open { transform: translateX(0); }
  .mobile-drawer-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 18px;
    border-bottom: 1px solid var(--border);
    background: #1c3452;
    color: #ffffff;
  }
  .mobile-drawer-title { font-size: 15px; font-weight: 800; display: flex; align-items: center; gap: 8px; margin: 0; }
  .mobile-drawer-close {
    background: rgba(255, 255, 255, 0.14);
    color: #fff;
    border: 1px solid rgba(255, 255, 255, 0.2);
    width: 34px;
    height: 34px;
    border-radius: 8px;
    display: grid;
    place-items: center;
    cursor: pointer;
    font-size: 20px;
    line-height: 1;
  }
  .mobile-drawer-nav { padding: 14px; display: flex; flex-direction: column; gap: 6px; overflow-y: auto; flex: 1; }
  .mobile-drawer-nav a {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 11px 14px;
    border-radius: var(--radius-sm);
    font-weight: 700;
    font-size: 14px;
    color: var(--text);
    border: 1px solid transparent;
    transition: all .15s ease;
  }
  .mobile-drawer-nav a:hover { background: var(--surface-2); border-color: var(--border); }
  .mobile-drawer-nav a.active { background: var(--brand); color: #1c3452; border-color: var(--brand); }

  /* ---------- Breaking ticker ---------- */
  .ticker-wrap { max-width: 1240px; margin: 14px auto 0; padding: 0 20px; }
  .ticker {
    background: var(--surface);
    color: var(--text);
    border: 1px solid var(--border);
    display: flex;
    align-items: center;
    font-size: 13px;
    font-weight: 700;
    height: 42px;
    border-radius: var(--radius);
    overflow: hidden;
    box-shadow: var(--shadow-xs);
  }
  .ticker .tag {
    background: var(--brand);
    color: #1c3452;
    padding: 0 14px;
    height: 100%;
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-weight: 800;
    font-size: 12.5px;
    flex-shrink: 0;
  }
  .ticker-container { position: relative; flex: 1; height: 100%; overflow: hidden; }
  .ticker-item {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    padding: 0 14px;
    opacity: 0;
    transform: translateY(8px);
    transition: opacity .45s ease, transform .45s ease;
    white-space: nowrap;
    text-overflow: ellipsis;
    overflow: hidden;
  }
  .ticker-item.active { opacity: 1; transform: translateY(0); z-index: 5; }
  .ticker-item:hover { color: var(--info); }

  /* ---------- Layout ---------- */
  .wrap {
    max-width: 1240px;
    margin: 20px auto 32px;
    padding: 0 20px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) 330px;
    gap: 24px;
    align-items: start;
  }
  .wrap > main, .wrap > aside { min-width: 0; }
  @media (min-width: 901px) {
    .wrap > aside { position: sticky; top: 84px; align-self: start; }
  }
  @media (max-width: 1080px) {
    .wrap { grid-template-columns: minmax(0, 1fr) 290px; gap: 20px; }
  }
  @media (max-width: 900px) {
    .wrap { grid-template-columns: 1fr; }
  }

  /* ---------- Hero ---------- */
  .hero {
    display: grid;
    grid-template-columns: 1.38fr 1fr;
    gap: 16px;
    margin-bottom: 20px;
    align-items: stretch;
  }
  @media (max-width: 960px) { .hero { grid-template-columns: 1fr; } }
  .hero-main {
    position: relative;
    border-radius: var(--radius-md);
    overflow: hidden;
    aspect-ratio: 16/10;
    display: block;
    background: #1c3452;
    box-shadow: var(--shadow);
  }
  .hero-main img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .35s ease; }
  .hero-main:hover img { transform: scale(1.03); }
  .hero-main .cap {
    position: absolute;
    inset: auto 0 0 0;
    background: linear-gradient(transparent, rgba(15, 29, 46, 0.9) 70%);
    padding: 72px 20px 18px;
  }
  .hero-main .cap h2 { color: #fff; font-size: 21px; font-weight: 800; margin: 4px 0 0; line-height: 1.48; }
  .hero-side { display: flex; flex-direction: column; justify-content: space-between; gap: 12px; }
  .hero-side .item {
    display: flex;
    gap: 12px;
    align-items: center;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 10px;
    box-shadow: var(--shadow-xs);
    transition: box-shadow .18s ease, transform .18s ease, border-color .18s ease;
  }
  .hero-side .item:hover {
    box-shadow: var(--shadow);
    transform: translateY(-2px);
    border-color: var(--brand);
  }
  .hero-side .item img { width: 108px; height: 76px; object-fit: cover; border-radius: var(--radius-sm); flex-shrink: 0; }
  .hero-side .item > div { min-width: 0; flex: 1; }
  .hero-side h3 {
    font-size: 13.5px;
    font-weight: 700;
    margin: 2px 0 4px;
    line-height: 1.48;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .hero-side .item-time { font-size: 11px; color: var(--text-faint); font-weight: 600; }

  /* ---------- Category label & hero card ---------- */
  .cat {
    display: inline-flex;
    align-items: center;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 10px;
    border-radius: var(--radius-full);
    color: #fff;
    margin-bottom: 4px;
  }
  .cat-hero-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-right: 5px solid var(--brand);
    border-radius: var(--radius-md);
    padding: 18px 20px;
    margin-bottom: 20px;
    box-shadow: var(--shadow-sm);
  }
  .cat-hero-top { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
  .cat-hero-card h1 { margin: 0; font-size: 22px; font-weight: 800; color: var(--text); }
  .cat-count-badge {
    background: var(--brand-50);
    color: var(--brand-600);
    border: 1px solid var(--brand-100);
    padding: 4px 12px;
    border-radius: var(--radius-full);
    font-size: 12.5px;
    font-weight: 800;
  }

  /* ---------- Section Header & Feed grid ---------- */
  .feed-title {
    font-size: 18px;
    font-weight: 800;
    color: var(--text);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin: 22px 0 14px;
    padding-right: 12px;
    border-right: 4px solid var(--brand);
  }
  .feed { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
  @media (min-width: 1180px) { .feed { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; } }

  .post-card {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    box-shadow: var(--shadow-xs);
    transition: box-shadow .18s ease, transform .18s ease, border-color .18s ease;
  }
  .post-card:hover {
    box-shadow: var(--shadow-md);
    transform: translateY(-3px);
    border-color: var(--border-strong);
  }
  .thumb { position: relative; aspect-ratio: 16/9; overflow: hidden; background: var(--surface-2); }
  .thumb img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .3s ease; }
  .post-card:hover .thumb img { transform: scale(1.04); }
  .badge {
    position: absolute;
    top: 10px;
    right: 10px;
    font-size: 10.5px;
    font-weight: 800;
    padding: 3px 10px;
    border-radius: var(--radius-full);
    background: rgba(28, 52, 82, 0.85);
    color: #fff;
    backdrop-filter: blur(4px);
  }
  .sponsored-badge {
    background: var(--brand);
    color: #1c3452;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.16);
  }
  .discount-badge {
    position: absolute;
    top: 10px;
    left: 10px;
    background: #ef4444;
    color: #fff;
    font-size: 11px;
    font-weight: 800;
    padding: 2px 8px;
    border-radius: var(--radius-full);
    box-shadow: 0 2px 6px rgba(239, 68, 68, 0.35);
  }
  .post-body {
    padding: 14px;
    flex: 1;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 10px;
  }
  .post-body h3 {
    font-size: 14.5px;
    font-weight: 700;
    color: var(--text);
    margin: 0;
    line-height: 1.52;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .post-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    font-size: 11.5px;
    color: var(--text-faint);
    padding-top: 9px;
    border-top: 1px solid var(--border);
  }
  .post-meta .comments { display: inline-flex; align-items: center; gap: 4px; color: var(--text-muted); font-weight: 600; }
  .post-meta .price { color: var(--brand-600); font-weight: 800; font-size: 14px; }
  .post-meta .price s { color: var(--text-faint); font-weight: 500; font-size: 11.5px; margin-left: 5px; }

  /* ---------- HIGH-VISIBILITY SPONSORED / PROMO BANNERS ---------- */
  .jb-cta-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    background: var(--brand-grad);
    color: #1c3452;
    font-size: 12.5px;
    font-weight: 800;
    padding: 7px 14px;
    border-radius: var(--radius-sm);
    white-space: nowrap;
    box-shadow: var(--shadow-brand);
    transition: transform .15s ease, filter .15s ease;
  }
  .jb-cta-btn:hover { transform: translateY(-1px); filter: brightness(1.03); }

  /* In-feed sponsored card */
  .post-card.sponsored {
    border: 1.5px solid var(--brand);
    background: linear-gradient(180deg, var(--brand-50) 0%, var(--surface) 58%);
  }
  .post-card.sponsored > a { display: flex; flex-direction: column; height: 100%; }
  .post-card.sponsored .post-meta { border-top-color: var(--brand-100); padding-top: 10px; }

  /* Wide Featured Promo Banner (Home top / Category top / Article top & bottom) */
  .jb-featured {
    margin: 20px 0;
    background: linear-gradient(135deg, var(--brand-50) 0%, var(--surface) 60%);
    border: 1.5px solid var(--brand);
    border-radius: var(--radius-md);
    overflow: hidden;
    box-shadow: var(--shadow);
    transition: transform .18s ease, box-shadow .18s ease;
  }
  .jb-featured:hover { transform: translateY(-2px); box-shadow: var(--shadow-md); }
  .jb-featured a {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 14px 16px;
  }
  .jb-featured .jb-feat-img {
    position: relative;
    width: 112px;
    height: 88px;
    border-radius: var(--radius);
    overflow: hidden;
    flex-shrink: 0;
    background: var(--surface-2);
    border: 1px solid var(--border);
  }
  .jb-featured .jb-feat-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .jb-featured .jb-feat-body { flex: 1; min-width: 0; }
  .jb-featured .jb-feat-top { display: flex; align-items: center; gap: 6px; margin-bottom: 4px; flex-wrap: wrap; }
  .jb-featured .jb-feat-tag {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    background: var(--brand);
    color: #1c3452;
    font-size: 10.5px;
    font-weight: 800;
    padding: 2px 9px;
    border-radius: var(--radius-full);
  }
  .jb-featured .jb-feat-save {
    background: #fee2e2;
    color: #b91c1c;
    font-size: 10.5px;
    font-weight: 800;
    padding: 2px 8px;
    border-radius: var(--radius-full);
  }
  .jb-featured h4 {
    margin: 0 0 6px;
    font-size: 15px;
    font-weight: 800;
    color: var(--text);
    line-height: 1.4;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .jb-featured .jb-feat-price { font-size: 15px; font-weight: 800; color: var(--brand-600); }
  .jb-featured .jb-feat-price s { color: var(--text-faint); font-size: 12px; font-weight: 500; margin-left: 6px; }
  .jb-featured .jb-cta-btn { padding: 10px 18px; font-size: 13px; }

  /* In-article horizontal banner */
  .jb-inline {
    display: flex;
    align-items: center;
    gap: 14px;
    background: linear-gradient(135deg, var(--brand-50) 0%, var(--surface) 65%);
    border: 1.5px solid var(--brand);
    border-radius: var(--radius-md);
    padding: 12px 14px;
    margin: 24px 0;
    box-shadow: var(--shadow-sm);
    transition: transform .18s ease, box-shadow .18s ease;
  }
  .jb-inline:hover { transform: translateY(-2px); box-shadow: var(--shadow); }
  .jb-inline a { display: flex; align-items: center; gap: 14px; width: 100%; }
  .jb-inline img { width: 84px; height: 84px; object-fit: cover; border-radius: var(--radius-sm); flex-shrink: 0; border: 1px solid var(--border); }
  .jb-inline .body { flex: 1; min-width: 0; }
  .jb-inline .tag {
    display: inline-block;
    background: var(--brand);
    color: #1c3452;
    font-size: 10px;
    font-weight: 800;
    padding: 2px 8px;
    border-radius: var(--radius-full);
    margin-bottom: 5px;
  }
  .jb-inline h4 { font-size: 14px; font-weight: 800; margin: 0 0 5px; line-height: 1.4; color: var(--text); }
  .jb-inline .price { font-size: 14px; font-weight: 800; color: var(--brand-600); }
  .jb-inline .price s { color: var(--text-faint); font-weight: 500; font-size: 11.5px; margin-left: 5px; }

  /* Mobile Sticky Bottom Banner (<= 768px only) */
  .jb-mobile-sticky {
    display: none;
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    z-index: 950;
    background: var(--surface);
    border-top: 2px solid var(--brand);
    box-shadow: 0 -6px 24px rgba(28, 52, 82, 0.14);
    padding: 9px 12px calc(9px + env(safe-area-inset-bottom, 0px));
    align-items: center;
    gap: 10px;
  }
  .jb-mobile-sticky.jb-sticky-open { display: flex; }
  .jb-mobile-sticky-close {
    width: 26px;
    height: 26px;
    border-radius: 50%;
    border: 1px solid var(--border);
    background: var(--surface-2);
    color: var(--text-muted);
    font-size: 16px;
    line-height: 1;
    display: grid;
    place-items: center;
    cursor: pointer;
    flex-shrink: 0;
  }
  .jb-mobile-sticky-link {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
    min-width: 0;
  }
  .jb-mobile-sticky img {
    width: 48px;
    height: 48px;
    border-radius: 8px;
    object-fit: cover;
    flex-shrink: 0;
    border: 1px solid var(--border);
  }
  .jb-mobile-sticky-info { flex: 1; min-width: 0; }
  .jb-mobile-sticky-info strong {
    display: block;
    font-size: 12.5px;
    font-weight: 800;
    color: var(--text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .jb-mobile-sticky-info span {
    font-size: 11.5px;
    font-weight: 800;
    color: var(--brand-600);
  }
  .jb-mobile-sticky-info s { color: var(--text-faint); font-weight: 500; margin-left: 4px; font-size: 10.5px; }
  @media (min-width: 769px) {
    .jb-mobile-sticky, .jb-mobile-sticky.jb-sticky-open { display: none !important; }
  }

  /* ---------- AdSense Unit Wrapper (CLS-safe) ---------- */
  .ad-unit-wrap {
    margin: 20px 0;
    padding: 8px 10px 10px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    text-align: center;
    overflow: hidden;
    width: 100%;
    min-height: 96px;
  }
  .ad-unit-label { display: block; font-size: 10px; font-weight: 700; color: var(--text-faint); letter-spacing: 0.4px; margin-bottom: 6px; }

  /* ---------- Skeletons ---------- */
  .jb-slot { padding: 0; }
  .jb-skeleton {
    width: 100%;
    aspect-ratio: 16/9;
    min-height: 180px;
    background: linear-gradient(90deg, var(--shimmer-start) 25%, var(--shimmer-middle) 37%, var(--shimmer-end) 63%);
    background-size: 400% 100%;
    animation: jb-shimmer 1.4s ease infinite;
  }
  #jb-sidebar-promos .jb-skeleton { aspect-ratio: auto; min-height: 0; height: 68px; border-radius: var(--radius-sm); }
  .jb-skeleton-inline {
    width: 100%;
    height: 92px;
    border-radius: var(--radius);
    background: linear-gradient(90deg, var(--shimmer-start) 25%, var(--shimmer-middle) 37%, var(--shimmer-end) 63%);
    background-size: 400% 100%;
    animation: jb-shimmer 1.4s ease infinite;
  }
  @keyframes jb-shimmer { 0% { background-position: 100% 50%; } 100% { background-position: 0 50%; } }
  .jb-slot.jb-loaded { animation: jb-fade-in .3s ease; }
  @keyframes jb-fade-in { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }

  /* ---------- Article Card ---------- */
  .single-post-container {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: var(--shadow-sm);
  }
  .crumb { font-size: 12px; color: var(--text-faint); margin: 0 0 10px; font-weight: 600; }
  .crumb a:hover { color: var(--info); text-decoration: underline; }
  .art-title { font-size: 26px; font-weight: 800; line-height: 1.48; margin: 6px 0 14px; color: var(--text); }
  .art-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    font-size: 12.5px;
    color: var(--text-muted);
    margin-bottom: 16px;
    padding-bottom: 14px;
    border-bottom: 1px solid var(--border);
  }
  .art-cover { width: 100%; aspect-ratio: 16/9; object-fit: cover; border-radius: var(--radius); display: block; margin: 0 auto 18px; background: var(--surface-2); }
  .art-body p { font-size: 16.5px; line-height: 1.85; margin: 0 0 18px; color: var(--article-text); }
  .art-body h2, .art-body h3 { color: var(--text); font-weight: 800; margin: 26px 0 14px; line-height: 1.4; }
  .art-body h2 { font-size: 20px; border-right: 4px solid var(--brand); padding-right: 12px; }
  .art-body h3 { font-size: 17.5px; }
  .art-body a { color: var(--info); text-decoration: underline; font-weight: 700; }
  .art-body ul, .art-body ol { margin: 0 22px 18px 0; padding-right: 8px; }
  .art-body li { margin-bottom: 8px; font-size: 16px; color: var(--article-text); }
  .art-body blockquote {
    border-right: 4px solid var(--brand);
    background: var(--surface-2);
    padding: 14px 18px;
    margin: 20px 0;
    border-radius: var(--radius-sm);
    font-weight: 600;
  }

  /* ---------- Subscribe & Comments ---------- */
  .follow-channels-box {
    margin: 22px 0;
    padding: 18px;
    border-radius: var(--radius-md);
    background: var(--surface-2);
    border: 1.5px solid var(--border);
    box-shadow: var(--shadow-xs);
  }
  .follow-channels-head {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
  }
  .follow-channels-icon {
    width: 40px;
    height: 40px;
    border-radius: 11px;
    background: var(--brand);
    color: #1c3452;
    display: grid;
    place-items: center;
    flex-shrink: 0;
  }
  .follow-channels-head h3 {
    margin: 0 0 2px;
    font-size: 16px;
    font-weight: 800;
    color: var(--text);
  }
  .follow-channels-head p {
    margin: 0;
    font-size: 12.5px;
    color: var(--text-muted);
    line-height: 1.5;
  }
  .follow-channels-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));
    gap: 10px;
  }
  .follow-ch-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 11px 14px;
    border-radius: 11px;
    font-size: 13.5px;
    font-weight: 800;
    color: #fff;
    text-decoration: none;
    transition: transform .15s ease, filter .15s ease, box-shadow .15s ease;
    box-shadow: var(--shadow-sm);
  }
  .follow-ch-btn:hover { transform: translateY(-2px); filter: brightness(1.06); box-shadow: var(--shadow); }
  .follow-ch-btn i { font-size: 17px; }
  .follow-ch-btn.wa { background: linear-gradient(135deg, #25D366 0%, #16a34a 100%); }
  .follow-ch-btn.tg { background: linear-gradient(135deg, #2AABEE 0%, #0284c7 100%); }
  .follow-ch-btn.gn { background: linear-gradient(135deg, #1c3452 0%, #0f1d2e 100%); border: 1px solid var(--border-strong); }
  html.dark-mode .follow-ch-btn.gn { background: linear-gradient(135deg, #3a7ca5 0%, #1c3452 100%); }

  .email-subscribe-box {
    margin: 24px 0;
    padding: 20px;
    border-radius: var(--radius-md);
    background: var(--surface-2) !important;
    border: 1px solid var(--border) !important;
  }
  .email-subscribe-box input {
    background: var(--surface) !important;
    color: var(--text) !important;
    border: 1px solid var(--border-strong) !important;
    border-radius: var(--radius-sm) !important;
  }
  .email-subscribe-box button[type="submit"] {
    background: #1c3452 !important;
    color: var(--brand) !important;
    border-radius: var(--radius-sm) !important;
    font-weight: 800 !important;
  }
  html.dark-mode .email-subscribe-box button[type="submit"] {
    background: var(--brand) !important;
    color: #132740 !important;
  }

  .comments-section { margin-top: 28px; padding-top: 22px; border-top: 1.5px solid var(--border); }
  .comments-title { font-size: 17px; font-weight: 800; margin: 0 0 14px; color: var(--text); }
  #comment-form {
    margin-bottom: 24px !important;
    padding: 16px !important;
    border-radius: var(--radius-md) !important;
    background: var(--surface-2) !important;
    border: 1px solid var(--border) !important;
  }
  #comment-form input, #comment-form textarea {
    background: var(--surface) !important;
    color: var(--text) !important;
    border: 1px solid var(--border-strong) !important;
    border-radius: var(--radius-sm) !important;
  }
  #comment-form button[type="submit"] {
    background: #1c3452 !important;
    color: var(--brand) !important;
    border-radius: var(--radius-sm) !important;
    font-weight: 800 !important;
  }
  html.dark-mode #comment-form button[type="submit"] {
    background: var(--brand) !important;
    color: #132740 !important;
  }
  .comment { display: flex; gap: 12px; padding: 14px; border-radius: var(--radius); background: var(--surface-2); border: 1px solid var(--border); }
  .avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: #1c3452;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    color: var(--brand);
    flex-shrink: 0;
    font-size: 14px;
  }
  .comment-body { flex: 1; min-width: 0; }
  .comment-head { display: flex; gap: 10px; align-items: baseline; margin-bottom: 4px; flex-wrap: wrap; }
  .comment-head b { font-size: 13.5px; color: var(--text); }
  .comment-head span { font-size: 11.5px; color: var(--text-faint); }
  .comment-body p { margin: 0; font-size: 14px; color: var(--article-text); }

  /* ---------- Sidebar ---------- */
  .sidebar-block {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
    padding: 16px;
    margin-bottom: 18px;
    box-shadow: var(--shadow-sm);
  }
  .sidebar-title {
    font-size: 15px;
    font-weight: 800;
    color: var(--text);
    margin: 0 0 12px;
    padding-bottom: 10px;
    border-bottom: 1.5px solid var(--border);
  }
  .sidebar-title.promo-title { border-bottom-color: var(--brand); }
  .trend-item { display: flex; gap: 10px; align-items: flex-start; padding: 10px 0; border-bottom: 1px dashed var(--border); }
  .trend-item:last-child { border-bottom: none; padding-bottom: 2px; }
  .trend-num {
    font-weight: 800;
    color: #1c3452;
    background: var(--brand-50);
    border: 1px solid var(--brand-100);
    font-size: 12.5px;
    width: 26px;
    height: 26px;
    border-radius: 8px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    margin-top: 2px;
  }
  html.dark-mode .trend-num { color: var(--brand); }
  .trend-item p { font-size: 13px; font-weight: 700; margin: 0; line-height: 1.5; }
  .trend-item a:hover { color: var(--info); }

  .sb-promo {
    display: flex;
    gap: 10px;
    background: var(--surface-2);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 9px;
    margin-bottom: 10px;
    transition: border-color .15s ease, transform .15s ease, box-shadow .15s ease;
  }
  .sb-promo:hover {
    border-color: var(--brand);
    background: var(--brand-50);
    transform: translateY(-2px);
    box-shadow: var(--shadow-sm);
  }
  .sb-promo:last-child { margin-bottom: 0; }
  .sb-promo img { width: 66px; height: 66px; object-fit: cover; border-radius: var(--radius-sm); flex-shrink: 0; border: 1px solid var(--border); }
  .sb-promo h4 { font-size: 12.5px; font-weight: 700; margin: 0 0 4px; line-height: 1.4; color: var(--text); }
  .sb-promo .price { font-size: 12.5px; color: var(--brand-600); font-weight: 800; }
  .sb-promo .price s { color: var(--text-faint); font-size: 10.5px; font-weight: 500; margin-left: 4px; }
  .sb-promo-cta { font-size: 11px; font-weight: 800; color: var(--info); margin-top: 3px; display: inline-block; }

  /* ---------- Pagination ---------- */
  .pagination { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; margin: 24px 0 8px; }
  .pagination a, .pagination span {
    padding: 8px 14px;
    border-radius: var(--radius-sm);
    font-size: 13px;
    font-weight: 700;
    background: var(--surface);
    border: 1px solid var(--border);
  }
  .pagination a:hover { border-color: var(--brand); background: var(--brand-50); }
  .pagination .current { background: #1c3452; color: var(--brand); border-color: #1c3452; }

  footer {
    background: var(--topbar-bg);
    color: var(--topbar-text);
    text-align: center;
    font-size: 12.5px;
    padding: 24px 20px;
    margin-top: 36px;
    border-top: 3px solid var(--brand);
  }

  /* ---------- Responsive Mobile Polish ---------- */
  @media (max-width: 768px) {
    .header-inner { padding: 8px 14px; }
    .header-logo { height: 42px; }
    nav.desktop-nav { display: none; }
    .mobile-menu-btn { display: inline-flex; }
    .mobile-cat-strip { display: flex; }
    #push-subscribe-box { bottom: 18px !important; right: 14px !important; left: 14px !important; max-width: none !important; width: auto !important; }
  }
  @media (max-width: 640px) {
    .topbar-inner { font-size: 11px; padding: 6px 14px; gap: 8px; }
    .topbar .social-label { display: none; }
    .top-social-btn { width: 24px; height: 24px; font-size: 11px; }
    .ticker-wrap { padding: 0 14px; margin-top: 12px; }
    .ticker { height: 38px; font-size: 12px; }
    .ticker .tag { padding: 0 10px; font-size: 11.5px; }
    .wrap { padding: 0 14px; margin: 14px auto 24px; gap: 18px; }
    .hero { gap: 12px; margin-bottom: 16px; }
    .hero-main { aspect-ratio: 16/10; border-radius: var(--radius); }
    .hero-main .cap { padding: 48px 14px 14px; }
    .hero-main .cap h2 { font-size: 16.5px; line-height: 1.45; }
    .hero-side .item { padding: 8px; gap: 10px; }
    .hero-side .item img { width: 92px; height: 68px; }
    .hero-side h3 { font-size: 13px; }
    .cat-hero-card { padding: 14px 16px; }
    .cat-hero-card h1 { font-size: 19px; }

    /* Clean single-column readable cards on mobile */
    .feed { grid-template-columns: 1fr; gap: 14px; }
    .post-body { padding: 13px 14px; }
    .post-body h3 { font-size: 15px; line-height: 1.5; }
    .post-meta { font-size: 12px; }
    .feed-title { font-size: 16.5px; margin: 18px 0 12px; }

    /* High-visibility mobile banners */
    .jb-featured a { padding: 12px; gap: 12px; flex-wrap: wrap; }
    .jb-featured .jb-feat-img { width: 82px; height: 74px; }
    .jb-featured h4 { font-size: 13.5px; }
    .jb-featured .jb-cta-btn { width: 100%; padding: 9px 14px; font-size: 13px; }

    .jb-inline { padding: 12px; }
    .jb-inline a { flex-wrap: wrap; gap: 10px; }
    .jb-inline img { width: 70px; height: 70px; }
    .jb-inline .jb-cta-btn { width: 100%; padding: 9px 14px; }

    /* Article card mobile padding */
    .single-post-container { padding: 16px 14px; }
    .art-title { font-size: 20px; line-height: 1.48; }
    .art-meta { gap: 8px 12px; font-size: 11.5px; }
    .art-body p { font-size: 15.5px; line-height: 1.8; }
    #comment-form .form-row { flex-direction: column; }
  }
</style>
<script>
function copyShareLink(link, btn) {
    navigator.clipboard.writeText(link).then(function() {
        var oldHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fa-solid fa-check" style="font-size:12px;vertical-align:middle;color:#fff;"></i>';
        var oldBg = btn.style.background;
        btn.style.background = '#25D366';
        setTimeout(function() {
            btn.innerHTML = oldHtml;
            btn.style.background = oldBg;
        }, 1500);
    }).catch(function() {
        var dummy = document.createElement('input');
        document.body.appendChild(dummy);
        dummy.value = link;
        dummy.select();
        document.execCommand('copy');
        document.body.removeChild(dummy);
        
        var oldHtml = btn.innerHTML;
        btn.innerHTML = '<i class="fa-solid fa-check" style="font-size:12px;vertical-align:middle;color:#fff;"></i>';
        var oldBg = btn.style.background;
        btn.style.background = '#25D366';
        setTimeout(function() {
            btn.innerHTML = oldHtml;
            btn.style.background = oldBg;
        }, 1500);
    });
}
window.refreshIcons = function () {
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
        window.lucide.createIcons();
    }
};
window.activateAdsenseSlots = function (root) {
    var scope = root || document;
    var slots = scope.querySelectorAll('ins.adsbygoogle:not([data-adsbygoogle-status])');
    if (!slots.length) return;
    window.adsbygoogle = window.adsbygoogle || [];
    slots.forEach(function (ins) {
        try {
            window.adsbygoogle.push({});
        } catch (e) {}
    });
};
window.addEventListener('load', function () {
    if (!window.lucide) {
        var s = document.createElement('script');
        s.src = 'https://unpkg.com/lucide@0.400.0/dist/umd/lucide.min.js';
        s.async = true;
        s.onload = window.refreshIcons;
        document.head.appendChild(s);
    } else {
        window.refreshIcons();
    }
});
document.addEventListener('DOMContentLoaded', function () {
    window.refreshIcons();
    var themeToggle = document.getElementById('theme-toggle');
    if (themeToggle) {
        var iconEl = document.getElementById('theme-toggle-icon');
        var textEl = document.getElementById('theme-toggle-text');
        
        function updateToggleUI() {
            var isDark = document.documentElement.classList.contains('dark-mode');
            if (isDark) {
                iconEl.innerHTML = '<i data-lucide="sun"></i>';
                textEl.textContent = 'الوضع الفاتح';
            } else {
                iconEl.innerHTML = '<i data-lucide="moon"></i>';
                textEl.textContent = 'الوضع الداكن';
            }
            window.refreshIcons();
        }
        
        updateToggleUI();
        
        themeToggle.addEventListener('click', function () {
            var isDark = document.documentElement.classList.contains('dark-mode');
            if (isDark) {
                document.documentElement.classList.remove('dark-mode');
                localStorage.setItem('theme', 'light');
            } else {
                document.documentElement.classList.add('dark-mode');
                localStorage.setItem('theme', 'dark');
            }
            updateToggleUI();
        });
    }
});
</script>
</head>
<body<?= isset($bodyPostId) ? ' data-post-id="' . (int)$bodyPostId . '"' : '' ?>>

<?php
$tzNow = new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca'));
$arDays = ['الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
$arMonths = [1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'ماي', 6 => 'يونيو', 7 => 'يوليوز', 8 => 'غشت', 9 => 'شتنبر', 10 => 'أكتوبر', 11 => 'نونبر', 12 => 'دجنبر'];
$todayArabic = $arDays[(int)$tzNow->format('w')] . ' ' . $tzNow->format('j') . ' ' . $arMonths[(int)$tzNow->format('n')] . ' ' . $tzNow->format('Y');
?>
<div class="topbar">
  <div class="topbar-inner">
  <span style="display:inline-flex;align-items:center;gap:6px;"><i data-lucide="calendar"></i> <?= htmlspecialchars($todayArabic) ?> — المغرب</span>
  <div style="display:flex; align-items:center; gap:14px;">
    <?php 
    $fb = trim(get_setting('social_facebook', ''));
    $tw = trim(get_setting('social_twitter', ''));
    $ig = trim(get_setting('social_instagram', ''));
    $yt = trim(get_setting('social_youtube', ''));
    $tg = (get_setting('social_telegram_enabled', '1') !== '0') ? trim(get_setting('social_telegram', '')) : '';
    $wa = (get_setting('social_whatsapp_enabled', '1') !== '0') ? trim(get_setting('social_whatsapp', '')) : '';
    $hasSocials = !empty($fb) || !empty($tw) || !empty($ig) || !empty($yt) || !empty($tg) || !empty($wa);
    ?>
    <?php if ($hasSocials): ?>
      <div class="topbar-socials">
        <span class="social-label">تابعنا:</span>
        <?php if (!empty($fb)): ?>
          <a href="<?= htmlspecialchars($fb) ?>" target="_blank" rel="noopener" title="فيسبوك" class="top-social-btn fb">
            <i class="fa-brands fa-facebook-f" style="font-size:16px;vertical-align:middle;"></i>
          </a>
        <?php endif; ?>
        <?php if (!empty($tw)): ?>
          <a href="<?= htmlspecialchars($tw) ?>" target="_blank" rel="noopener" title="تويتر / X" class="top-social-btn tw">
            <i class="fa-brands fa-twitter" style="font-size:16px;vertical-align:middle;"></i>
          </a>
        <?php endif; ?>
        <?php if (!empty($ig)): ?>
          <a href="<?= htmlspecialchars($ig) ?>" target="_blank" rel="noopener" title="انستغرام" class="top-social-btn ig">
            <i class="fa-brands fa-instagram" style="font-size:16px;vertical-align:middle;"></i>
          </a>
        <?php endif; ?>
        <?php if (!empty($yt)): ?>
          <a href="<?= htmlspecialchars($yt) ?>" target="_blank" rel="noopener" title="يوتيوب" class="top-social-btn yt">
            <i class="fa-brands fa-youtube" style="font-size:16px;vertical-align:middle;"></i>
          </a>
        <?php endif; ?>
        <?php if (!empty($tg)): ?>
          <a href="<?= htmlspecialchars($tg) ?>" target="_blank" rel="noopener" title="تلغرام" class="top-social-btn tg">
            <i class="fa-brands fa-telegram" style="font-size:16px;vertical-align:middle;"></i>
          </a>
        <?php endif; ?>
        <?php if (!empty($wa)): ?>
          <a href="<?= htmlspecialchars($wa) ?>" target="_blank" rel="noopener" title="واتساب" class="top-social-btn wa">
            <i class="fa-brands fa-whatsapp" style="font-size:16px;vertical-align:middle;"></i>
          </a>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <button id="theme-toggle" style="background:none; border:none; color:inherit; cursor:pointer; font-family:inherit; font-size:12px; display:flex; align-items:center; gap:6px; padding:0; outline:none;">
        <span id="theme-toggle-icon" style="display:inline-flex;align-items:center;"><i class="fa-solid fa-moon" style="font-size:16px;vertical-align:middle;"></i></span> <span id="theme-toggle-text">الوضع الداكن</span>
    </button>
  </div>
  </div>
</div>

<?php
$activeNavSlug = trim((string)($_GET['slug'] ?? ''), '/');
if (isset($category['slug'])) {
    $activeNavSlug = $category['slug'];
} elseif (isset($article['category_slug'])) {
    $activeNavSlug = $article['category_slug'];
}
?>
<header>
  <div class="header-inner">
    <a href="/" class="logo-img-wrapper">
      <?php $headerLogoUrl = trim(get_setting('site_logo', 'https://cdn.9sty.com/uploads/logo_akhbaralmghrib.svg')) ?: 'https://cdn.9sty.com/uploads/logo_akhbaralmghrib.svg'; ?>
      <img class="header-logo" src="<?= htmlspecialchars($headerLogoUrl) ?>" alt="<?= htmlspecialchars(get_setting('site_name', 'أخبار المغرب') ?: 'أخبار المغرب') ?>">
    </a>
    <nav class="desktop-nav" aria-label="الأقسام">
      <a href="/" class="<?= $activeNavSlug === '' ? 'active' : '' ?>">الرئيسية</a>
      <?php foreach ($navCategories as $nc): ?>
        <a href="/<?= htmlspecialchars($nc['slug']) ?>" class="<?= $activeNavSlug === $nc['slug'] ? 'active' : '' ?>"><?= htmlspecialchars($nc['name']) ?></a>
      <?php endforeach; ?>
    </nav>
    <button type="button" class="mobile-menu-btn" id="mobile-menu-open" aria-label="القائمة" aria-expanded="false">
      <i data-lucide="menu"></i>
      <span>الأقسام</span>
    </button>
  </div>
  <nav class="mobile-cat-strip" aria-label="تصفح الأقسام">
    <a href="/" class="<?= $activeNavSlug === '' ? 'active' : '' ?>">الرئيسية</a>
    <?php foreach ($navCategories as $nc): ?>
      <a href="/<?= htmlspecialchars($nc['slug']) ?>" class="<?= $activeNavSlug === $nc['slug'] ? 'active' : '' ?>"><?= htmlspecialchars($nc['name']) ?></a>
    <?php endforeach; ?>
  </nav>
</header>

<div class="mobile-drawer-backdrop" id="mobile-drawer-backdrop"></div>
<aside class="mobile-drawer" id="mobile-drawer" aria-label="قائمة الأقسام">
  <div class="mobile-drawer-head">
    <p class="mobile-drawer-title"><i data-lucide="layout-grid"></i> الأقسام</p>
    <button type="button" class="mobile-drawer-close" id="mobile-menu-close" aria-label="إغلاق">×</button>
  </div>
  <nav class="mobile-drawer-nav">
    <a href="/" class="<?= $activeNavSlug === '' ? 'active' : '' ?>">
      <span>الرئيسية</span>
    </a>
    <?php foreach ($navCategories as $nc): ?>
      <a href="/<?= htmlspecialchars($nc['slug']) ?>" class="<?= $activeNavSlug === $nc['slug'] ? 'active' : '' ?>">
        <span><?= htmlspecialchars($nc['name']) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>
</aside>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var openBtn = document.getElementById('mobile-menu-open');
  var closeBtn = document.getElementById('mobile-menu-close');
  var drawer = document.getElementById('mobile-drawer');
  var backdrop = document.getElementById('mobile-drawer-backdrop');
  if (!openBtn || !drawer || !backdrop) return;
  function openDrawer() {
    drawer.classList.add('open');
    backdrop.classList.add('open');
    openBtn.setAttribute('aria-expanded', 'true');
    document.body.style.overflow = 'hidden';
  }
  function closeDrawer() {
    drawer.classList.remove('open');
    backdrop.classList.remove('open');
    openBtn.setAttribute('aria-expanded', 'false');
    document.body.style.overflow = '';
  }
  openBtn.addEventListener('click', openDrawer);
  if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
  backdrop.addEventListener('click', closeDrawer);
});
</script>

<?php
$tickerPosts = [];
try {
    $tickerPosts = $pdo->query("
        SELECT id, title, slug, short_code FROM news_posts
        WHERE status = 'published' AND deleted_at IS NULL
          AND (post_type = 'article' OR post_type IS NULL OR post_type = '')
        ORDER BY id DESC
        LIMIT 5
    ")->fetchAll();
} catch (Exception $e) {}
?>
<?php if (!empty($showTicker) && !empty($tickerPosts)): ?>
<div class="ticker-wrap">
<div class="ticker">
  <span class="tag"><i data-lucide="zap"></i> عاجل</span>
  <div class="ticker-container">
    <?php foreach ($tickerPosts as $index => $post): ?>
      <a href="/<?= htmlspecialchars($post['slug'] ?: $post['id']) ?>" 
         class="ticker-item <?= $index === 0 ? 'active' : '' ?>">
         <?= htmlspecialchars($post['title']) ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var items = document.querySelectorAll('.ticker-item');
    if (items.length > 1) {
        var current = 0;
        setInterval(function() {
            items[current].classList.remove('active');
            current = (current + 1) % items.length;
            items[current].classList.add('active');
        }, 4000);
    }
});
</script>
<?php endif; ?>

<div class="wrap">
