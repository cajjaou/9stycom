<?php
/**
 * mcp/server.php — Streamable HTTP / JSON-RPC 2.0 MCP Server for 9sty.com
 *
 * URL: https://9sty.com/mcp
 * Auth: OAuth 2.0 Bearer Token issued via /mcp/authorize -> /mcp/token
 */

declare(strict_types=1);

require_once __DIR__ . '/common.php';
require_once dirname(__DIR__) . '/bot-guard.php';
require_once dirname(__DIR__) . '/janabio-products.php';
require_once dirname(__DIR__) . '/email-helper.php';
require_once dirname(__DIR__) . '/push-helper.php';

if (!defined('UPLOAD_DIR')) {
    define('UPLOAD_DIR', rtrim(getenv('UPLOAD_DIR') ?: (dirname(__DIR__) . '/uploads'), '/\\'));
}
if (!defined('CDN_BASE_URL')) {
    define('CDN_BASE_URL', rtrim(getenv('CDN_BASE_URL') ?: 'https://cdn.9sty.com', '/'));
}
if (!defined('IMAGE_BASE_URL')) {
    define('IMAGE_BASE_URL', CDN_BASE_URL . '/uploads/');
}
if (!defined('FALLBACK_IMAGE')) {
    define('FALLBACK_IMAGE', IMAGE_BASE_URL . 'no-images-news.webp');
}

// =========================================================================
// CORS & HTTP Headers
// =========================================================================
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, Mcp-Session-Id, Mcp-Protocol-Version, Accept');
header('Access-Control-Expose-Headers: Mcp-Session-Id, WWW-Authenticate');

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $pdo = get_db();
    mcp_ensure_schema($pdo);
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'server_error', 'message' => 'Database connection failed.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$baseUrl = mcp_base_url();
$auth = mcp_authenticate_request($pdo);

if ($auth === null) {
    if (ob_get_length()) {
        ob_clean();
    }
    $allScopes = implode(' ', mcp_all_scope_keys());
    header('WWW-Authenticate: Bearer resource_metadata="' . $baseUrl . '/.well-known/oauth-protected-resource", scope="' . $allScopes . '"');
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'error' => 'unauthorized',
        'error_description' => 'OAuth 2.0 Bearer token required. Complete authorization at ' . $baseUrl . '/mcp/authorize',
        'resource_metadata' => $baseUrl . '/.well-known/oauth-protected-resource',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$sessionId = $_SERVER['HTTP_MCP_SESSION_ID'] ?? '';
if ($sessionId === '') {
    $sessionId = hash('sha256', 'mcp-sess:' . $auth['token_id'] . ':' . $auth['client_id']);
}
header('Mcp-Session-Id: ' . $sessionId);

if ($method === 'DELETE') {
    http_response_code(204);
    exit;
}

if ($method === 'GET') {
    $accept = strtolower($_SERVER['HTTP_ACCEPT'] ?? '');
    if (str_contains($accept, 'text/event-stream') && !str_contains($accept, 'application/json')) {
        header('Allow: POST, DELETE, OPTIONS');
        http_response_code(405);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'server' => '9sty-news-mcp',
        'version' => '1.0.0',
        'protocolVersion' => '2025-03-26',
        'endpoint' => $baseUrl . '/mcp',
        'client_id' => $auth['client_id'],
        'client_name' => $auth['client_name'],
        'granted_scopes' => $auth['scopes'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($method !== 'POST') {
    header('Allow: GET, POST, DELETE, OPTIONS');
    http_response_code(405);
    exit;
}

// =========================================================================
// Helper Utilities for MCP Tools
// =========================================================================

function mcp_slugify(string $text): string
{
    $text = trim(mb_strtolower($text, 'UTF-8'));
    $text = preg_replace('/[^\p{L}\p{N}\s-]+/u', '', $text) ?? '';
    $text = preg_replace('/[\s-]+/u', '-', $text) ?? '';
    $text = trim($text, '-');
    if ($text === '') {
        $text = 'news-' . bin2hex(random_bytes(3));
    }
    return mb_substr($text, 0, 180, 'UTF-8');
}

function mcp_unique_post_slug(PDO $pdo, string $desired, ?int $ignoreId = null): string
{
    $base = mcp_slugify($desired);
    $candidate = $base;
    $suffix = 1;
    while (true) {
        $sql = "SELECT id FROM news_posts WHERE slug = ?" . ($ignoreId ? " AND id != ?" : "") . " LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($ignoreId ? [$candidate, $ignoreId] : [$candidate]);
        $inPosts = (bool) $stmt->fetch();

        $catStmt = $pdo->prepare("SELECT id FROM news_categories WHERE slug = ? LIMIT 1");
        $catStmt->execute([$candidate]);
        $inCats = (bool) $catStmt->fetch();

        if (!$inPosts && !$inCats) {
            return $candidate;
        }
        $suffix++;
        $candidate = $base . '-' . $suffix;
    }
}

function mcp_unique_short_code(PDO $pdo, string $preferred = '', ?int $ignoreShortLinkId = null): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    if ($preferred !== '') {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $preferred) ?? '';
        if ($clean !== '' && strlen($clean) >= 2 && strlen($clean) <= 20) {
            $sqlSl = "SELECT id FROM short_links WHERE short_code = ?" . ($ignoreShortLinkId ? " AND id != ?" : "") . " LIMIT 1";
            $stSl = $pdo->prepare($sqlSl);
            $stSl->execute($ignoreShortLinkId ? [$clean, $ignoreShortLinkId] : [$clean]);

            $stNp = $pdo->prepare("SELECT id FROM news_posts WHERE short_code = ? LIMIT 1");
            $stNp->execute([$clean]);

            if (!$stSl->fetch() && !$stNp->fetch()) {
                return $clean;
            }
        }
    }

    for ($i = 0; $i < 40; $i++) {
        $code = '';
        for ($j = 0; $j < 5; $j++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $stSl = $pdo->prepare("SELECT id FROM short_links WHERE short_code = ? LIMIT 1");
        $stSl->execute([$code]);
        $stNp = $pdo->prepare("SELECT id FROM news_posts WHERE short_code = ? LIMIT 1");
        $stNp->execute([$code]);
        if (!$stSl->fetch() && !$stNp->fetch()) {
            return $code;
        }
    }
    return strtoupper(bin2hex(random_bytes(3)));
}

function mcp_download_image_from_url(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return null;
    }
    // Allow an existing local upload filename directly
    if (!preg_match('#^https?://#i', $url)) {
        $base = basename($url);
        if ($base !== '' && !str_contains($base, '..') && preg_match('/^[a-zA-Z0-9._-]+\.(jpg|jpeg|png|gif|webp|avif)$/i', $base)) {
            if (is_file(UPLOAD_DIR . DIRECTORY_SEPARATOR . $base)) {
                return $base;
            }
        }
        return null;
    }

    $parts = parse_url($url);
    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return null;
    }

    // SSRF guard: reject private/loopback/reserved IPs
    $resolvedIp = gethostbyname($host);
    if (
        $resolvedIp !== $host &&
        filter_var($resolvedIp, FILTER_VALIDATE_IP) &&
        !filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
    ) {
        return null;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 4,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_USERAGENT => '9sty-MCP-MediaFetcher/1.0 (+https://9sty.com)',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);
    $data = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($data) || $code < 200 || $code >= 400 || $data === '' || strlen($data) > 8 * 1024 * 1024) {
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($data);
    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
    ];
    if (!isset($mimeToExt[$mime])) {
        return null;
    }

    if (!is_dir(UPLOAD_DIR)) {
        @mkdir(UPLOAD_DIR, 0755, true);
    }

    $filename = 'mcp_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $mimeToExt[$mime];
    $destPath = UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename;
    if (@file_put_contents($destPath, $data) === false) {
        return null;
    }
    return $filename;
}

function mcp_build_post_metas(PDO $pdo, array $opts): string
{
    $siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');
    $siteName = (string) (get_setting('site_title', 'أخبار المغرب') ?: 'أخبار المغرب');

    $title = trim((string) ($opts['title'] ?? ''));
    $slug = trim((string) ($opts['slug'] ?? ''));
    $content = (string) ($opts['content'] ?? '');
    $excerpt = trim((string) ($opts['excerpt'] ?? ''));
    $metaTitle = trim((string) ($opts['meta_title'] ?? ''));
    if ($metaTitle === '') {
        $metaTitle = mb_substr($title, 0, 62, 'UTF-8') . ' | ' . $siteName;
    }
    $metaDesc = trim((string) ($opts['meta_description'] ?? ''));
    if ($metaDesc === '') {
        $sourceText = $excerpt !== '' ? $excerpt : strip_tags($content);
        $metaDesc = mb_substr(trim(preg_replace('/\s+/u', ' ', $sourceText) ?? ''), 0, 155, 'UTF-8');
    }
    $keywords = trim((string) ($opts['keywords'] ?? ''));
    $image = trim((string) ($opts['image'] ?? ''));
    $ogImage = $image !== ''
        ? (str_starts_with($image, 'http') ? $image : (IMAGE_BASE_URL . ltrim($image, '/')))
        : FALLBACK_IMAGE;

    $metas = [
        'meta_title' => $metaTitle,
        'meta_description' => $metaDesc,
        'keywords' => $keywords,
        'canonical' => $siteUrl . '/' . ltrim($slug, '/'),
        'og_title' => $metaTitle,
        'og_description' => $metaDesc,
        'og_image' => $ogImage,
        'robots' => 'index, follow',
        'google_bot' => 'index, follow, max-snippet:-1, max-image-preview:large',
        'schema_type' => 'NewsArticle',
    ];
    return json_encode($metas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
}

// =========================================================================
// Tool Definitions Catalog (filtered per OAuth token scopes)
// =========================================================================

function mcp_all_tools_registry(): array
{
    return [
        [
            'name' => 'get_my_permissions',
            'required_scopes' => [],
            'description' => 'Show which permissions (scopes), site settings, and tools are granted to this AI connection.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => new stdClass(),
            ],
        ],
        [
            'name' => 'get_seo_guidelines',
            'required_scopes' => [],
            'description' => 'Retrieve the mandatory 9sty.com Arabic News SEO & Editorial Guidelines before drafting or publishing.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => new stdClass(),
            ],
        ],
        [
            'name' => 'list_categories',
            'required_scopes' => ['posts:write', 'categories:write', 'analytics:read'],
            'description' => 'List active site categories (id, name, slug, post count) so news articles are filed under the right category.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => new stdClass(),
            ],
        ],
        [
            'name' => 'create_category',
            'required_scopes' => ['categories:write'],
            'description' => 'Create a new news category on 9sty.com with Arabic name, SEO meta_title, and meta_description.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['name'],
                'properties' => [
                    'name' => ['type' => 'string', 'description' => 'Category name in Arabic (e.g., أخبار التكنولوجيا)'],
                    'slug' => ['type' => 'string', 'description' => 'Optional custom URL slug'],
                    'status' => ['type' => 'integer', 'enum' => [0, 1], 'description' => '1 = active (default), 0 = inactive'],
                    'show_in_header' => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'Show in top navigation bar (0 or 1)'],
                    'meta_title' => ['type' => 'string', 'description' => 'SEO title for the category page'],
                    'meta_description' => ['type' => 'string', 'description' => 'SEO meta description (120-155 chars)'],
                ],
            ],
        ],
        [
            'name' => 'list_posts',
            'required_scopes' => ['posts:write', 'analytics:read', 'emails:send'],
            'description' => 'Search and list existing news articles and short posts (useful for duplicate checks, internal SEO linking, or selecting a post to email).',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'search' => ['type' => 'string', 'description' => 'Keyword search in title or content'],
                    'post_type' => ['type' => 'string', 'enum' => ['all', 'article', 'post'], 'description' => 'Filter by article or short post'],
                    'status' => ['type' => 'string', 'enum' => ['all', 'published', 'draft', 'archived']],
                    'category_id' => ['type' => 'integer'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                ],
            ],
        ],
        [
            'name' => 'create_post',
            'required_scopes' => ['posts:write'],
            'description' => 'Publish or draft a new SEO-optimized Arabic news article (post_type="article") or breaking short post (post_type="post"). Automatically builds canonical, OpenGraph, NewsArticle schema metadata, short share URL, downloads cover image safely, runs SEO audit score, and pushes web notifications when published.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['title', 'content', 'category_id'],
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'Journalistic Arabic headline (recommended 45-65 chars)'],
                    'content' => ['type' => 'string', 'description' => 'Clean HTML body (<p>, <h2>, <h3>, <ul>, <strong>, internal links). Aim for 250+ words with <h2> headings for articles.'],
                    'category_id' => ['type' => 'integer', 'description' => 'Category ID from list_categories'],
                    'excerpt' => ['type' => 'string', 'description' => 'Crisp summary (120-200 chars)'],
                    'slug' => ['type' => 'string', 'description' => 'Optional clean URL slug'],
                    'meta_title' => ['type' => 'string', 'description' => 'SEO <title> (45-65 chars)'],
                    'meta_description' => ['type' => 'string', 'description' => 'SEO meta description (120-155 chars)'],
                    'keywords' => ['type' => 'string', 'description' => 'Comma-separated Arabic SEO keywords (4-8 terms)'],
                    'image_url' => ['type' => 'string', 'description' => 'Public image URL (auto-downloaded to CDN uploads) or existing upload filename'],
                    'post_type' => ['type' => 'string', 'enum' => ['article', 'post'], 'description' => '"article" for full news (default), "post" for breaking short post'],
                    'status' => ['type' => 'string', 'enum' => ['published', 'draft'], 'description' => 'Default "published"'],
                    'notify_subscribers' => ['type' => 'boolean', 'description' => 'If true and emails:send scope is granted, also email active subscribers via Resend'],
                    'dry_run' => ['type' => 'boolean', 'description' => 'If true, only evaluates SEO audit score without inserting into database'],
                ],
            ],
        ],
        [
            'name' => 'update_post',
            'required_scopes' => ['posts:write'],
            'description' => 'Update an existing post (title, content, excerpt, SEO metas, category_id, image_url, status) and recalculate its SEO score.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['id'],
                'properties' => [
                    'id' => ['type' => 'integer', 'description' => 'Numeric database post id'],
                    'title' => ['type' => 'string'],
                    'content' => ['type' => 'string'],
                    'excerpt' => ['type' => 'string'],
                    'category_id' => ['type' => 'integer'],
                    'meta_title' => ['type' => 'string'],
                    'meta_description' => ['type' => 'string'],
                    'keywords' => ['type' => 'string'],
                    'image_url' => ['type' => 'string'],
                    'status' => ['type' => 'string', 'enum' => ['published', 'draft', 'archived']],
                ],
            ],
        ],
        [
            'name' => 'list_banners',
            'required_scopes' => ['banners:write', 'analytics:read'],
            'description' => 'List custom promo banners and JanaBio affiliate banners with click counts.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => new stdClass(),
            ],
        ],
        [
            'name' => 'create_banner',
            'required_scopes' => ['banners:write'],
            'description' => 'Create a custom promotional banner in 9s_custom_banners. Automatically appends the site JanaBio affiliate ref code if linking to janabio.com.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['name', 'url', 'image_url'],
                'properties' => [
                    'name' => ['type' => 'string', 'description' => 'Banner title/product name'],
                    'url' => ['type' => 'string', 'description' => 'Destination URL (ref code applied automatically for JanaBio links)'],
                    'image_url' => ['type' => 'string', 'description' => 'Banner image URL (auto-downloaded to CDN) or upload filename'],
                    'price' => ['type' => 'string', 'description' => 'Current price (e.g., "199 DH")'],
                    'promo_price' => ['type' => 'string', 'description' => 'Optional compare/old price'],
                    'is_active' => ['type' => 'integer', 'enum' => [0, 1], 'description' => '1 = active (default), 0 = paused'],
                ],
            ],
        ],
        [
            'name' => 'list_short_links',
            'required_scopes' => ['shortlinks:write', 'analytics:read'],
            'description' => 'List tracked short links (/s/code) with destination URL and click count.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                ],
            ],
        ],
        [
            'name' => 'create_short_link',
            'required_scopes' => ['shortlinks:write'],
            'description' => 'Create a tracked short link (/s/code) forwarding to destination_url (auto-appends JanaBio affiliate ref code when applicable).',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['destination_url'],
                'properties' => [
                    'destination_url' => ['type' => 'string', 'description' => 'Target URL (http/https)'],
                    'short_code' => ['type' => 'string', 'description' => 'Optional custom short code (2-20 alphanumeric chars)'],
                ],
            ],
        ],
        [
            'name' => 'send_email',
            'required_scopes' => ['emails:send'],
            'description' => 'Send a branded HTML email via Resend API using the 9sty template.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['to_email', 'subject', 'body_html'],
                'properties' => [
                    'to_email' => ['type' => 'string', 'description' => 'Recipient email address'],
                    'subject' => ['type' => 'string', 'description' => 'Email subject line'],
                    'heading' => ['type' => 'string', 'description' => 'Optional top banner heading'],
                    'body_html' => ['type' => 'string', 'description' => 'HTML email body'],
                    'cta_text' => ['type' => 'string', 'description' => 'Optional button label'],
                    'cta_url' => ['type' => 'string', 'description' => 'Optional button URL'],
                ],
            ],
        ],
        [
            'name' => 'send_post_newsletter',
            'required_scopes' => ['emails:send'],
            'description' => 'Send a published news article newsletter to active email subscribers via Resend (respecting daily quota/queue).',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['post_id'],
                'properties' => [
                    'post_id' => ['type' => 'integer', 'description' => 'Database ID of the post in news_posts'],
                ],
            ],
        ],
        [
            'name' => 'get_analytics_summary',
            'required_scopes' => ['analytics:read'],
            'description' => 'Get bot-filtered daily human visitor analytics, top referrers, device breakdown, and blocked/allowed bots summary.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 90, 'description' => 'Lookback window in days (default 7)'],
                ],
            ],
        ],
        [
            'name' => 'get_top_performing_posts',
            'required_scopes' => ['analytics:read'],
            'description' => 'See which news articles and short posts perform best among real human visitors (period visits, unique visitors, total views, comments) to guide future editorial strategy.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'days' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 90, 'description' => 'Lookback window in days (default 14)'],
                    'post_type' => ['type' => 'string', 'enum' => ['all', 'article', 'post'], 'description' => 'Default all'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Default 15'],
                ],
            ],
        ],
        [
            'name' => 'get_banners_performance',
            'required_scopes' => ['analytics:read'],
            'description' => 'See human clicks & unique IP clicks on custom banners and JanaBio promo banners.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => new stdClass(),
            ],
        ],
        // =================================================================
        // Meta Social Publishing Tools (Facebook Pages & Instagram Business)
        // =================================================================
        [
            'name' => 'list_social_accounts',
            'required_scopes' => ['social:write'],
            'description' => 'List connected Facebook Pages and linked Instagram Business accounts available for publishing. Never returns access tokens.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'include_disabled' => ['type' => 'boolean', 'description' => 'Include disabled (but still connected) accounts (default false)'],
                ],
            ],
        ],
        [
            'name' => 'upload_social_media',
            'required_scopes' => ['social:write'],
            'description' => 'Upload an image (JPEG/PNG/WebP up to 8MB; auto-converted to JPEG for Instagram) or video (MP4/MOV up to 100MB) from a public HTTPS URL (SSRF-protected) or base64 string. Returns a numeric media_id to pass into create_social_post or update_social_post.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'description' => 'Public HTTPS URL of the image or video to fetch'],
                    'base64' => ['type' => 'string', 'description' => 'Base64-encoded file contents (or data: URI)'],
                    'filename' => ['type' => 'string', 'description' => 'Optional original filename when using base64 (e.g. photo.jpg)'],
                ],
            ],
        ],
        [
            'name' => 'create_social_post',
            'required_scopes' => ['social:write'],
            'description' => 'Create a Facebook/Instagram social post. Defaults to status="pending" (waits for manual approval in the dashboard and is never auto-published). Only publishes or schedules when status="publish_now" or status="scheduled" is passed explicitly. Supports idempotency_key to prevent duplicates.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['caption', 'targets'],
                'properties' => [
                    'caption' => ['type' => 'string', 'description' => 'Post caption supporting Arabic, French, line breaks, and emoji (max 2200 chars for Instagram)'],
                    'media_ids' => [
                        'type' => 'array',
                        'items' => ['type' => 'integer'],
                        'maxItems' => 10,
                        'description' => 'Ordered list of media_id values returned by upload_social_media (1 image, 1 video, or 2-10 images carousel)',
                    ],
                    'targets' => [
                        'type' => 'array',
                        'items' => ['type' => 'integer'],
                        'minItems' => 1,
                        'description' => 'Array of connected social_accounts.id values from list_social_accounts',
                    ],
                    'platforms' => [
                        'type' => 'array',
                        'items' => ['type' => 'string', 'enum' => ['facebook', 'instagram']],
                        'description' => 'Platforms to target for each account (defaults to ["facebook", "instagram"] when IG is linked, or ["facebook"] otherwise)',
                    ],
                    'first_comment' => ['type' => 'string', 'description' => 'Optional first comment published as a separate API call AFTER the post succeeds'],
                    'status' => [
                        'type' => 'string',
                        'enum' => ['pending', 'draft', 'scheduled', 'publish_now'],
                        'description' => 'Defaults to "pending" (manual approval). Set "scheduled" (with scheduled_at) or "publish_now" only when explicitly requested.',
                    ],
                    'scheduled_at' => ['type' => 'string', 'description' => 'Future date/time in Africa/Casablanca (YYYY-MM-DD HH:MM) or ISO-8601 with offset. Required when status="scheduled".'],
                    'idempotency_key' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Optional unique key so repeated calls return the existing post without creating a duplicate'],
                ],
            ],
        ],
        [
            'name' => 'get_social_post',
            'required_scopes' => ['social:write'],
            'description' => 'Get full details of a social post including media, per-platform target statuses, remote permalinks, and first-comment status.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['id'],
                'properties' => [
                    'id' => ['type' => 'integer', 'description' => 'Numeric social_posts.id'],
                ],
            ],
        ],
        [
            'name' => 'list_social_posts',
            'required_scopes' => ['social:write'],
            'description' => 'List social posts with optional status, account_id, and source filters.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'status' => ['type' => 'string', 'enum' => ['draft', 'pending', 'scheduled', 'publishing', 'published', 'partial', 'failed']],
                    'account_id' => ['type' => 'integer', 'description' => 'Filter by connected social_accounts.id'],
                    'source' => ['type' => 'string', 'enum' => ['dashboard', 'mcp']],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Default 20'],
                ],
            ],
        ],
        [
            'name' => 'update_social_post',
            'required_scopes' => ['social:write'],
            'description' => 'Update an existing draft, pending, scheduled, or failed social post (cannot edit posts that are already published or currently publishing).',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['id'],
                'properties' => [
                    'id' => ['type' => 'integer', 'description' => 'Numeric social_posts.id'],
                    'caption' => ['type' => 'string'],
                    'first_comment' => ['type' => 'string'],
                    'media_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 10],
                    'targets' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1],
                    'platforms' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['facebook', 'instagram']]],
                    'status' => ['type' => 'string', 'enum' => ['pending', 'draft', 'scheduled']],
                    'scheduled_at' => ['type' => 'string', 'description' => 'Future date/time in Africa/Casablanca or ISO-8601 (required if status="scheduled")'],
                ],
            ],
        ],
        [
            'name' => 'publish_social_post',
            'required_scopes' => ['social:write'],
            'description' => 'Immediately publish an existing social post (or retry failed targets only) to its configured Facebook/Instagram targets using the unified MetaPublisherService.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['id'],
                'properties' => [
                    'id' => ['type' => 'integer', 'description' => 'Numeric social_posts.id'],
                    'retry_failed_only' => ['type' => 'boolean', 'description' => 'If true, only retry failed/processing targets without touching already published ones (default false)'],
                ],
            ],
        ],
        [
            'name' => 'delete_social_post',
            'required_scopes' => ['social:write'],
            'description' => 'Soft-delete a social post from the 9sty dashboard. Does NOT delete already-published posts on Facebook or Instagram.',
            'inputSchema' => [
                'type' => 'object',
                'required' => ['id'],
                'properties' => [
                    'id' => ['type' => 'integer', 'description' => 'Numeric social_posts.id'],
                ],
            ],
        ],
    ];
}

function mcp_visible_tools_for_auth(array $auth): array
{
    $visible = [];
    foreach (mcp_all_tools_registry() as $tool) {
        $req = $tool['required_scopes'];
        if (empty($req) || mcp_has_any_scope($auth, $req)) {
            $visible[] = [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['inputSchema'],
            ];
        }
    }
    return $visible;
}

function mcp_find_tool(string $name): ?array
{
    foreach (mcp_all_tools_registry() as $tool) {
        if ($tool['name'] === $name) {
            return $tool;
        }
    }
    return null;
}

// =========================================================================
// Tool Execution Dispatcher
// =========================================================================

function mcp_execute_tool(PDO $pdo, array $auth, string $name, array $args): array
{
    $siteUrl = rtrim((string) (get_setting('site_url', 'https://9sty.com') ?: 'https://9sty.com'), '/');

    switch ($name) {
        case 'get_my_permissions':
            $catalog = mcp_scopes_catalog();
            $grantedDetails = [];
            foreach ($auth['scopes'] as $sc) {
                $grantedDetails[$sc] = $catalog[$sc]['label'] ?? $sc;
            }
            $missing = array_values(array_diff(mcp_all_scope_keys(), $auth['scopes']));
            $res = [
                'site_url' => $siteUrl,
                'client_name' => $auth['client_name'],
                'granted_scopes' => $auth['scopes'],
                'granted_details' => $grantedDetails,
                'not_granted_scopes' => $missing,
                'available_tools' => array_column(mcp_visible_tools_for_auth($auth), 'name'),
            ];
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, []);
            return $res;

        case 'get_seo_guidelines':
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, []);
            return [
                'guidelines' => mcp_seo_guidelines_text(),
                'site_url' => $siteUrl,
                'site_title' => get_setting('site_title', 'أخبار المغرب'),
            ];

        case 'list_categories':
            $rows = $pdo->query("
                SELECT c.id, c.name, c.slug, c.status, c.show_in_header, c.meta_title, c.meta_description,
                       COUNT(p.id) AS posts_count
                FROM news_categories c
                LEFT JOIN news_posts p ON p.category_id = c.id AND p.deleted_at IS NULL
                GROUP BY c.id, c.name, c.slug, c.status, c.show_in_header, c.meta_title, c.meta_description
                ORDER BY c.id ASC
            ")->fetchAll();
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, []);
            return ['categories' => $rows, 'count' => count($rows)];

        case 'create_category':
            $catName = trim((string) ($args['name'] ?? ''));
            if ($catName === '') {
                throw new InvalidArgumentException('Category name is required.');
            }
            $rawSlug = trim((string) ($args['slug'] ?? ''));
            $baseSlug = mcp_slugify($rawSlug !== '' ? $rawSlug : $catName);
            $slug = $baseSlug;
            $n = 1;
            while (true) {
                $chk = $pdo->prepare("SELECT id FROM news_categories WHERE slug = ? LIMIT 1");
                $chk->execute([$slug]);
                if (!$chk->fetch()) {
                    break;
                }
                $n++;
                $slug = $baseSlug . '-' . $n;
            }
            $status = isset($args['status']) ? ((int) $args['status'] ? 1 : 0) : 1;
            $showInHeader = isset($args['show_in_header']) ? ((int) $args['show_in_header'] ? 1 : 0) : 0;
            $metaTitle = trim((string) ($args['meta_title'] ?? ($catName . ' | أخبار المغرب')));
            $metaDesc = trim((string) ($args['meta_description'] ?? ('آخر مستجدات وأخبار ' . $catName . ' على موقع أخبار المغرب')));

            $stmt = $pdo->prepare("
                INSERT INTO news_categories (name, slug, status, show_in_header, at_home, meta_title, meta_description)
                VALUES (?, ?, ?, ?, 0, ?, ?)
            ");
            $stmt->execute([$catName, $slug, $status, $showInHeader, $metaTitle, $metaDesc]);
            $newId = (int) $pdo->lastInsertId();
            mcp_audit_log($pdo, $auth, $name, (string) $newId, 'CREATE', 200, ['name' => $catName, 'slug' => $slug]);
            return [
                'created' => true,
                'id' => $newId,
                'name' => $catName,
                'slug' => $slug,
                'url' => $siteUrl . '/category/' . $slug,
            ];

        case 'list_posts':
            $limit = max(1, min(50, (int) ($args['limit'] ?? 20)));
            $search = trim((string) ($args['search'] ?? ''));
            $postType = (string) ($args['post_type'] ?? 'all');
            $status = (string) ($args['status'] ?? 'all');
            $catId = (int) ($args['category_id'] ?? 0);

            $where = ['p.deleted_at IS NULL'];
            $params = [];
            if ($search !== '') {
                $where[] = '(p.title LIKE ? OR p.excerpt LIKE ? OR p.slug LIKE ?)';
                $like = '%' . $search . '%';
                array_push($params, $like, $like, $like);
            }
            if ($postType === 'article') {
                $where[] = "(p.post_type = 'article' OR p.post_type IS NULL OR p.post_type = '')";
            } elseif ($postType === 'post') {
                $where[] = "p.post_type = 'post'";
            }
            if (in_array($status, ['published', 'draft', 'archived'], true)) {
                $where[] = 'p.status = ?';
                $params[] = $status;
            }
            if ($catId > 0) {
                $where[] = 'p.category_id = ?';
                $params[] = $catId;
            }

            $stmt = $pdo->prepare("
                SELECT p.id, p.post_id, p.short_code, p.title, p.slug, p.excerpt, p.status,
                       COALESCE(NULLIF(p.post_type, ''), 'article') AS post_type,
                       p.views, p.created_at, p.category_id, c.name AS category_name
                FROM news_posts p
                LEFT JOIN news_categories c ON c.id = p.category_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.id DESC
                LIMIT $limit
            ");
            $stmt->execute($params);
            $posts = $stmt->fetchAll();
            foreach ($posts as &$p) {
                $p['url'] = $siteUrl . '/' . $p['slug'];
                $p['short_url'] = $siteUrl . '/s/' . $p['short_code'];
            }
            unset($p);
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, ['count' => count($posts)]);
            return ['posts' => $posts, 'count' => count($posts)];

        case 'create_post':
            $title = trim((string) ($args['title'] ?? ''));
            $content = trim((string) ($args['content'] ?? ''));
            $categoryId = (int) ($args['category_id'] ?? 0);
            if ($title === '' || $content === '' || $categoryId <= 0) {
                throw new InvalidArgumentException('Required fields: title, content, and valid category_id.');
            }
            $catCheck = $pdo->prepare("SELECT id, name FROM news_categories WHERE id = ? LIMIT 1");
            $catCheck->execute([$categoryId]);
            $catRow = $catCheck->fetch();
            if (!$catRow) {
                throw new InvalidArgumentException("Category ID $categoryId does not exist. Call list_categories first.");
            }

            $postType = (($args['post_type'] ?? 'article') === 'post') ? 'post' : 'article';
            $status = (($args['status'] ?? 'published') === 'draft') ? 'draft' : 'published';
            $excerpt = trim((string) ($args['excerpt'] ?? ''));
            if ($excerpt === '') {
                $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($content)) ?? '');
                $excerpt = mb_substr($plain, 0, 175, 'UTF-8');
            }
            $metaTitle = trim((string) ($args['meta_title'] ?? ''));
            $metaDesc = trim((string) ($args['meta_description'] ?? ''));
            $keywords = trim((string) ($args['keywords'] ?? ''));
            $imageInput = trim((string) ($args['image_url'] ?? ''));
            $dryRun = !empty($args['dry_run']);

            $audit = mcp_audit_post_seo([
                'title' => $title,
                'meta_title' => $metaTitle !== '' ? $metaTitle : $title,
                'meta_description' => $metaDesc !== '' ? $metaDesc : $excerpt,
                'excerpt' => $excerpt,
                'content' => $content,
                'keywords' => $keywords,
                'image' => $imageInput,
                'post_type' => $postType,
            ]);

            if ($dryRun) {
                return [
                    'dry_run' => true,
                    'seo_score' => $audit['score'],
                    'word_count' => $audit['word_count'],
                    'seo_warnings' => $audit['warnings'],
                ];
            }

            $downloadedImage = '';
            $imageWarning = null;
            if ($imageInput !== '') {
                $fn = mcp_download_image_from_url($imageInput);
                if ($fn !== null) {
                    $downloadedImage = $fn;
                } else {
                    $imageWarning = 'Could not download or validate image_url; post saved without custom cover image.';
                }
            }

            $slug = mcp_unique_post_slug($pdo, trim((string) ($args['slug'] ?? '')) ?: $title);
            $shortCode = mcp_unique_short_code($pdo);

            do {
                $postCode = sprintf('%05d', random_int(1, 99999));
                $chkPid = $pdo->prepare("SELECT id FROM news_posts WHERE post_id = ? LIMIT 1");
                $chkPid->execute([$postCode]);
            } while ($chkPid->fetch());

            $metasJson = mcp_build_post_metas($pdo, [
                'title' => $title,
                'slug' => $slug,
                'content' => $content,
                'excerpt' => $excerpt,
                'meta_title' => $metaTitle,
                'meta_description' => $metaDesc,
                'keywords' => $keywords,
                'image' => $downloadedImage,
            ]);

            $stmt = $pdo->prepare("
                INSERT INTO news_posts (post_id, short_code, auther_id, category_id, title, slug, excerpt, content, metas, image, status, post_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $postCode,
                $shortCode,
                max(1, (int) $auth['user_id']),
                $categoryId,
                $title,
                $slug,
                $excerpt,
                $content,
                $metasJson,
                $downloadedImage,
                $status,
                $postType,
            ]);
            $newId = (int) $pdo->lastInsertId();

            $pushSent = 0;
            $emailResult = null;
            if ($status === 'published') {
                if (function_exists('push_notify_new_post')) {
                    $pushSent = push_notify_new_post($pdo, [
                        'title' => $title,
                        'slug' => $slug,
                        'image' => $downloadedImage,
                    ]);
                }
                if (!empty($args['notify_subscribers'])) {
                    if (mcp_has_scope($auth, 'emails:send')) {
                        $emailResult = resend_send_new_post_to_subscribers($pdo, [
                            'id' => $newId,
                            'title' => $title,
                            'slug' => $slug,
                            'excerpt' => $excerpt,
                            'image' => $downloadedImage,
                        ]);
                    } else {
                        $emailResult = ['skipped' => true, 'reason' => 'emails:send scope was not granted'];
                    }
                }
            }

            mcp_audit_log($pdo, $auth, $name, (string) $newId, 'CREATE', 200, [
                'title' => $title,
                'slug' => $slug,
                'seo_score' => $audit['score'],
            ]);

            $warnings = $audit['warnings'];
            if ($imageWarning !== null) {
                $warnings[] = $imageWarning;
            }

            return [
                'created' => true,
                'id' => $newId,
                'post_id' => $postCode,
                'slug' => $slug,
                'url' => $siteUrl . '/' . $slug,
                'short_url' => $siteUrl . '/s/' . $shortCode,
                'status' => $status,
                'post_type' => $postType,
                'category' => $catRow['name'],
                'image_saved' => $downloadedImage !== '' ? (IMAGE_BASE_URL . $downloadedImage) : null,
                'seo_score' => $audit['score'],
                'word_count' => $audit['word_count'],
                'seo_warnings' => $warnings,
                'web_push_sent' => $pushSent,
                'newsletter_result' => $emailResult,
            ];

        case 'update_post':
            $id = (int) ($args['id'] ?? 0);
            if ($id <= 0) {
                throw new InvalidArgumentException('Valid post id is required.');
            }
            $st = $pdo->prepare("SELECT * FROM news_posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$id]);
            $existing = $st->fetch();
            if (!$existing) {
                throw new InvalidArgumentException("Post ID $id not found.");
            }

            $existingMetas = json_decode((string) ($existing['metas'] ?? '{}'), true);
            if (!is_array($existingMetas)) {
                $existingMetas = [];
            }

            $title = array_key_exists('title', $args) ? trim((string) $args['title']) : (string) $existing['title'];
            $content = array_key_exists('content', $args) ? trim((string) $args['content']) : (string) $existing['content'];
            $excerpt = array_key_exists('excerpt', $args) ? trim((string) $args['excerpt']) : (string) $existing['excerpt'];
            $categoryId = array_key_exists('category_id', $args) ? (int) $args['category_id'] : (int) $existing['category_id'];
            $status = (isset($args['status']) && in_array($args['status'], ['published', 'draft', 'archived'], true))
                ? $args['status']
                : (string) $existing['status'];

            $image = (string) ($existing['image'] ?? '');
            if (!empty($args['image_url'])) {
                $dl = mcp_download_image_from_url((string) $args['image_url']);
                if ($dl !== null) {
                    $image = $dl;
                }
            }

            $metaTitle = array_key_exists('meta_title', $args)
                ? trim((string) $args['meta_title'])
                : (string) ($existingMetas['meta_title'] ?? '');
            $metaDesc = array_key_exists('meta_description', $args)
                ? trim((string) $args['meta_description'])
                : (string) ($existingMetas['meta_description'] ?? '');
            $keywords = array_key_exists('keywords', $args)
                ? trim((string) $args['keywords'])
                : (string) ($existingMetas['keywords'] ?? '');

            $metasJson = mcp_build_post_metas($pdo, [
                'title' => $title,
                'slug' => (string) $existing['slug'],
                'content' => $content,
                'excerpt' => $excerpt,
                'meta_title' => $metaTitle,
                'meta_description' => $metaDesc,
                'keywords' => $keywords,
                'image' => $image,
            ]);

            $upd = $pdo->prepare("
                UPDATE news_posts
                SET title = ?, content = ?, excerpt = ?, category_id = ?, status = ?, image = ?, metas = ?
                WHERE id = ?
            ");
            $upd->execute([$title, $content, $excerpt, $categoryId, $status, $image, $metasJson, $id]);

            $postType = (($existing['post_type'] ?? 'article') === 'post') ? 'post' : 'article';
            $audit = mcp_audit_post_seo([
                'title' => $title,
                'meta_title' => $metaTitle ?: $title,
                'meta_description' => $metaDesc ?: $excerpt,
                'excerpt' => $excerpt,
                'content' => $content,
                'keywords' => $keywords,
                'image' => $image,
                'post_type' => $postType,
            ]);

            mcp_audit_log($pdo, $auth, $name, (string) $id, 'UPDATE', 200, ['seo_score' => $audit['score']]);
            return [
                'updated' => true,
                'id' => $id,
                'slug' => $existing['slug'],
                'url' => $siteUrl . '/' . $existing['slug'],
                'status' => $status,
                'seo_score' => $audit['score'],
                'word_count' => $audit['word_count'],
                'seo_warnings' => $audit['warnings'],
            ];

        case 'list_banners':
            $affCode = janabio_get_affiliate_code();
            $rows = $pdo->query("
                SELECT id, slug, name, image, url, price, promo_price, is_active, created_at
                FROM 9s_custom_banners
                WHERE deleted_at IS NULL
                ORDER BY id DESC
                LIMIT 100
            ")->fetchAll();
            foreach ($rows as &$r) {
                $r['url'] = janabio_append_affiliate_ref((string) $r['url'], $affCode);
            }
            unset($r);
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, ['count' => count($rows)]);
            return ['custom_banners' => $rows, 'janabio_affiliate_code' => $affCode];

        case 'create_banner':
            $bName = trim((string) ($args['name'] ?? ''));
            $bUrl = trim((string) ($args['url'] ?? ''));
            $imgInput = trim((string) ($args['image_url'] ?? ''));
            if ($bName === '' || $bUrl === '' || $imgInput === '') {
                throw new InvalidArgumentException('Required fields: name, url, image_url.');
            }
            $savedImg = mcp_download_image_from_url($imgInput);
            if ($savedImg === null) {
                throw new InvalidArgumentException('Could not download or validate banner image_url.');
            }
            $finalImgUrl = IMAGE_BASE_URL . $savedImg;
            $finalUrl = janabio_append_affiliate_ref($bUrl);
            $price = isset($args['price']) && trim((string) $args['price']) !== '' ? trim((string) $args['price']) : null;
            $promoPrice = isset($args['promo_price']) && trim((string) $args['promo_price']) !== '' ? trim((string) $args['promo_price']) : null;
            $isActive = isset($args['is_active']) ? ((int) $args['is_active'] ? 1 : 0) : 1;

            do {
                $bSlug = 'jb_' . substr(bin2hex(random_bytes(4)), 0, 7);
                $chk = $pdo->prepare("SELECT id FROM 9s_custom_banners WHERE slug = ? LIMIT 1");
                $chk->execute([$bSlug]);
            } while ($chk->fetch());

            $stmt = $pdo->prepare("
                INSERT INTO 9s_custom_banners (slug, name, image, url, price, promo_price, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$bSlug, $bName, $finalImgUrl, $finalUrl, $price, $promoPrice, $isActive]);
            $newId = (int) $pdo->lastInsertId();
            mcp_audit_log($pdo, $auth, $name, (string) $newId, 'CREATE', 200, ['name' => $bName, 'slug' => $bSlug]);
            return [
                'created' => true,
                'id' => $newId,
                'slug' => $bSlug,
                'name' => $bName,
                'image' => $finalImgUrl,
                'url' => $finalUrl,
                'is_active' => $isActive,
            ];

        case 'list_short_links':
            $limit = max(1, min(100, (int) ($args['limit'] ?? 30)));
            $rows = $pdo->query("
                SELECT id, short_code, destination_url, clicks, created_at
                FROM short_links
                WHERE deleted_at IS NULL
                ORDER BY id DESC
                LIMIT $limit
            ")->fetchAll();
            foreach ($rows as &$r) {
                $r['short_url'] = $siteUrl . '/s/' . $r['short_code'];
            }
            unset($r);
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, ['count' => count($rows)]);
            return ['short_links' => $rows, 'count' => count($rows)];

        case 'create_short_link':
            $dest = trim((string) ($args['destination_url'] ?? ''));
            if (!filter_var($dest, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $dest)) {
                throw new InvalidArgumentException('Valid http/https destination_url is required.');
            }
            $dest = janabio_append_affiliate_ref($dest);
            $code = mcp_unique_short_code($pdo, trim((string) ($args['short_code'] ?? '')));

            $stmt = $pdo->prepare("INSERT INTO short_links (short_code, destination_url, clicks) VALUES (?, ?, 0)");
            $stmt->execute([$code, $dest]);
            $newId = (int) $pdo->lastInsertId();
            mcp_audit_log($pdo, $auth, $name, (string) $newId, 'CREATE', 200, ['short_code' => $code]);
            return [
                'created' => true,
                'id' => $newId,
                'short_code' => $code,
                'short_url' => $siteUrl . '/s/' . $code,
                'destination_url' => $dest,
            ];

        case 'send_email':
            $to = trim((string) ($args['to_email'] ?? ''));
            $subject = trim((string) ($args['subject'] ?? ''));
            $bodyHtml = trim((string) ($args['body_html'] ?? ''));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL) || $subject === '' || $bodyHtml === '') {
                throw new InvalidArgumentException('Valid to_email, subject, and body_html are required.');
            }
            $html = email_render_branded_layout($pdo, [
                'heading' => trim((string) ($args['heading'] ?? $subject)),
                'subheading' => '9sty.com — أخبار المغرب',
                'body_html' => $bodyHtml,
                'cta_text' => trim((string) ($args['cta_text'] ?? '')),
                'cta_url' => trim((string) ($args['cta_url'] ?? '')),
            ]);
            $res = resend_send_email($pdo, $to, $subject, $html);
            mcp_audit_log($pdo, $auth, $name, null, 'CREATE', !empty($res['success']) ? 200 : 500, ['to' => $to, 'subject' => $subject]);
            return $res;

        case 'send_post_newsletter':
            $postId = (int) ($args['post_id'] ?? 0);
            if ($postId <= 0) {
                throw new InvalidArgumentException('Valid post_id is required.');
            }
            $st = $pdo->prepare("SELECT id, title, slug, excerpt, image, status FROM news_posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$postId]);
            $post = $st->fetch();
            if (!$post) {
                throw new InvalidArgumentException("Post ID $postId not found.");
            }
            if ($post['status'] !== 'published') {
                throw new InvalidArgumentException('Only published posts can be sent to subscribers.');
            }
            $res = resend_send_new_post_to_subscribers($pdo, $post);
            mcp_audit_log($pdo, $auth, $name, (string) $postId, 'CREATE', !empty($res['success']) ? 200 : 500, ['post_id' => $postId]);
            return $res;

        case 'get_analytics_summary':
            $days = max(1, min(90, (int) ($args['days'] ?? 7)));
            $startDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
            $botExclude = bot_sql_exclude_condition();

            $dailyStmt = $pdo->prepare("
                SELECT visit_date,
                       COUNT(*) AS total_visits,
                       COUNT(DISTINCT visitor_hash) AS unique_visitors,
                       SUM(CASE WHEN page_type = 'article' THEN 1 ELSE 0 END) AS article_visits,
                       SUM(CASE WHEN page_type = 'short_post' THEN 1 ELSE 0 END) AS short_post_visits,
                       SUM(CASE WHEN page_type = 'short_link' THEN 1 ELSE 0 END) AS short_link_visits
                FROM site_visits
                WHERE visit_date >= ?
                GROUP BY visit_date
                ORDER BY visit_date ASC
            ");
            $dailyStmt->execute([$startDate]);
            $daily = $dailyStmt->fetchAll();

            $srcStmt = $pdo->prepare("
                SELECT COALESCE(NULLIF(source_domain, ''), 'Direct') AS source,
                       COUNT(*) AS visits,
                       COUNT(DISTINCT visitor_hash) AS unique_visitors
                FROM site_visits
                WHERE visit_date >= ?
                GROUP BY source
                ORDER BY visits DESC
                LIMIT 10
            ");
            $srcStmt->execute([$startDate]);
            $sources = $srcStmt->fetchAll();

            $botStmt = $pdo->prepare("
                SELECT bot_name, classification, action_taken, COUNT(*) AS hits
                FROM bot_logs
                WHERE visit_date >= ?
                GROUP BY bot_name, classification, action_taken
                ORDER BY hits DESC
                LIMIT 15
            ");
            $botStmt->execute([$startDate]);
            $bots = $botStmt->fetchAll();

            $totals = [
                'published_articles' => (int) $pdo->query("SELECT COUNT(*) FROM news_posts WHERE deleted_at IS NULL AND status = 'published' AND (post_type = 'article' OR post_type IS NULL OR post_type = '')")->fetchColumn(),
                'published_shorts' => (int) $pdo->query("SELECT COUNT(*) FROM news_posts WHERE deleted_at IS NULL AND status = 'published' AND post_type = 'post'")->fetchColumn(),
                'total_all_time_post_views' => (int) ($pdo->query("SELECT COALESCE(SUM(views), 0) FROM news_posts WHERE deleted_at IS NULL")->fetchColumn() ?: 0),
                'banner_human_clicks' => (int) $pdo->query("SELECT COUNT(*) FROM jb_promo_clicks WHERE $botExclude")->fetchColumn(),
            ];

            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, ['days' => $days]);
            return [
                'period_days' => $days,
                'start_date' => $startDate,
                'site_totals' => $totals,
                'daily_human_visits' => $daily,
                'top_traffic_sources' => $sources,
                'bot_activity' => $bots,
            ];

        case 'get_top_performing_posts':
            $days = max(1, min(90, (int) ($args['days'] ?? 14)));
            $limit = max(1, min(50, (int) ($args['limit'] ?? 15)));
            $postType = (string) ($args['post_type'] ?? 'all');
            $startDate = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

            $typeCond = '';
            if ($postType === 'article') {
                $typeCond = "AND (p.post_type = 'article' OR p.post_type IS NULL OR p.post_type = '')";
            } elseif ($postType === 'post') {
                $typeCond = "AND p.post_type = 'post'";
            }

            $stmt = $pdo->prepare("
                SELECT p.id, p.title, p.slug, p.views AS all_time_views,
                       COALESCE(NULLIF(p.post_type, ''), 'article') AS post_type,
                       c.name AS category_name, p.created_at,
                       COALESCE(sv.period_visits, 0) AS human_visits_in_period,
                       COALESCE(sv.unique_visitors, 0) AS unique_humans_in_period,
                       (SELECT COUNT(*) FROM news_comments cm WHERE cm.post_id = p.id AND cm.deleted_at IS NULL) AS comments_count
                FROM news_posts p
                LEFT JOIN news_categories c ON c.id = p.category_id
                LEFT JOIN (
                    SELECT post_id, COUNT(*) AS period_visits, COUNT(DISTINCT visitor_hash) AS unique_visitors
                    FROM site_visits
                    WHERE post_id IS NOT NULL AND visit_date >= ?
                    GROUP BY post_id
                ) sv ON sv.post_id = p.id
                WHERE p.deleted_at IS NULL AND p.status = 'published' $typeCond
                ORDER BY human_visits_in_period DESC, p.views DESC
                LIMIT $limit
            ");
            $stmt->execute([$startDate]);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$r) {
                $r['url'] = $siteUrl . '/' . $r['slug'];
            }
            unset($r);
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, ['days' => $days, 'count' => count($rows)]);
            return [
                'period_days' => $days,
                'top_posts' => $rows,
            ];

        case 'get_banners_performance':
            $botExclude = bot_sql_exclude_condition('c');
            $custom = $pdo->query("
                SELECT b.id, b.slug, b.name, b.url, b.is_active,
                       (SELECT COUNT(*) FROM jb_promo_clicks c WHERE c.product_id IN (b.slug, CONCAT('cb_', b.id)) AND $botExclude) AS human_clicks,
                       (SELECT COUNT(DISTINCT c.ip_hash) FROM jb_promo_clicks c WHERE c.product_id IN (b.slug, CONCAT('cb_', b.id)) AND $botExclude) AS unique_ips
                FROM 9s_custom_banners b
                WHERE b.deleted_at IS NULL
                ORDER BY human_clicks DESC
            ")->fetchAll();

            $botNoAlias = bot_sql_exclude_condition();
            $agg = $pdo->query("
                SELECT product_id, COUNT(*) AS human_clicks, COUNT(DISTINCT ip_hash) AS unique_ips
                FROM jb_promo_clicks
                WHERE $botNoAlias AND product_id IS NOT NULL AND product_id != ''
                GROUP BY product_id
                ORDER BY human_clicks DESC
                LIMIT 25
            ")->fetchAll();

            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, []);
            return [
                'custom_banners' => $custom,
                'top_promo_targets' => $agg,
            ];

        // =================================================================
        // Meta Social Publishing Tools
        // =================================================================
        case 'list_social_accounts':
            require_once dirname(__DIR__) . '/migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $includeDisabled = !empty($args['include_disabled']);
            $sql = "
                SELECT id, page_id, page_name, page_picture, ig_user_id, ig_username, ig_picture,
                       token_expires_at, token_status, token_error, is_enabled, last_tested_at
                FROM social_accounts
                WHERE disconnected_at IS NULL
            " . ($includeDisabled ? "" : " AND is_enabled = 1") . "
                ORDER BY id ASC
            ";
            $rows = $pdo->query($sql)->fetchAll();
            $accounts = [];
            foreach ($rows as $r) {
                $accounts[] = [
                    'id' => (int) $r['id'],
                    'page_id' => $r['page_id'],
                    'page_name' => $r['page_name'],
                    'page_picture' => $r['page_picture'],
                    'has_instagram' => !empty($r['ig_user_id']),
                    'ig_user_id' => $r['ig_user_id'],
                    'ig_username' => $r['ig_username'],
                    'is_enabled' => (bool) $r['is_enabled'],
                    'token_status' => $r['token_status'],
                    'token_expires_at' => $r['token_expires_at'],
                    'token_error' => $r['token_error'],
                    'last_tested_at' => $r['last_tested_at'],
                ];
            }
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, ['count' => count($accounts)]);
            return ['accounts' => $accounts, 'count' => count($accounts)];

        case 'upload_social_media':
            require_once dirname(__DIR__) . '/migrations/migrate.php';
            require_once dirname(__DIR__) . '/meta-social/MediaManager.php';
            meta_social_ensure_tables($pdo);

            $url = trim((string) ($args['url'] ?? ''));
            $b64 = trim((string) ($args['base64'] ?? ''));
            $fname = trim((string) ($args['filename'] ?? 'upload.jpg'));
            if ($url === '' && $b64 === '') {
                throw new InvalidArgumentException('Provide either "url" (HTTPS) or "base64" to upload media.');
            }
            if ($url !== '' && $b64 !== '') {
                throw new InvalidArgumentException('Provide only one of "url" or "base64", not both.');
            }

            $mgr = new MetaSocialMediaManager($pdo);
            $uploaded = $url !== ''
                ? $mgr->uploadFromUrl($url)
                : $mgr->uploadFromBase64($b64, $fname !== '' ? $fname : 'upload.jpg');

            mcp_audit_log($pdo, $auth, $name, (int) $uploaded['id'], 'CREATE', 201, ['media_type' => $uploaded['media_type']]);
            return [
                'media_id' => (int) $uploaded['id'],
                'media_type' => $uploaded['media_type'],
                'mime_type' => $uploaded['mime_type'],
                'width' => $uploaded['width'],
                'height' => $uploaded['height'],
                'file_size' => $uploaded['file_size'],
                'public_url' => $uploaded['public_url'],
                'jpeg_public_url' => $uploaded['jpeg_public_url'],
            ];

        case 'create_social_post':
            require_once dirname(__DIR__) . '/migrations/migrate.php';
            require_once dirname(__DIR__) . '/meta-social/MetaPublisherService.php';
            meta_social_ensure_tables($pdo);

            $idempotencyKey = trim((string) ($args['idempotency_key'] ?? ''));
            if ($idempotencyKey !== '') {
                $idempotencyKey = substr($idempotencyKey, 0, 120);
                $dupStmt = $pdo->prepare("SELECT id FROM social_posts WHERE idempotency_key = ? AND deleted_at IS NULL LIMIT 1");
                $dupStmt->execute([$idempotencyKey]);
                $existingId = (int) ($dupStmt->fetchColumn() ?: 0);
                if ($existingId > 0) {
                    $existingPost = mcp_fetch_social_post($pdo, $existingId);
                    mcp_audit_log($pdo, $auth, $name, $existingId, 'READ', 200, ['deduplicated' => true]);
                    return [
                        'deduplicated' => true,
                        'message' => 'A post with this idempotency_key already exists; returning existing post.',
                        'post' => $existingPost,
                    ];
                }
            }

            $caption = trim((string) ($args['caption'] ?? ''));
            $firstComment = trim((string) ($args['first_comment'] ?? ''));
            $mediaIds = array_values(array_unique(array_filter(array_map('intval', is_array($args['media_ids'] ?? null) ? $args['media_ids'] : []), static fn($v) => $v > 0)));
            $targetAccountIds = array_values(array_unique(array_filter(array_map('intval', is_array($args['targets'] ?? null) ? $args['targets'] : []), static fn($v) => $v > 0)));
            $requestedPlatforms = is_array($args['platforms'] ?? null) ? array_values(array_unique(array_map('strtolower', array_map('strval', $args['platforms'])))) : [];

            if ($caption === '' && empty($mediaIds)) {
                throw new InvalidArgumentException('caption or at least one media_id is required.');
            }
            if (empty($targetAccountIds)) {
                throw new InvalidArgumentException('targets must contain at least one connected social_accounts.id.');
            }
            if (count($mediaIds) > 10) {
                throw new InvalidArgumentException('Maximum 10 media items allowed per post.');
            }

            // Default status for MCP is ALWAYS 'pending' unless explicitly specified
            $requestedStatus = strtolower(trim((string) ($args['status'] ?? 'pending')));
            if (!in_array($requestedStatus, ['pending', 'draft', 'scheduled', 'publish_now'], true)) {
                throw new InvalidArgumentException('Invalid status. Allowed: pending, draft, scheduled, publish_now.');
            }

            $scheduledUtc = null;
            if ($requestedStatus === 'scheduled') {
                $rawSched = trim((string) ($args['scheduled_at'] ?? ''));
                if ($rawSched === '') {
                    throw new InvalidArgumentException('scheduled_at is required when status is "scheduled".');
                }
                $scheduledUtc = mcp_parse_social_scheduled_at($rawSched);
            }

            $resolvedTargets = mcp_resolve_social_targets($pdo, $targetAccountIds, $requestedPlatforms);
            $hasInstagram = false;
            foreach ($resolvedTargets as $rt) {
                if ($rt['platform'] === 'instagram') {
                    $hasInstagram = true;
                    break;
                }
            }
            if ($hasInstagram) {
                if (mb_strlen($caption, 'UTF-8') > 2200) {
                    throw new InvalidArgumentException('Instagram captions cannot exceed 2200 characters.');
                }
                if (empty($mediaIds)) {
                    throw new InvalidArgumentException('Instagram requires at least one image or video (media_ids).');
                }
            }

            // Validate media rows exist & constraints (video cannot be mixed with carousel)
            if (!empty($mediaIds)) {
                $ph = implode(',', array_fill(0, count($mediaIds), '?'));
                $mCheck = $pdo->prepare("SELECT id, media_type FROM social_post_media WHERE id IN ($ph)");
                $mCheck->execute($mediaIds);
                $mRows = $mCheck->fetchAll();
                if (count($mRows) !== count($mediaIds)) {
                    throw new InvalidArgumentException('One or more media_ids were not found. Upload media first with upload_social_media.');
                }
                $videoCount = count(array_filter($mRows, static fn($m) => $m['media_type'] === 'video'));
                if ($videoCount > 0 && count($mRows) > 1) {
                    throw new InvalidArgumentException('A video post cannot be combined with other media items.');
                }
            }

            $dbStatus = $requestedStatus === 'publish_now' ? 'publishing' : $requestedStatus;
            $pdo->beginTransaction();
            try {
                $ins = $pdo->prepare("
                    INSERT INTO social_posts (caption, first_comment, status, scheduled_at, created_by, source, idempotency_key)
                    VALUES (?, ?, ?, ?, ?, 'mcp', ?)
                ");
                $ins->execute([
                    $caption,
                    $firstComment !== '' ? $firstComment : null,
                    $dbStatus,
                    $scheduledUtc,
                    (int) ($auth['user_id'] ?? 1),
                    $idempotencyKey !== '' ? $idempotencyKey : null,
                ]);
                $postId = (int) $pdo->lastInsertId();

                foreach ($mediaIds as $idx => $mid) {
                    $pdo->prepare("UPDATE social_post_media SET post_id = ?, sort_order = ? WHERE id = ? AND (post_id IS NULL OR post_id = ?)")
                        ->execute([$postId, $idx, $mid, $postId]);
                }

                $cStat = $firstComment !== '' ? 'pending' : 'none';
                $insT = $pdo->prepare("
                    INSERT INTO social_post_targets (post_id, account_id, platform, status, comment_status)
                    VALUES (?, ?, ?, 'pending', ?)
                ");
                foreach ($resolvedTargets as $rt) {
                    $insT->execute([$postId, $rt['account_id'], $rt['platform'], $cStat]);
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }

            $publishReport = null;
            if ($requestedStatus === 'publish_now') {
                $svc = new MetaPublisherService($pdo);
                $publishReport = $svc->publishPost($postId, false, false);
            }

            $post = mcp_fetch_social_post($pdo, $postId);
            mcp_audit_log($pdo, $auth, $name, $postId, 'CREATE', 201, ['status' => $post['status'] ?? $dbStatus]);
            return [
                'deduplicated' => false,
                'post' => $post,
                'publish_report' => $publishReport,
                'note' => $requestedStatus === 'pending'
                    ? 'Post saved as "pending" in the dashboard for manual approval.'
                    : null,
            ];

        case 'get_social_post':
            require_once dirname(__DIR__) . '/migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $postId = (int) ($args['id'] ?? 0);
            if ($postId <= 0) {
                throw new InvalidArgumentException('Valid integer id is required.');
            }
            $post = mcp_fetch_social_post($pdo, $postId);
            if (!$post) {
                throw new InvalidArgumentException("Social post #$postId not found.");
            }
            mcp_audit_log($pdo, $auth, $name, $postId, 'READ', 200, []);
            return ['post' => $post];

        case 'list_social_posts':
            require_once dirname(__DIR__) . '/migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $where = ['p.deleted_at IS NULL'];
            $bind = [];
            if (!empty($args['status'])) {
                $where[] = 'p.status = ?';
                $bind[] = (string) $args['status'];
            }
            if (!empty($args['source']) && in_array($args['source'], ['dashboard', 'mcp'], true)) {
                $where[] = 'p.source = ?';
                $bind[] = (string) $args['source'];
            }
            if (!empty($args['account_id'])) {
                $where[] = 'EXISTS (SELECT 1 FROM social_post_targets t WHERE t.post_id = p.id AND t.account_id = ?)';
                $bind[] = (int) $args['account_id'];
            }
            $limit = max(1, min(50, (int) ($args['limit'] ?? 20)));
            $st = $pdo->prepare("SELECT p.id FROM social_posts p WHERE " . implode(' AND ', $where) . " ORDER BY p.id DESC LIMIT $limit");
            $st->execute($bind);
            $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $posts = [];
            foreach ($ids as $pid) {
                $row = mcp_fetch_social_post($pdo, $pid);
                if ($row) {
                    $posts[] = $row;
                }
            }
            mcp_audit_log($pdo, $auth, $name, null, 'READ', 200, ['count' => count($posts)]);
            return ['posts' => $posts, 'count' => count($posts)];

        case 'update_social_post':
            require_once dirname(__DIR__) . '/migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $postId = (int) ($args['id'] ?? 0);
            if ($postId <= 0) {
                throw new InvalidArgumentException('Valid integer id is required.');
            }
            $st = $pdo->prepare("SELECT * FROM social_posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
            $st->execute([$postId]);
            $existing = $st->fetch();
            if (!$existing) {
                throw new InvalidArgumentException("Social post #$postId not found.");
            }
            if (in_array($existing['status'], ['published', 'publishing'], true)) {
                throw new InvalidArgumentException('Cannot update a post that is already published or currently publishing.');
            }

            $caption = array_key_exists('caption', $args) ? trim((string) $args['caption']) : (string) $existing['caption'];
            $firstComment = array_key_exists('first_comment', $args)
                ? trim((string) $args['first_comment'])
                : trim((string) ($existing['first_comment'] ?? ''));
            $newStatus = array_key_exists('status', $args) ? strtolower(trim((string) $args['status'])) : (string) $existing['status'];
            if (!in_array($newStatus, ['pending', 'draft', 'scheduled', 'failed', 'partial'], true)) {
                throw new InvalidArgumentException('Invalid status for update_social_post. Use publish_social_post to publish immediately.');
            }

            $scheduledUtc = $existing['scheduled_at'];
            if ($newStatus === 'scheduled') {
                if (array_key_exists('scheduled_at', $args)) {
                    $scheduledUtc = mcp_parse_social_scheduled_at((string) $args['scheduled_at']);
                } elseif (empty($scheduledUtc) || strtotime((string) $scheduledUtc . ' UTC') <= time()) {
                    throw new InvalidArgumentException('A future scheduled_at timestamp is required when status is "scheduled".');
                }
            } elseif (array_key_exists('status', $args) && $newStatus !== 'scheduled') {
                $scheduledUtc = null;
            }

            $pdo->beginTransaction();
            try {
                $pdo->prepare("
                    UPDATE social_posts
                    SET caption = ?, first_comment = ?, status = ?, scheduled_at = ?
                    WHERE id = ?
                ")->execute([
                    $caption,
                    $firstComment !== '' ? $firstComment : null,
                    $newStatus,
                    $scheduledUtc,
                    $postId,
                ]);

                if (array_key_exists('media_ids', $args) && is_array($args['media_ids'])) {
                    $mediaIds = array_values(array_unique(array_filter(array_map('intval', $args['media_ids']), static fn($v) => $v > 0)));
                    if (count($mediaIds) > 10) {
                        throw new InvalidArgumentException('Maximum 10 media items allowed.');
                    }
                    $pdo->prepare("UPDATE social_post_media SET post_id = NULL WHERE post_id = ?")->execute([$postId]);
                    foreach ($mediaIds as $idx => $mid) {
                        $pdo->prepare("UPDATE social_post_media SET post_id = ?, sort_order = ? WHERE id = ? AND (post_id IS NULL OR post_id = ?)")
                            ->execute([$postId, $idx, $mid, $postId]);
                    }
                }

                if (array_key_exists('targets', $args) && is_array($args['targets'])) {
                    $targetAccountIds = array_values(array_unique(array_filter(array_map('intval', $args['targets']), static fn($v) => $v > 0)));
                    $requestedPlatforms = is_array($args['platforms'] ?? null) ? array_values(array_unique(array_map('strtolower', array_map('strval', $args['platforms'])))) : [];
                    $resolvedTargets = mcp_resolve_social_targets($pdo, $targetAccountIds, $requestedPlatforms);
                    $pdo->prepare("DELETE FROM social_post_targets WHERE post_id = ? AND status != 'published'")->execute([$postId]);
                    $cStat = $firstComment !== '' ? 'pending' : 'none';
                    $insT = $pdo->prepare("
                        INSERT IGNORE INTO social_post_targets (post_id, account_id, platform, status, comment_status)
                        VALUES (?, ?, ?, 'pending', ?)
                    ");
                    foreach ($resolvedTargets as $rt) {
                        $insT->execute([$postId, $rt['account_id'], $rt['platform'], $cStat]);
                    }
                } else {
                    $cStat = $firstComment !== '' ? 'pending' : 'none';
                    $pdo->prepare("UPDATE social_post_targets SET comment_status = ? WHERE post_id = ? AND comment_status != 'published'")
                        ->execute([$cStat, $postId]);
                }

                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }

            $post = mcp_fetch_social_post($pdo, $postId);
            mcp_audit_log($pdo, $auth, $name, $postId, 'UPDATE', 200, ['status' => $post['status'] ?? $newStatus]);
            return ['post' => $post];

        case 'publish_social_post':
            require_once dirname(__DIR__) . '/migrations/migrate.php';
            require_once dirname(__DIR__) . '/meta-social/MetaPublisherService.php';
            meta_social_ensure_tables($pdo);
            $postId = (int) ($args['id'] ?? 0);
            if ($postId <= 0) {
                throw new InvalidArgumentException('Valid integer id is required.');
            }
            $retryOnly = !empty($args['retry_failed_only']);
            $svc = new MetaPublisherService($pdo);
            $report = $svc->publishPost($postId, $retryOnly, false);
            $post = mcp_fetch_social_post($pdo, $postId);
            mcp_audit_log($pdo, $auth, $name, $postId, 'UPDATE', !empty($report['ok']) ? 200 : 422, ['status' => $report['status'] ?? null]);
            return [
                'publish_report' => $report,
                'post' => $post,
            ];

        case 'delete_social_post':
            require_once dirname(__DIR__) . '/migrations/migrate.php';
            meta_social_ensure_tables($pdo);
            $postId = (int) ($args['id'] ?? 0);
            if ($postId <= 0) {
                throw new InvalidArgumentException('Valid integer id is required.');
            }
            $st = $pdo->prepare("UPDATE social_posts SET deleted_at = NOW() WHERE id = ? AND deleted_at IS NULL");
            $st->execute([$postId]);
            if ($st->rowCount() === 0) {
                throw new InvalidArgumentException("Social post #$postId not found or already deleted.");
            }
            mcp_audit_log($pdo, $auth, $name, $postId, 'DELETE', 200, []);
            return [
                'deleted' => true,
                'id' => $postId,
                'note' => 'Post soft-deleted from the 9sty dashboard only. Posts already published on Facebook or Instagram are NOT deleted on Meta.',
            ];

        default:
            throw new InvalidArgumentException("Unknown tool: $name");
    }
}

function mcp_parse_social_scheduled_at(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        throw new InvalidArgumentException('scheduled_at cannot be empty.');
    }
    $casaTz = new DateTimeZone('Africa/Casablanca');
    $utcTz = new DateTimeZone('UTC');
    try {
        $hasExplicitTz = (bool) preg_match('/(Z|[+\-]\d{2}:?\d{2})$/i', $raw);
        $dt = $hasExplicitTz ? new DateTimeImmutable($raw) : new DateTimeImmutable($raw, $casaTz);
        $utcDt = $dt->setTimezone($utcTz);
    } catch (Throwable $e) {
        throw new InvalidArgumentException('Invalid scheduled_at format. Use YYYY-MM-DD HH:MM (Africa/Casablanca) or ISO-8601.');
    }
    if ($utcDt->getTimestamp() <= time() + 15) {
        throw new InvalidArgumentException('scheduled_at must be in the future (Africa/Casablanca timezone).');
    }
    return $utcDt->format('Y-m-d H:i:s');
}

function mcp_resolve_social_targets(PDO $pdo, array $accountIds, array $requestedPlatforms): array
{
    $ph = implode(',', array_fill(0, count($accountIds), '?'));
    $st = $pdo->prepare("
        SELECT id, page_name, ig_user_id, is_enabled
        FROM social_accounts
        WHERE id IN ($ph) AND disconnected_at IS NULL AND is_enabled = 1
    ");
    $st->execute($accountIds);
    $accounts = $st->fetchAll();
    if (empty($accounts)) {
        throw new InvalidArgumentException('No enabled connected social accounts matched the provided targets.');
    }

    $resolved = [];
    foreach ($accounts as $acc) {
        $hasIg = !empty($acc['ig_user_id']);
        if (empty($requestedPlatforms)) {
            $plats = $hasIg ? ['facebook', 'instagram'] : ['facebook'];
        } else {
            $plats = [];
            foreach ($requestedPlatforms as $p) {
                if ($p === 'facebook') {
                    $plats[] = 'facebook';
                } elseif ($p === 'instagram') {
                    if (!$hasIg) {
                        throw new InvalidArgumentException("Account #{$acc['id']} ({$acc['page_name']}) has no linked Instagram Business account.");
                    }
                    $plats[] = 'instagram';
                }
            }
        }
        foreach (array_unique($plats) as $p) {
            $resolved[] = ['account_id' => (int) $acc['id'], 'platform' => $p];
        }
    }
    if (empty($resolved)) {
        throw new InvalidArgumentException('No valid (account, platform) targets resolved.');
    }
    return $resolved;
}

function mcp_fetch_social_post(PDO $pdo, int $postId): ?array
{
    $st = $pdo->prepare("SELECT * FROM social_posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
    $st->execute([$postId]);
    $p = $st->fetch();
    if (!$p) {
        return null;
    }

    $mSt = $pdo->prepare("
        SELECT id, media_type, mime_type, width, height, file_size, public_url, jpeg_public_url, sort_order
        FROM social_post_media
        WHERE post_id = ?
        ORDER BY sort_order ASC, id ASC
    ");
    $mSt->execute([$postId]);
    $media = $mSt->fetchAll();

    $tSt = $pdo->prepare("
        SELECT t.id, t.account_id, t.platform, t.status, t.remote_post_id, t.permalink,
               t.comment_status, t.comment_id, t.comment_error, t.last_error, t.attempts,
               t.next_retry_at, t.published_at, a.page_name, a.ig_username
        FROM social_post_targets t
        JOIN social_accounts a ON a.id = t.account_id
        WHERE t.post_id = ?
        ORDER BY t.id ASC
    ");
    $tSt->execute([$postId]);
    $targets = $tSt->fetchAll();

    $schedCasa = null;
    if (!empty($p['scheduled_at'])) {
        try {
            $dt = new DateTimeImmutable((string) $p['scheduled_at'], new DateTimeZone('UTC'));
            $schedCasa = $dt->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('Y-m-d H:i:s');
        } catch (Throwable $e) {
        }
    }

    return [
        'id' => (int) $p['id'],
        'caption' => $p['caption'],
        'first_comment' => $p['first_comment'],
        'status' => $p['status'],
        'source' => $p['source'],
        'idempotency_key' => $p['idempotency_key'],
        'scheduled_at_utc' => $p['scheduled_at'],
        'scheduled_at_casablanca' => $schedCasa,
        'published_at' => $p['published_at'],
        'created_at' => $p['created_at'],
        'media' => $media,
        'targets' => $targets,
    ];
}

// =========================================================================
// JSON-RPC 2.0 Request Processing
// =========================================================================

function mcp_handle_jsonrpc_message(PDO $pdo, array $auth, array $req): ?array
{
    $hasId = array_key_exists('id', $req);
    $id = $req['id'] ?? null;
    $method = (string) ($req['method'] ?? '');
    $params = is_array($req['params'] ?? null) ? $req['params'] : [];

    // JSON-RPC notification (no id -> no response payload)
    if (!$hasId) {
        return null;
    }

    if (($req['jsonrpc'] ?? '') !== '2.0' || $method === '') {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => -32600, 'message' => 'Invalid JSON-RPC 2.0 request.'],
        ];
    }

    switch ($method) {
        case 'initialize':
            $requestedVer = (string) ($params['protocolVersion'] ?? '2025-03-26');
            $supportedVers = ['2024-11-05', '2025-03-26', '2025-06-18', '2025-11-25'];
            $negotiatedVer = in_array($requestedVer, $supportedVers, true) ? $requestedVer : '2025-03-26';
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'protocolVersion' => $negotiatedVer,
                    'capabilities' => [
                        'tools' => ['listChanged' => false],
                        'prompts' => ['listChanged' => false],
                        'resources' => ['subscribe' => false, 'listChanged' => false],
                    ],
                    'serverInfo' => [
                        'name' => '9sty-news-mcp',
                        'title' => '9sty.com Arabic News & SEO MCP Server',
                        'version' => '1.0.0',
                    ],
                    'instructions' => mcp_seo_guidelines_text(),
                ],
            ];

        case 'ping':
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => new stdClass(),
            ];

        case 'tools/list':
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'tools' => mcp_visible_tools_for_auth($auth),
                ],
            ];

        case 'tools/call':
            $toolName = (string) ($params['name'] ?? '');
            $toolArgs = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
            $toolDef = mcp_find_tool($toolName);
            if ($toolDef === null) {
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => ['code' => -32601, 'message' => "Tool not found: $toolName"],
                ];
            }
            if (!empty($toolDef['required_scopes']) && !mcp_has_any_scope($auth, $toolDef['required_scopes'])) {
                mcp_audit_log($pdo, $auth, $toolName, null, 'READ', 403, ['error' => 'insufficient_scope']);
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'error' => [
                        'code' => -32003,
                        'message' => 'Permission denied. Required scope(s): ' . implode(' OR ', $toolDef['required_scopes']) . '. Granted scopes: ' . implode(', ', $auth['scopes']),
                    ],
                ];
            }

            try {
                $output = mcp_execute_tool($pdo, $auth, $toolName, $toolArgs);
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode($output, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
                            ],
                        ],
                        'isError' => false,
                    ],
                ];
            } catch (Throwable $e) {
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE),
                            ],
                        ],
                        'isError' => true,
                    ],
                ];
            }

        case 'prompts/list':
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'prompts' => [
                        [
                            'name' => 'publish_seo_news_article',
                            'description' => 'Step-by-step SEO editorial workflow to research, write, and publish a news article on 9sty.com.',
                            'arguments' => [
                                ['name' => 'topic', 'description' => 'News event, keyword, or source notes to cover', 'required' => true],
                            ],
                        ],
                        [
                            'name' => 'daily_news_strategy',
                            'description' => 'Analyze top-performing posts & visitor stats to decide the highest-impact news angles.',
                            'arguments' => [],
                        ],
                    ],
                ],
            ];

        case 'prompts/get':
            $pName = (string) ($params['name'] ?? '');
            $pArgs = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
            if ($pName === 'publish_seo_news_article') {
                $topic = trim((string) ($pArgs['topic'] ?? 'الخبر المطلوب'));
                $promptText = mcp_seo_guidelines_text() . "\n\n---\nTask: Write and publish an SEO-optimized Arabic news article about: **$topic**.\n1. Call `list_categories` and `list_posts` (search for related coverage).\n2. If `analytics:read` is enabled, inspect `get_top_performing_posts`.\n3. Draft clean journalistic HTML (`<h2>`, `<p>`, internal link if relevant), 45-65 char title, 120-155 char meta_description.\n4. Call `create_post` and ensure `seo_score >= 80`.";
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'description' => 'SEO news publishing workflow for 9sty.com',
                        'messages' => [
                            ['role' => 'user', 'content' => ['type' => 'text', 'text' => $promptText]],
                        ],
                    ],
                ];
            }
            if ($pName === 'daily_news_strategy') {
                $promptText = "Call `get_analytics_summary` and `get_top_performing_posts` first, then recommend 5 SEO-friendly Arabic news angles that match what real human readers on 9sty.com engage with most.";
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'description' => 'Editorial analytics review for 9sty.com',
                        'messages' => [
                            ['role' => 'user', 'content' => ['type' => 'text', 'text' => $promptText]],
                        ],
                    ],
                ];
            }
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => ['code' => -32602, 'message' => "Prompt not found: $pName"],
            ];

        case 'resources/list':
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => [
                    'resources' => [
                        [
                            'uri' => '9sty://seo-guidelines',
                            'name' => '9sty SEO & Editorial Guidelines',
                            'mimeType' => 'text/markdown',
                            'description' => 'Mandatory SEO rules for headlines, descriptions, HTML headings, and factual accuracy.',
                        ],
                        [
                            'uri' => '9sty://site-categories',
                            'name' => '9sty News Categories',
                            'mimeType' => 'application/json',
                            'description' => 'Live list of active news categories and slugs on 9sty.com.',
                        ],
                    ],
                ],
            ];

        case 'resources/read':
            $uri = (string) ($params['uri'] ?? '');
            if ($uri === '9sty://seo-guidelines') {
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'contents' => [[
                            'uri' => $uri,
                            'mimeType' => 'text/markdown',
                            'text' => mcp_seo_guidelines_text(),
                        ]],
                    ],
                ];
            }
            if ($uri === '9sty://site-categories') {
                $cats = $pdo->query("SELECT id, name, slug, status FROM news_categories ORDER BY id ASC")->fetchAll();
                return [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'contents' => [[
                            'uri' => $uri,
                            'mimeType' => 'application/json',
                            'text' => json_encode($cats, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
                        ]],
                    ],
                ];
            }
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => ['code' => -32002, 'message' => "Resource not found: $uri"],
            ];

        default:
            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => ['code' => -32601, 'message' => "Method not found: $method"],
            ];
    }
}

$rawInput = file_get_contents('php://input');
$decoded = json_decode($rawInput ?: '', true);

if (!is_array($decoded)) {
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'jsonrpc' => '2.0',
        'id' => null,
        'error' => ['code' => -32700, 'message' => 'Parse error: invalid JSON body.'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Handle JSON-RPC batch array vs single object
$isBatch = array_is_list($decoded);
if ($isBatch) {
    $responses = [];
    foreach ($decoded as $item) {
        if (is_array($item)) {
            $resp = mcp_handle_jsonrpc_message($pdo, $auth, $item);
            if ($resp !== null) {
                $responses[] = $resp;
            }
        }
    }
    if (ob_get_length()) {
        ob_clean();
    }
    if (empty($responses)) {
        http_response_code(202);
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($responses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$response = mcp_handle_jsonrpc_message($pdo, $auth, $decoded);
if (ob_get_length()) {
    ob_clean();
}
if ($response === null) {
    http_response_code(202);
    exit;
}
header('Content-Type: application/json; charset=utf-8');
echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
