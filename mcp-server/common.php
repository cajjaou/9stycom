<?php
/**
 * mcp/common.php — Shared OAuth 2.0, Scope Definitions, Schema Migration, and SEO Rulebook for 9sty MCP Server.
 */

declare(strict_types=1);

if (!ob_get_level()) {
    ob_start();
}

if (!function_exists('app_debug_enabled') && file_exists(dirname(__DIR__) . '/errors.php')) {
    require_once dirname(__DIR__) . '/errors.php';
}
if (!function_exists('get_db')) {
    require_once dirname(__DIR__) . '/db.php';
}

/**
 * Canonical list of MCP OAuth Scopes with human-readable Arabic/English labels for the consent screen.
 */
function mcp_scopes_catalog(): array
{
    return [
        'posts:write' => [
            'label'       => 'نشر وتعديل الأخبار والمقالات (Create & Update Posts)',
            'description' => 'إنشاء أخبار جديدة ومنشورات قصيرة وتحديثها مع تطبيق قواعد SEO.',
            'icon'        => 'newspaper',
        ],
        'banners:write' => [
            'label'       => 'إنشاء وإدارة البنرات الإعلانية (Create Banners)',
            'description' => 'إضافة وتعديل البنرات المخصصة مع دعم كود أفلييت JanaBio.',
            'icon'        => 'image',
        ],
        'shortlinks:write' => [
            'label'       => 'إنشاء الروابط المختصرة (Create Short Links)',
            'description' => 'إنشاء روابط مختصرة (/s/code) وتوجيهها مع تتبع النقرات.',
            'icon'        => 'link-2',
        ],
        'categories:write' => [
            'label'       => 'إنشاء وإدارة الأقسام (Create Categories)',
            'description' => 'إضافة أقسام تصنيف جديدة للموقع مع عناوين ووصف SEO.',
            'icon'        => 'folder-tree',
        ],
        'emails:send' => [
            'label'       => 'إرسال رسائل البريد الإلكتروني (Sending Emails)',
            'description' => 'إرسال نشرات بريدية أو رسائل للمشتركين عبر Resend API.',
            'icon'        => 'mail',
        ],
        'analytics:read' => [
            'label'       => 'قراءة الإحصائيات والمقالات الناجحة (Read Analytics)',
            'description' => 'الاطلاع على الزوار اليوميين، أداء المنشورات، الشورتس، والبنرات.',
            'icon'        => 'bar-chart-3',
        ],
        'social:write' => [
            'label'       => 'النشر على فيسبوك وإنستغرام (Meta Social Publishing)',
            'description' => 'عرض صفحات Meta المرتبطة، رفع الوسائط، وإنشاء أو جدولة أو نشر منشورات فيسبوك وإنستغرام (تُحفظ افتراضياً بانتظار الموافقة).',
            'icon'        => 'share-2',
        ],
    ];
}

function mcp_all_scope_keys(): array
{
    return array_keys(mcp_scopes_catalog());
}

/**
 * Ensure MCP OAuth tables exist.
 */
function mcp_ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `mcp_oauth_clients` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `client_id` VARCHAR(80) NOT NULL,
              `client_secret_hash` CHAR(64) DEFAULT NULL,
              `client_name` VARCHAR(150) NOT NULL DEFAULT 'AI MCP Client',
              `redirect_uris` TEXT NOT NULL,
              `grant_types` VARCHAR(120) NOT NULL DEFAULT 'authorization_code refresh_token',
              `token_endpoint_auth_method` VARCHAR(40) NOT NULL DEFAULT 'none',
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_mcp_client_id` (`client_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `mcp_oauth_codes` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `code_hash` CHAR(64) NOT NULL,
              `client_id` VARCHAR(80) NOT NULL,
              `user_id` INT UNSIGNED NOT NULL,
              `redirect_uri` VARCHAR(500) NOT NULL,
              `scopes` VARCHAR(500) NOT NULL,
              `code_challenge` VARCHAR(255) DEFAULT NULL,
              `code_challenge_method` VARCHAR(16) DEFAULT NULL,
              `expires_at` DATETIME NOT NULL,
              `used_at` DATETIME DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_mcp_code_hash` (`code_hash`),
              KEY `idx_mcp_code_exp` (`expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `mcp_oauth_tokens` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `token_hash` CHAR(64) NOT NULL,
              `refresh_hash` CHAR(64) DEFAULT NULL,
              `client_id` VARCHAR(80) NOT NULL,
              `client_name` VARCHAR(150) NOT NULL DEFAULT 'AI MCP Client',
              `user_id` INT UNSIGNED NOT NULL,
              `scopes` VARCHAR(500) NOT NULL,
              `expires_at` DATETIME NOT NULL,
              `refresh_expires_at` DATETIME DEFAULT NULL,
              `last_used_at` DATETIME DEFAULT NULL,
              `revoked_at` DATETIME DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_mcp_token_hash` (`token_hash`),
              UNIQUE KEY `uq_mcp_refresh_hash` (`refresh_hash`),
              KEY `idx_mcp_token_client` (`client_id`),
              KEY `idx_mcp_token_revoked` (`revoked_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Throwable $e) {
        error_log('[mcp_ensure_schema] ' . $e->getMessage());
    }
}

/**
 * Determine public HTTPS base URL for OAuth metadata & canonical URLs.
 */
function mcp_base_url(): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host !== '') {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');
        $scheme = $isHttps ? 'https' : 'http';
        return $scheme . '://' . $host;
    }
    $configured = function_exists('get_setting') ? trim((string) get_setting('site_url', 'https://9sty.com')) : 'https://9sty.com';
    return rtrim($configured ?: 'https://9sty.com', '/');
}

function mcp_extract_bearer_token(): string
{
    $headers = [];
    if (function_exists('apache_request_headers')) {
        foreach (apache_request_headers() as $k => $v) {
            $headers[strtolower((string) $k)] = (string) $v;
        }
    }
    $auth = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? ($headers['authorization'] ?? '');
    if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', (string) $auth, $m)) {
        return trim($m[1]);
    }
    $xKey = $_SERVER['HTTP_X_API_KEY'] ?? ($headers['x-api-key'] ?? '');
    return trim((string) $xKey);
}

/**
 * Authenticate an incoming MCP request using OAuth access token (scoped) or legacy API key (full scopes).
 */
function mcp_authenticate_request(PDO $pdo): ?array
{
    mcp_ensure_schema($pdo);
    $rawToken = mcp_extract_bearer_token();
    if ($rawToken === '') {
        return null;
    }

    $hash = hash('sha256', $rawToken);

    // 1) Check OAuth access token (`mcp_oauth_tokens`)
    $stmt = $pdo->prepare("
        SELECT id, client_id, client_name, user_id, scopes, expires_at, revoked_at
        FROM mcp_oauth_tokens
        WHERE token_hash = ?
        LIMIT 1
    ");
    $stmt->execute([$hash]);
    $tok = $stmt->fetch();
    if ($tok) {
        if ($tok['revoked_at'] !== null || strtotime((string) $tok['expires_at']) <= time()) {
            return null;
        }
        try {
            $pdo->prepare("UPDATE mcp_oauth_tokens SET last_used_at = NOW() WHERE id = ?")->execute([(int) $tok['id']]);
        } catch (Throwable $e) {
        }
        $scopeList = array_values(array_filter(preg_split('/[\s,]+/', trim((string) $tok['scopes'])) ?: []));
        return [
            'auth_type'   => 'oauth',
            'token_id'    => (int) $tok['id'],
            'client_id'   => (string) $tok['client_id'],
            'client_name' => (string) $tok['client_name'],
            'user_id'     => (int) $tok['user_id'],
            'scopes'      => $scopeList,
        ];
    }

    // 2) Fallback: allow existing Admin REST API Keys (`api_keys`) if configured manually
    try {
        $kStmt = $pdo->prepare("SELECT id, name, is_active, revoked_at FROM api_keys WHERE key_hash = ? LIMIT 1");
        $kStmt->execute([$hash]);
        $keyRow = $kStmt->fetch();
        if ($keyRow && (int) $keyRow['is_active'] === 1 && $keyRow['revoked_at'] === null) {
            $pdo->prepare("UPDATE api_keys SET last_used_at = NOW() WHERE id = ?")->execute([(int) $keyRow['id']]);
            return [
                'auth_type'   => 'api_key',
                'token_id'    => (int) $keyRow['id'],
                'client_id'   => 'api_key_' . $keyRow['id'],
                'client_name' => (string) $keyRow['name'],
                'user_id'     => 1,
                'scopes'      => mcp_all_scope_keys(),
            ];
        }
    } catch (Throwable $e) {
    }

    return null;
}

function mcp_has_scope(array $auth, string $requiredScope): bool
{
    $scopes = $auth['scopes'] ?? [];
    if (in_array('*', $scopes, true) || in_array('full', $scopes, true)) {
        return true;
    }
    return in_array($requiredScope, $scopes, true);
}

function mcp_has_any_scope(array $auth, array $candidates): bool
{
    foreach ($candidates as $sc) {
        if (mcp_has_scope($auth, $sc)) {
            return true;
        }
    }
    return false;
}

/**
 * Audit MCP tool calls in `api_logs` so the admin sees every AI action in Dashboard -> API Logs.
 */
function mcp_audit_log(PDO $pdo, array $auth, string $toolName, ?string $recordId, string $actionType, int $statusCode, array $args = []): void
{
    try {
        $sanitized = $args;
        foreach (['content', 'body_html'] as $longField) {
            if (isset($sanitized[$longField]) && is_string($sanitized[$longField]) && mb_strlen($sanitized[$longField]) > 180) {
                $sanitized[$longField] = mb_substr($sanitized[$longField], 0, 180) . '...';
            }
        }
        $summary = json_encode($sanitized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($summary !== false && strlen($summary) > 1500) {
            $summary = substr($summary, 0, 1497) . '...';
        }
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $ip = substr(trim(explode(',', (string) $ip)[0]), 0, 45);

        $stmt = $pdo->prepare("
            INSERT INTO api_logs
                (api_key_id, api_key_name, method, endpoint, resource, record_id, action_type, status_code, payload_summary, ip_address)
            VALUES (?, ?, 'MCP', ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            null,
            'MCP: ' . ($auth['client_name'] ?? 'AI'),
            '/mcp/' . $toolName,
            $toolName,
            $recordId,
            $actionType,
            $statusCode,
            $summary ?: null,
            $ip,
        ]);
    } catch (Throwable $e) {
    }
}

/**
 * Complete Editorial & SEO Guidelines returned to the AI on `initialize`, `get_seo_guidelines`, and prompts.
 */
function mcp_seo_guidelines_text(): string
{
    return <<<'TXT'
# 9sty.com Editorial & SEO Guidelines (قواعد النشر والسيو الإلزامية)

You are the official AI News Editor for **9sty.com** (أخبار المغرب). Every article you publish MUST follow these SEO & editorial rules:

## 1. Pre-Publish Workflow
1. Call `list_categories` first to pick the exact `category_id` (or create one if `categories:write` is granted).
2. If `analytics:read` is granted, call `get_top_performing_posts` to understand what topics and formats attract the most real human readers.
3. Call `list_posts` with a keyword search before publishing to avoid duplicate coverage and find 1-2 related articles for internal linking.

## 2. Title & Slug Rules
- **Title (`title`)**: Clear, journalistic Arabic headline, **45–65 characters** (max 70), putting the primary keyword near the beginning. No clickbait lies or ALL-CAPS spam.
- **Meta Title (`meta_title`)**: Concise SEO title (`50–65` chars), ending or aligned with primary keyword.
- **Slug (`slug`)**: Clean URL-friendly slug derived from the headline/keywords (e.g., Arabic words separated by hyphens or clean transliteration, no stop-word clutter).

## 3. Meta Description & Excerpt Rules
- **Meta Description (`meta_description`)**: **120–155 characters**, summarizes the news value, includes the main keyword naturally, and invites clicks.
- **Excerpt (`excerpt`)**: **130–200 characters** crisp summary shown on cards and RSS/social previews.
- **Keywords (`keywords`)**: 4–8 relevant comma-separated Arabic keywords/entities.

## 4. Article Content Structure (`content`)
- Minimum **300–600+ words** for full news articles (`post_type = "article"`), or concise **60–180 words** for breaking short posts (`post_type = "post"`).
- **Formatting**: Use clean HTML tags (`<p>`, `<h2>`, `<h3>`, `<ul>`, `<li>`, `<strong>`, `<blockquote>`).
- **Lead Paragraph**: Answer *Who, What, Where, When, Why* in the first 2–3 sentences with the primary keyword included naturally.
- **Subheadings**: Use at least **2–3 `<h2>` / `<h3>` headings** with secondary keywords for readability and Featured Snippets.
- **Paragraphs**: Keep paragraphs short (2–4 sentences each) for mobile readers.
- **Internal Links**: Include 1–2 contextual `<a href="https://9sty.com/...">` links to related articles when relevant.
- **Image (`image`)**: Provide a valid image URL (downloaded automatically to CDN) or filename so `og:image` and Google Discover thumbnails work properly (`summary_large_image`).
- **Factual Integrity**: Never fabricate quotes, statistics, or dates. Stick strictly to verified facts provided by the user or retrieved sources.

## 5. SEO Audit Score
`create_post` automatically runs an SEO audit and returns an `seo_score` (0–100) + `seo_warnings`. Aim for **80+/100**.
TXT;
}

/**
 * Evaluate SEO quality of a post payload and return score (0..100) + actionable warnings.
 */
function mcp_audit_post_seo(array $data): array
{
    $score = 100;
    $warnings = [];

    $titleLen = mb_strlen(trim((string) ($data['title'] ?? '')), 'UTF-8');
    $metaTitleLen = mb_strlen(trim((string) ($data['meta_title'] ?? '')), 'UTF-8');
    $metaDescLen = mb_strlen(trim((string) ($data['meta_description'] ?? '')), 'UTF-8');
    $excerptLen = mb_strlen(trim((string) ($data['excerpt'] ?? '')), 'UTF-8');
    $contentRaw = (string) ($data['content'] ?? '');
    $plainContent = trim(strip_tags($contentRaw));
    $wordCount = count(array_filter(preg_split('/\s+/u', $plainContent) ?: []));
    $postType = ($data['post_type'] ?? 'article') === 'post' ? 'post' : 'article';

    if ($titleLen < 25 || $titleLen > 75) {
        $score -= 10;
        $warnings[] = "طول العنوان ($titleLen حرف) يُفضّل أن يكون بين 40 و70 حرفاً.";
    }
    if ($metaTitleLen < 25 || $metaTitleLen > 70) {
        $score -= 8;
        $warnings[] = "طول Meta Title ($metaTitleLen حرف) يُفضّل أن يكون بين 45 و65 حرفاً.";
    }
    if ($metaDescLen < 90 || $metaDescLen > 165) {
        $score -= 12;
        $warnings[] = "طول Meta Description ($metaDescLen حرف) يُفضّل أن يكون بين 120 و155 حرفاً.";
    }
    if ($excerptLen < 60) {
        $score -= 8;
        $warnings[] = "المقتطف (excerpt) قصير جداً؛ يُنصح بـ 120–200 حرف.";
    }
    if ($postType === 'article') {
        if ($wordCount < 200) {
            $score -= 18;
            $warnings[] = "عدد كلمات المقال ($wordCount) أقل من الحد الموصى به للسيو (250+ كلمة).";
        }
        if (!preg_match('/<h[23]\b/i', $contentRaw)) {
            $score -= 12;
            $warnings[] = "المقال لا يحتوي على عناوين فرعية <h2> أو <h3> لتحسين القراءة والسيو.";
        }
    }
    if (empty($data['keywords'])) {
        $score -= 8;
        $warnings[] = "لم يتم تحديد كلمات مفتاحية (keywords).";
    }
    if (empty($data['image'])) {
        $score -= 12;
        $warnings[] = "المقال بدون صورة غلاف؛ الصورة ضرورية لـ og:image و Google Discover.";
    }

    return [
        'score'      => max(0, $score),
        'word_count' => $wordCount,
        'warnings'   => $warnings,
    ];
}
