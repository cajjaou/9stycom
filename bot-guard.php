<?php
/**
 * bot-guard.php — Real-time Bot Detection, Filtering, Malicious Bot Blocking & Human Visit Tracker.
 *
 * Responsibilities:
 *  1) Ensure analytics & bot-protection tables exist (`site_visits`, `bot_logs`, `bot_rules`).
 *  2) Classify incoming requests into: human | good_bot | suspicious_bot | malicious_bot.
 *  3) Block malicious bots / exploit probes / abusive scrapers immediately (HTTP 403/429).
 *  4) Log all bot entrances (both allowed good bots and blocked malicious bots) so the dashboard
 *     clearly shows which bots entered the site and what was blocked.
 *  5) Track genuine human visits in `site_visits` (home, articles, short posts, categories, short links)
 *     so daily visitors and per-asset visits are 100% bot-free.
 */

if (defined('BOT_GUARD_LOADED')) {
    return;
}
define('BOT_GUARD_LOADED', true);

/**
 * Ensure `site_visits`, `bot_logs`, `bot_rules` tables and legacy `is_bot` columns exist.
 */
function bot_guard_ensure_schema(PDO $pdo): void
{
    static $migrated = false;
    if ($migrated) {
        return;
    }
    $migrated = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `site_visits` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `visit_date` DATE NOT NULL,
              `visitor_hash` CHAR(64) NOT NULL,
              `page_type` ENUM('home','article','short_post','category','short_link','other') NOT NULL DEFAULT 'other',
              `post_id` INT UNSIGNED DEFAULT NULL,
              `short_code` VARCHAR(50) DEFAULT NULL,
              `category_id` INT UNSIGNED DEFAULT NULL,
              `page_url` VARCHAR(500) DEFAULT NULL,
              `referer` VARCHAR(500) DEFAULT NULL,
              `source_domain` VARCHAR(120) DEFAULT NULL,
              `device_type` ENUM('mobile','tablet','desktop') NOT NULL DEFAULT 'desktop',
              `browser` VARCHAR(50) DEFAULT NULL,
              `os` VARCHAR(50) DEFAULT NULL,
              `country` VARCHAR(100) DEFAULT NULL,
              `city` VARCHAR(100) DEFAULT NULL,
              `ip_address` VARCHAR(45) DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_sv_visit_date` (`visit_date`),
              KEY `idx_sv_page_type_date` (`page_type`, `visit_date`),
              KEY `idx_sv_post_date` (`post_id`, `visit_date`),
              KEY `idx_sv_short_code_date` (`short_code`, `visit_date`),
              KEY `idx_sv_visitor_date` (`visitor_hash`, `visit_date`),
              KEY `idx_sv_source_date` (`source_domain`, `visit_date`),
              KEY `idx_sv_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `bot_logs` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `visit_date` DATE NOT NULL,
              `bot_name` VARCHAR(100) NOT NULL,
              `bot_category` VARCHAR(40) NOT NULL DEFAULT 'unknown_bot',
              `classification` ENUM('good_bot','suspicious_bot','malicious_bot') NOT NULL DEFAULT 'good_bot',
              `action_taken` ENUM('allowed','blocked') NOT NULL DEFAULT 'allowed',
              `block_reason` VARCHAR(255) DEFAULT NULL,
              `ip_address` VARCHAR(45) NOT NULL,
              `user_agent` VARCHAR(500) DEFAULT NULL,
              `request_uri` VARCHAR(500) DEFAULT NULL,
              `referer` VARCHAR(500) DEFAULT NULL,
              `http_method` VARCHAR(10) DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_bl_visit_date` (`visit_date`),
              KEY `idx_bl_classification` (`classification`),
              KEY `idx_bl_action` (`action_taken`),
              KEY `idx_bl_bot_name` (`bot_name`),
              KEY `idx_bl_ip` (`ip_address`),
              KEY `idx_bl_created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `bot_rules` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `rule_type` ENUM('ip','ua_pattern','bot_name') NOT NULL,
              `pattern` VARCHAR(255) NOT NULL,
              `action` ENUM('block','allow') NOT NULL DEFAULT 'block',
              `note` VARCHAR(255) DEFAULT NULL,
              `hits` INT UNSIGNED NOT NULL DEFAULT 0,
              `is_active` TINYINT(1) NOT NULL DEFAULT 1,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_bot_rule` (`rule_type`, `pattern`),
              KEY `idx_bot_rules_active` (`is_active`, `rule_type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('[bot-guard schema] ' . $e->getMessage());
    }

    // Add is_bot + bot_name columns to legacy tracking tables if missing
    foreach (['news_tracking', 'jb_promo_clicks'] as $tbl) {
        try {
            $pdo->query("SELECT is_bot FROM `$tbl` LIMIT 1");
        } catch (Throwable $e) {
            try {
                $pdo->exec("ALTER TABLE `$tbl` ADD COLUMN `is_bot` TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN `bot_name` VARCHAR(100) DEFAULT NULL, ADD INDEX `idx_{$tbl}_is_bot` (`is_bot`)");
            } catch (Throwable $ex) {
            }
        }
    }

    // Add placement column to jb_promo_clicks so dashboard knows exact click slot
    try {
        $pdo->query("SELECT placement FROM `jb_promo_clicks` LIMIT 1");
    } catch (Throwable $e) {
        try {
            $pdo->exec("ALTER TABLE `jb_promo_clicks` ADD COLUMN `placement` VARCHAR(40) NOT NULL DEFAULT 'unknown' AFTER `post_id`, ADD INDEX `idx_jbpc_placement` (`placement`)");
        } catch (Throwable $ex) {
        }
    }

    // Seed default bot-guard settings if not yet present
    try {
        $defaults = [
            'bot_guard_enabled'       => '1',
            'bot_block_malicious'     => '1',
            'bot_block_scrapers'      => '1',
            'bot_rate_limit_per_min'  => '90',
            'bot_auto_block_on_probe' => '1',
        ];
        $chk = $pdo->prepare("SELECT 1 FROM settings WHERE setting_key = ? LIMIT 1");
        $ins = $pdo->prepare("INSERT IGNORE INTO settings (setting_key, setting_value) VALUES (?, ?)");
        foreach ($defaults as $k => $v) {
            $chk->execute([$k]);
            if (!$chk->fetch()) {
                $ins->execute([$k, $v]);
            }
        }
    } catch (Throwable $e) {
    }
}

/**
 * Resolve real client IP behind Cloudflare / reverse proxies.
 */
function bot_guard_client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $hdr) {
        if (!empty($_SERVER[$hdr])) {
            $raw = trim((string) $_SERVER[$hdr]);
            $ip = trim(explode(',', $raw)[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return substr($ip, 0, 45);
            }
        }
    }
    return '0.0.0.0';
}

/**
 * SQL WHERE fragment to exclude bots from legacy `news_tracking` and `jb_promo_clicks` queries.
 */
function bot_sql_exclude_condition(string $alias = ''): string
{
    $p = $alias !== '' ? rtrim($alias, '.') . '.' : '';
    $patterns = [
        '%Mediapartners-Google%',
        '%Googlebot%',
        '%AdsBot-Google%',
        '%Google-InspectionTool%',
        '%Bingbot%',
        '%msnbot%',
        '%DuckDuckBot%',
        '%Applebot%',
        '%YandexBot%',
        '%Baiduspider%',
        '%facebookexternalhit%',
        '%Facebot%',
        '%Twitterbot%',
        '%WhatsApp%',
        '%TelegramBot%',
        '%LinkedInBot%',
        '%Pinterest%',
        '%Discordbot%',
        '%Slackbot%',
        '%AhrefsBot%',
        '%SemrushBot%',
        '%MJ12bot%',
        '%DotBot%',
        '%BLEXBot%',
        '%Bytespider%',
        '%PetalBot%',
        '%GPTBot%',
        '%CCBot%',
        '%ClaudeBot%',
        '%DataForSeoBot%',
        '%SeznamBot%',
        '%Sogou%',
        '%python-requests%',
        '%python-urllib%',
        '%curl/%',
        '%Wget/%',
        '%Scrapy%',
        '%go-http-client%',
        '%libwww-perl%',
        '%HeadlessChrome%',
        '%Puppeteer%',
        '%Playwright%',
        '%Selenium%',
        '%PhantomJS%',
        '%sqlmap%',
        '%nikto%',
        '%nuclei%',
        '%crawler%',
        '%spider%',
        '%UptimeRobot%',
    ];

    $likes = [];
    foreach ($patterns as $pat) {
        $likes[] = "{$p}user_agent NOT LIKE '{$pat}'";
    }
    $uaCond = "({$p}user_agent IS NULL OR ({$p}user_agent != '' AND " . implode(' AND ', $likes) . "))";
    return "(COALESCE({$p}is_bot, 0) = 0 AND $uaCond)";
}

/**
 * Classify a User-Agent string into human / good_bot / suspicious_bot / malicious_bot.
 */
function bot_guard_classify_ua(string $ua, bool $blockScrapers = true): array
{
    $uaTrim = trim($ua);
    $uaLower = strtolower($uaTrim);

    if ($uaTrim === '' || strlen($uaTrim) < 8) {
        return [
            'is_bot'         => true,
            'bot_name'       => 'Empty / Missing UA',
            'bot_category'   => 'unknown_bot',
            'classification' => 'malicious_bot',
            'reason'         => 'طلب بدون User-Agent صالح',
        ];
    }

    // 1) Security scanners, exploit tools & vulnerability probes (always malicious)
    $scanners = [
        'sqlmap'       => 'SQLMap Scanner',
        'nikto'        => 'Nikto Scanner',
        'nmap'         => 'Nmap Scanner',
        'masscan'      => 'Masscan Scanner',
        'zgrab'        => 'ZGrab Scanner',
        'acunetix'     => 'Acunetix Scanner',
        'nessus'       => 'Nessus Scanner',
        'openvas'      => 'OpenVAS Scanner',
        'wpscan'       => 'WPScan',
        'dirbuster'    => 'DirBuster',
        'gobuster'     => 'Gobuster',
        'feroxbuster'  => 'Feroxbuster',
        'ffuf'         => 'FFUF Fuzzer',
        'nuclei'       => 'Nuclei Scanner',
        'hydra'        => 'Hydra Brute',
        'havij'        => 'Havij SQLi',
        'arachni'      => 'Arachni Scanner',
        'netsparker'   => 'Netsparker',
        'burp'         => 'Burp Suite',
        'jaeles'       => 'Jaeles Scanner',
        'projectdiscovery' => 'ProjectDiscovery',
        'censysinspect'=> 'Censys Scanner',
        'shodan'       => 'Shodan Scanner',
    ];
    foreach ($scanners as $sig => $name) {
        if (strpos($uaLower, $sig) !== false) {
            return [
                'is_bot'         => true,
                'bot_name'       => $name,
                'bot_category'   => 'security_scanner',
                'classification' => 'malicious_bot',
                'reason'         => 'أداة فحص ثغرات أو هجوم إلكتروني',
            ];
        }
    }

    // 2) Headless / Browser automation frameworks (usually automated scrapers/bots)
    $headless = [
        'headlesschrome' => 'Headless Chrome',
        'phantomjs'      => 'PhantomJS',
        'puppeteer'      => 'Puppeteer',
        'playwright'     => 'Playwright',
        'selenium'       => 'Selenium WebDriver',
        'webdriver'      => 'WebDriver Automation',
        'slimerjs'       => 'SlimerJS',
        'casperjs'       => 'CasperJS',
    ];
    foreach ($headless as $sig => $name) {
        if (strpos($uaLower, $sig) !== false) {
            return [
                'is_bot'         => true,
                'bot_name'       => $name,
                'bot_category'   => 'headless_browser',
                'classification' => 'malicious_bot',
                'reason'         => 'متصفح آلي بدون واجهة (Headless Scraper)',
            ];
        }
    }

    // 3) Good Bots: Search engines, Ad crawlers, Social link previews, Monitoring
    $goodBots = [
        'mediapartners-google'   => ['Mediapartners-Google', 'ad_crawler'],
        'adsbot-google'          => ['AdsBot-Google', 'ad_crawler'],
        'google-inspectiontool'  => ['Google InspectionTool', 'search_engine'],
        'storebot-google'        => ['Google Storebot', 'search_engine'],
        'googleother'            => ['GoogleOther', 'search_engine'],
        'googlebot'              => ['Googlebot', 'search_engine'],
        'bingbot'                => ['Bingbot', 'search_engine'],
        'msnbot'                 => ['MSNBot', 'search_engine'],
        'duckduckbot'            => ['DuckDuckBot', 'search_engine'],
        'applebot'               => ['Applebot', 'search_engine'],
        'yandexbot'              => ['YandexBot', 'search_engine'],
        'baiduspider'            => ['Baiduspider', 'search_engine'],
        'qwantify'               => ['Qwantify', 'search_engine'],
        'facebookexternalhit'    => ['Facebook Preview', 'social_preview'],
        'facebot'                => ['Facebot', 'social_preview'],
        'meta-externalagent'     => ['Meta ExternalAgent', 'social_preview'],
        'twitterbot'             => ['Twitter / X Bot', 'social_preview'],
        'whatsapp'               => ['WhatsApp Preview', 'social_preview'],
        'telegrambot'            => ['TelegramBot', 'social_preview'],
        'linkedinbot'            => ['LinkedInBot', 'social_preview'],
        'pinterest'              => ['Pinterest Bot', 'social_preview'],
        'discordbot'             => ['Discordbot', 'social_preview'],
        'slackbot'               => ['Slackbot', 'social_preview'],
        'snapchat'               => ['Snapchat Bot', 'social_preview'],
        'viber'                  => ['Viber Preview', 'social_preview'],
        'skypeuripreview'        => ['Skype Preview', 'social_preview'],
        'uptimerobot'            => ['UptimeRobot', 'search_engine'],
        'pingdom'                => ['Pingdom Monitor', 'search_engine'],
    ];
    foreach ($goodBots as $sig => [$name, $cat]) {
        if (strpos($uaLower, $sig) !== false) {
            return [
                'is_bot'         => true,
                'bot_name'       => $name,
                'bot_category'   => $cat,
                'classification' => 'good_bot',
                'reason'         => 'بوت موثوق (محرك بحث / معاينة روابط)',
            ];
        }
    }

    // 4) Aggressive SEO & AI Scrapers
    $scrapers = [
        'ahrefsbot'      => ['AhrefsBot', 'seo_scraper'],
        'semrushbot'     => ['SemrushBot', 'seo_scraper'],
        'mj12bot'        => ['MJ12bot', 'seo_scraper'],
        'dotbot'         => ['DotBot', 'seo_scraper'],
        'blexbot'        => ['BLEXBot', 'seo_scraper'],
        'megaindex'      => ['MegaIndex', 'seo_scraper'],
        'dataforseobot'  => ['DataForSeoBot', 'seo_scraper'],
        'barkrowler'     => ['Barkrowler', 'seo_scraper'],
        'seekport'       => ['SeekportBot', 'seo_scraper'],
        'serpstatbot'    => ['SerpStatBot', 'seo_scraper'],
        'rogerbot'       => ['Rogerbot', 'seo_scraper'],
        'seznambot'      => ['SeznamBot', 'seo_scraper'],
        'sogou'          => ['Sogou Spider', 'seo_scraper'],
        'petalbot'       => ['PetalBot', 'ai_scraper'],
        'bytespider'     => ['Bytespider (TikTok)', 'ai_scraper'],
        'gptbot'         => ['GPTBot (OpenAI)', 'ai_scraper'],
        'oai-searchbot'  => ['OAI-SearchBot', 'ai_scraper'],
        'chatgpt-user'   => ['ChatGPT-User', 'ai_scraper'],
        'claudebot'      => ['ClaudeBot', 'ai_scraper'],
        'anthropic-ai'   => ['Anthropic AI', 'ai_scraper'],
        'ccbot'          => ['CCBot (CommonCrawl)', 'ai_scraper'],
        'omgili'         => ['Omgili Bot', 'ai_scraper'],
        'perplexitybot'  => ['PerplexityBot', 'ai_scraper'],
        'amazonbot'      => ['Amazonbot', 'ai_scraper'],
    ];
    foreach ($scrapers as $sig => [$name, $cat]) {
        if (strpos($uaLower, $sig) !== false) {
            return [
                'is_bot'         => true,
                'bot_name'       => $name,
                'bot_category'   => $cat,
                'classification' => $blockScrapers ? 'malicious_bot' : 'suspicious_bot',
                'reason'         => $blockScrapers ? 'بوت سحب محتوى/ذكاء اصطناعي محظور' : 'بوت سحب محتوى (AI/SEO Scraper)',
            ];
        }
    }

    // 5) CLI / Scripted HTTP clients
    $cliTools = [
        'curl/'           => 'cURL',
        'wget/'           => 'Wget',
        'python-requests' => 'Python Requests',
        'python-urllib'   => 'Python urllib',
        'python-httpx'    => 'Python HTTPX',
        'aiohttp'         => 'Python aiohttp',
        'pycurl'          => 'PycURL',
        'go-http-client'  => 'Go-http-client',
        'libwww-perl'     => 'Libwww-Perl',
        'lwp-trivial'     => 'LWP-Trivial',
        'mechanize'       => 'Mechanize',
        'scrapy'          => 'Scrapy',
        'guzzlehttp'      => 'GuzzleHttp',
        'axios/'          => 'Axios Script',
        'node-fetch'      => 'Node-fetch',
        'undici'          => 'Node Undici',
        'httrack'         => 'HTTrack Copier',
        'webcopier'       => 'WebCopier',
        'offline explorer'=> 'Offline Explorer',
    ];
    foreach ($cliTools as $sig => $name) {
        if (strpos($uaLower, $sig) !== false) {
            return [
                'is_bot'         => true,
                'bot_name'       => $name,
                'bot_category'   => 'cli_tool',
                'classification' => 'malicious_bot',
                'reason'         => 'أداة برمجية لسحب الموقع تلقائياً',
            ];
        }
    }

    // 6) Generic bot / crawler / spider detection (careful not to match legitimate phones)
    if (preg_match('/\b([a-z0-9_-]*(?:bot|crawler|spider|scraper|fetcher))[\/\s;)]/i', $uaTrim, $m)) {
        // Guard against weird false positives like "cubot" or "robot" browser skin if ever any
        $candidate = $m[1];
        $falsePositives = ['cubot', 'robot', 'about', 'boot'];
        if (!in_array(strtolower($candidate), $falsePositives, true)) {
            return [
                'is_bot'         => true,
                'bot_name'       => substr($candidate, 0, 80),
                'bot_category'   => 'unknown_bot',
                'classification' => 'suspicious_bot',
                'reason'         => 'زاحف غير مصنف (Generic Bot/Crawler)',
            ];
        }
    }

    return [
        'is_bot'         => false,
        'bot_name'       => '',
        'bot_category'   => 'human',
        'classification' => 'human',
        'reason'         => '',
    ];
}

/**
 * Detect malicious URI probes / exploit attempts even if UA is spoofed.
 */
function bot_guard_detect_probe(string $uri): ?string
{
    if ($uri === '') {
        return null;
    }
    $decoded = strtolower(rawurldecode($uri));
    $probePatterns = [
        'wp-login.php'   => 'محاولة دخول WordPress (wp-login)',
        'wp-admin'       => 'فحص مسار WordPress (wp-admin)',
        'wp-content/'    => 'فحص إضافات WordPress',
        'xmlrpc.php'     => 'استغلال xmlrpc.php',
        '/.env'          => 'محاولة قراءة ملف البيئة (.env)',
        '/.git'          => 'محاولة الوصول لمستودع Git',
        'phpmyadmin'     => 'فحص لوحة phpMyAdmin',
        'eval-stdin.php' => 'محاولة تنفيذ كود (PHPUnit exploit)',
        '/etc/passwd'    => 'محاولة قراءة ملفات النظام (LFI)',
        '../'            => 'محاولة اختراق مسارات (Path Traversal)',
        '..\\'           => 'محاولة اختراق مسارات (Path Traversal)',
        'union select'   => 'محاولة حقن SQL (SQL Injection)',
        'union+select'   => 'محاولة حقن SQL (SQL Injection)',
        '<script'        => 'محاولة حقن XSS',
        'base64_decode(' => 'محاولة حقن كود خبيث',
        'shell.php'      => 'فحص ملفات Shell خبيثة',
        'c99.php'        => 'فحص ملفات Shell خبيثة',
        'r57.php'        => 'فحص ملفات Shell خبيثة',
    ];
    foreach ($probePatterns as $pat => $reason) {
        if (strpos($decoded, $pat) !== false) {
            return $reason;
        }
    }
    return null;
}

/**
 * Lightweight file-based per-IP sliding 60-second rate limiter.
 */
function bot_guard_check_rate_limit(string $ip, int $limitPerMin): bool
{
    if ($limitPerMin <= 0 || $ip === '127.0.0.1' || $ip === '::1') {
        return false;
    }
    $dir = __DIR__ . '/cache/ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }

    $bucket = (int) floor(time() / 60);
    $file = $dir . '/' . md5($ip . '_' . $bucket) . '.cnt';
    $count = 1;
    if (is_file($file)) {
        $count = (int) @file_get_contents($file) + 1;
    }
    @file_put_contents($file, (string) $count, LOCK_EX);

    // Opportunistic cleanup (1% of requests)
    if (mt_rand(1, 100) === 1) {
        foreach (@glob($dir . '/*.cnt') ?: [] as $f) {
            if (@filemtime($f) < time() - 180) {
                @unlink($f);
            }
        }
    }

    return $count > $limitPerMin;
}

/**
 * Log bot event into `bot_logs`.
 */
function bot_guard_log_bot(PDO $pdo, array $info): void
{
    try {
        $stmt = $pdo->prepare("
            INSERT INTO bot_logs
                (visit_date, bot_name, bot_category, classification, action_taken, block_reason, ip_address, user_agent, request_uri, referer, http_method)
            VALUES (CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            substr((string) ($info['bot_name'] ?? 'Unknown Bot'), 0, 100),
            substr((string) ($info['bot_category'] ?? 'unknown_bot'), 0, 40),
            $info['classification'] ?? 'good_bot',
            $info['action_taken'] ?? 'allowed',
            isset($info['reason']) ? substr((string) $info['reason'], 0, 255) : null,
            substr((string) ($info['ip'] ?? '0.0.0.0'), 0, 45),
            substr((string) ($info['ua'] ?? ''), 0, 500),
            substr((string) ($info['uri'] ?? ''), 0, 500),
            substr((string) ($info['referer'] ?? ''), 0, 500),
            substr((string) ($info['method'] ?? 'GET'), 0, 10),
        ]);
    } catch (Throwable $e) {
        error_log('[bot-guard log] ' . $e->getMessage());
    }
}

/**
 * Send HTTP 403 / 429 block response and terminate.
 */
function bot_guard_send_block_response(string $reason, bool $asJson = false, int $httpCode = 403): void
{
    http_response_code($httpCode);
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    if ($asJson || (isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'blocked' => true,
            'message' => 'Access denied by security filter.',
            'reason'  => $reason,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: text/html; charset=utf-8');
    $safeReason = htmlspecialchars($reason, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex,nofollow">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>403 — تم منع الوصول</title>
<style>
  body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0f172a;color:#e2e8f0;font-family:system-ui,-apple-system,sans-serif;padding:24px;}
  .box{max-width:460px;background:#1e293b;border:1px solid #334155;border-radius:16px;padding:28px;text-align:center;box-shadow:0 20px 45px rgba(0,0,0,.35);}
  .code{font-size:48px;font-weight:800;color:#f87171;margin:0 0 8px;}
  h1{font-size:19px;margin:0 0 10px;color:#fff;}
  p{font-size:14px;color:#94a3b8;line-height:1.7;margin:0;}
  .tag{display:inline-block;margin-top:16px;padding:6px 12px;border-radius:999px;background:rgba(248,113,113,.15);color:#fca5a5;font-size:12px;}
</style>
</head>
<body>
  <div class="box">
    <div class="code">{$httpCode}</div>
    <h1>تم حظر الطلب بواسطة نظام الحماية</h1>
    <p>تم رصد نشاط آلي أو طلب غير مصرح به ومنعه تلقائياً من الوصول إلى الموقع.</p>
    <div class="tag">{$safeReason}</div>
  </div>
</body>
</html>
HTML;
    exit;
}

/**
 * Inspect the current request, block malicious bots, log allowed bots, and return result.
 * Stores result globally so helper functions like `bot_guard_is_human()` work anywhere.
 */
function bot_guard_enforce(PDO $pdo, array $opts = []): array
{
    if (isset($GLOBALS['__bot_guard_result'])) {
        return $GLOBALS['__bot_guard_result'];
    }

    bot_guard_ensure_schema($pdo);

    $ip = bot_guard_client_ip();
    $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    $uri = substr((string) ($_SERVER['REQUEST_URI'] ?? '/'), 0, 500);
    $referer = substr((string) ($_SERVER['HTTP_REFERER'] ?? ''), 0, 500);
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $asJson = !empty($opts['json']);

    // Allow internal localhost / container healthchecks untouched
    $uaLower = strtolower($ua);
    if (
        $ip === '127.0.0.1' || $ip === '::1' ||
        strpos($uaLower, 'kube-probe') !== false ||
        strpos($uaLower, 'elb-healthchecker') !== false
    ) {
        return $GLOBALS['__bot_guard_result'] = [
            'is_human'       => false,
            'is_bot'         => true,
            'bot_name'       => 'Internal Healthcheck',
            'bot_category'   => 'internal',
            'classification' => 'good_bot',
            'action_taken'   => 'allowed',
            'ip'             => $ip,
            'ua'             => $ua,
        ];
    }

    // Load settings
    $enabled         = function_exists('get_setting') ? (get_setting('bot_guard_enabled', '1') === '1') : true;
    $blockMalicious  = function_exists('get_setting') ? (get_setting('bot_block_malicious', '1') === '1') : true;
    $blockScrapers   = function_exists('get_setting') ? (get_setting('bot_block_scrapers', '1') === '1') : true;
    $rateLimitPerMin = function_exists('get_setting') ? (int) get_setting('bot_rate_limit_per_min', '90') : 90;
    $autoBlockProbe  = function_exists('get_setting') ? (get_setting('bot_auto_block_on_probe', '1') === '1') : true;

    if (!$enabled) {
        return $GLOBALS['__bot_guard_result'] = [
            'is_human'       => true,
            'is_bot'         => false,
            'bot_name'       => '',
            'bot_category'   => 'human',
            'classification' => 'human',
            'action_taken'   => 'allowed',
            'ip'             => $ip,
            'ua'             => $ua,
        ];
    }

    // 1) Check DB manual rules (`bot_rules`)
    try {
        $rules = $pdo->query("SELECT id, rule_type, pattern, action, note FROM bot_rules WHERE is_active = 1")->fetchAll();
        foreach ($rules as $rule) {
            $matched = false;
            if ($rule['rule_type'] === 'ip' && strcasecmp($rule['pattern'], $ip) === 0) {
                $matched = true;
            } elseif (($rule['rule_type'] === 'ua_pattern' || $rule['rule_type'] === 'bot_name') && $rule['pattern'] !== '' && stripos($ua, $rule['pattern']) !== false) {
                $matched = true;
            }

            if ($matched) {
                try {
                    $pdo->prepare("UPDATE bot_rules SET hits = hits + 1 WHERE id = ?")->execute([$rule['id']]);
                } catch (Throwable $e) {
                }

                if ($rule['action'] === 'block') {
                    $reason = $rule['note'] ?: ('محظور بقاعدة يدوية: ' . $rule['pattern']);
                    $logData = [
                        'bot_name'       => $rule['rule_type'] === 'ip' ? ('Blocked IP ' . $ip) : $rule['pattern'],
                        'bot_category'   => 'custom_block',
                        'classification' => 'malicious_bot',
                        'action_taken'   => 'blocked',
                        'reason'         => $reason,
                        'ip'             => $ip,
                        'ua'             => $ua,
                        'uri'            => $uri,
                        'referer'        => $referer,
                        'method'         => $method,
                    ];
                    bot_guard_log_bot($pdo, $logData);
                    bot_guard_send_block_response($reason, $asJson, 403);
                } else {
                    // Explicit allow rule — still detect if it's a known good bot so it doesn't inflate human stats
                    $uaCheck = bot_guard_classify_ua($ua, false);
                    if ($uaCheck['is_bot']) {
                        bot_guard_log_bot($pdo, [
                            'bot_name'       => $uaCheck['bot_name'],
                            'bot_category'   => $uaCheck['bot_category'],
                            'classification' => 'good_bot',
                            'action_taken'   => 'allowed',
                            'reason'         => 'مسموح بقاعدة يدوية',
                            'ip'             => $ip,
                            'ua'             => $ua,
                            'uri'            => $uri,
                            'referer'        => $referer,
                            'method'         => $method,
                        ]);
                        return $GLOBALS['__bot_guard_result'] = [
                            'is_human'       => false,
                            'is_bot'         => true,
                            'bot_name'       => $uaCheck['bot_name'],
                            'bot_category'   => $uaCheck['bot_category'],
                            'classification' => 'good_bot',
                            'action_taken'   => 'allowed',
                            'ip'             => $ip,
                            'ua'             => $ua,
                        ];
                    }
                    return $GLOBALS['__bot_guard_result'] = [
                        'is_human'       => true,
                        'is_bot'         => false,
                        'bot_name'       => '',
                        'bot_category'   => 'human',
                        'classification' => 'human',
                        'action_taken'   => 'allowed',
                        'ip'             => $ip,
                        'ua'             => $ua,
                    ];
                }
            }
        }
    } catch (Throwable $e) {
    }

    // 2) Check Exploit / Vulnerability URI Probes
    $probeReason = bot_guard_detect_probe($uri);
    if ($probeReason !== null) {
        if ($autoBlockProbe && $ip !== '0.0.0.0') {
            try {
                $pdo->prepare("
                    INSERT IGNORE INTO bot_rules (rule_type, pattern, action, note, hits, is_active)
                    VALUES ('ip', ?, 'block', ?, 1, 1)
                ")->execute([$ip, 'حظر تلقائي: ' . $probeReason]);
            } catch (Throwable $e) {
            }
        }
        bot_guard_log_bot($pdo, [
            'bot_name'       => 'Exploit Probe',
            'bot_category'   => 'spam_probe',
            'classification' => 'malicious_bot',
            'action_taken'   => 'blocked',
            'reason'         => $probeReason,
            'ip'             => $ip,
            'ua'             => $ua,
            'uri'            => $uri,
            'referer'        => $referer,
            'method'         => $method,
        ]);
        bot_guard_send_block_response($probeReason, $asJson, 403);
    }

    // 3) Classify User-Agent
    $res = bot_guard_classify_ua($ua, $blockScrapers);

    if ($res['classification'] === 'malicious_bot' && $blockMalicious) {
        bot_guard_log_bot($pdo, [
            'bot_name'       => $res['bot_name'],
            'bot_category'   => $res['bot_category'],
            'classification' => 'malicious_bot',
            'action_taken'   => 'blocked',
            'reason'         => $res['reason'],
            'ip'             => $ip,
            'ua'             => $ua,
            'uri'            => $uri,
            'referer'        => $referer,
            'method'         => $method,
        ]);
        bot_guard_send_block_response($res['reason'], $asJson, 403);
    }

    // 4) Rate limit check for non-good-bots
    if ($res['classification'] !== 'good_bot' && empty($opts['skip_rate_limit'])) {
        if (bot_guard_check_rate_limit($ip, $rateLimitPerMin)) {
            $rlReason = "تجاوز حد الطلبات ({$rateLimitPerMin}/دقيقة)";
            bot_guard_log_bot($pdo, [
                'bot_name'       => $res['is_bot'] ? $res['bot_name'] : 'Rate-Limit Flood',
                'bot_category'   => 'spam_probe',
                'classification' => 'malicious_bot',
                'action_taken'   => 'blocked',
                'reason'         => $rlReason,
                'ip'             => $ip,
                'ua'             => $ua,
                'uri'            => $uri,
                'referer'        => $referer,
                'method'         => $method,
            ]);
            bot_guard_send_block_response($rlReason, $asJson, 429);
        }
    }

    // 5) Log allowed bots (good_bot or unblocked suspicious_bot)
    if ($res['is_bot']) {
        bot_guard_log_bot($pdo, [
            'bot_name'       => $res['bot_name'],
            'bot_category'   => $res['bot_category'],
            'classification' => $res['classification'],
            'action_taken'   => 'allowed',
            'reason'         => $res['reason'],
            'ip'             => $ip,
            'ua'             => $ua,
            'uri'            => $uri,
            'referer'        => $referer,
            'method'         => $method,
        ]);
    }

    return $GLOBALS['__bot_guard_result'] = [
        'is_human'       => !$res['is_bot'],
        'is_bot'         => $res['is_bot'],
        'bot_name'       => $res['bot_name'],
        'bot_category'   => $res['bot_category'],
        'classification' => $res['classification'],
        'action_taken'   => 'allowed',
        'ip'             => $ip,
        'ua'             => $ua,
    ];
}

function bot_guard_is_human(): bool
{
    return (bool) ($GLOBALS['__bot_guard_result']['is_human'] ?? true);
}

function bot_guard_is_bot(): bool
{
    return (bool) ($GLOBALS['__bot_guard_result']['is_bot'] ?? false);
}

function bot_guard_detect_device(string $ua): string
{
    $l = strtolower($ua);
    if (preg_match('/ipad|tablet|kindle|playbook/', $l)) {
        return 'tablet';
    }
    if (preg_match('/mobile|android|iphone|ipod|blackberry|windows phone/', $l)) {
        return 'mobile';
    }
    return 'desktop';
}

function bot_guard_detect_browser(string $ua): string
{
    $l = strtolower($ua);
    if (strpos($l, 'edg/') !== false) return 'Edge';
    if (strpos($l, 'opr/') !== false || strpos($l, 'opera') !== false) return 'Opera';
    if (strpos($l, 'samsungbrowser') !== false) return 'Samsung';
    if (strpos($l, 'firefox') !== false) return 'Firefox';
    if (strpos($l, 'chrome') !== false || strpos($l, 'crios') !== false) return 'Chrome';
    if (strpos($l, 'safari') !== false) return 'Safari';
    return 'Other';
}

function bot_guard_detect_os(string $ua): string
{
    $l = strtolower($ua);
    if (strpos($l, 'android') !== false) return 'Android';
    if (strpos($l, 'iphone') !== false || strpos($l, 'ipad') !== false || strpos($l, 'ipod') !== false) return 'iOS';
    if (strpos($l, 'windows') !== false) return 'Windows';
    if (strpos($l, 'mac os') !== false || strpos($l, 'macintosh') !== false) return 'macOS';
    if (strpos($l, 'linux') !== false) return 'Linux';
    return 'Other';
}

function bot_guard_extract_source(?string $referer): string
{
    $ref = trim((string) $referer);
    if ($ref === '') {
        return 'direct';
    }
    $host = strtolower((string) parse_url($ref, PHP_URL_HOST));
    if ($host === '') {
        return 'direct';
    }
    $host = preg_replace('/^www\./', '', $host);
    if (strpos($host, '9sty.com') !== false) {
        return 'internal';
    }
    if (strpos($host, 'facebook.') !== false || strpos($host, 'fb.com') !== false || strpos($host, 'm.facebook.') !== false || strpos($host, 'lm.facebook.') !== false) {
        return 'facebook';
    }
    if (strpos($host, 'google.') !== false) {
        return 'google';
    }
    if (strpos($host, 'instagram.') !== false) {
        return 'instagram';
    }
    if (strpos($host, 'whatsapp.') !== false) {
        return 'whatsapp';
    }
    if (strpos($host, 't.me') !== false || strpos($host, 'telegram.') !== false) {
        return 'telegram';
    }
    if (strpos($host, 't.co') !== false || strpos($host, 'twitter.') !== false || strpos($host, 'x.com') !== false) {
        return 'twitter';
    }
    if (strpos($host, 'tiktok.') !== false) {
        return 'tiktok';
    }
    if (strpos($host, 'youtube.') !== false || strpos($host, 'youtu.be') !== false) {
        return 'youtube';
    }
    return substr($host, 0, 120);
}

function bot_guard_resolve_country_from_headers(): ?string
{
    $code = strtoupper(trim((string) (
        $_SERVER['HTTP_CF_IPCOUNTRY']
        ?? $_SERVER['HTTP_X_COUNTRY_CODE']
        ?? $_SERVER['GEOIP_COUNTRY_CODE']
        ?? ''
    )));
    if ($code === '' || $code === 'XX' || $code === 'T1') {
        return null;
    }
    $map = [
        'MA' => 'Morocco', 'FR' => 'France', 'ES' => 'Spain', 'SA' => 'Saudi Arabia',
        'AE' => 'United Arab Emirates', 'EG' => 'Egypt', 'DZ' => 'Algeria', 'TN' => 'Tunisia',
        'US' => 'United States', 'DE' => 'Germany', 'BE' => 'Belgium', 'NL' => 'Netherlands',
        'IT' => 'Italy', 'GB' => 'United Kingdom', 'CA' => 'Canada', 'QA' => 'Qatar',
        'KW' => 'Kuwait', 'JO' => 'Jordan', 'LB' => 'Lebanon', 'TR' => 'Turkey',
    ];
    return $map[$code] ?? $code;
}

/**
 * Record a genuine human visit in `site_visits` (never records bots).
 */
function bot_guard_track_visit(PDO $pdo, array $data): void
{
    if (!bot_guard_is_human()) {
        return;
    }

    try {
        bot_guard_ensure_schema($pdo);

        $ip = bot_guard_client_ip();
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
        $referer = substr((string) ($data['referer'] ?? $_SERVER['HTTP_REFERER'] ?? ''), 0, 500);
        $pageUrl = substr((string) ($data['page_url'] ?? $_SERVER['REQUEST_URI'] ?? '/'), 0, 500);
        $visitorHash = hash('sha256', $ip . '|' . $ua . '|9sty_visitor_salt');
        $sourceDomain = bot_guard_extract_source($referer);
        $country = $data['country'] ?? bot_guard_resolve_country_from_headers();
        $city = $data['city'] ?? null;

        $stmt = $pdo->prepare("
            INSERT INTO site_visits
                (visit_date, visitor_hash, page_type, post_id, short_code, category_id, page_url, referer, source_domain, device_type, browser, os, country, city, ip_address)
            VALUES (CURDATE(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $visitorHash,
            $data['page_type'] ?? 'other',
            !empty($data['post_id']) ? (int) $data['post_id'] : null,
            !empty($data['short_code']) ? substr((string) $data['short_code'], 0, 50) : null,
            !empty($data['category_id']) ? (int) $data['category_id'] : null,
            $pageUrl,
            $referer !== '' ? $referer : null,
            $sourceDomain,
            bot_guard_detect_device($ua),
            bot_guard_detect_browser($ua),
            bot_guard_detect_os($ua),
            $country ? substr((string) $country, 0, 100) : null,
            $city ? substr((string) $city, 0, 100) : null,
            $ip,
        ]);
    } catch (Throwable $e) {
        error_log('[bot-guard track_visit] ' . $e->getMessage());
    }
}
