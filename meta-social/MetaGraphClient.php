<?php
/**
 * meta-social/MetaGraphClient.php — Reusable Meta Graph API v27.0 client
 * for account discovery, token exchange, token health inspection, and publishing.
 */

declare(strict_types=1);

require_once __DIR__ . '/Crypto.php';

class MetaGraphClient
{
    private PDO $pdo;
    private string $version;

    public function __construct(PDO $pdo, ?string $version = null)
    {
        $this->pdo = $pdo;
        $cfgVer = $version ?: (function_exists('get_setting') ? (string) get_setting('meta_graph_version', 'v27.0') : 'v27.0');
        $cfgVer = trim($cfgVer);
        if (!preg_match('/^v\d+\.\d+$/', $cfgVer)) {
            $cfgVer = 'v27.0';
        }
        $this->version = $cfgVer;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function baseUrl(): string
    {
        return 'https://graph.facebook.com/' . $this->version;
    }

    /**
     * Execute a Graph API request and log sanitized summary to social_logs.
     */
    public function request(
        string $method,
        string $endpointOrUrl,
        array $params = [],
        array $logCtx = []
    ): array {
        $method = strtoupper($method);
        $isAbsolute = str_starts_with($endpointOrUrl, 'https://');
        $url = $isAbsolute
            ? $endpointOrUrl
            : ($this->baseUrl() . '/' . ltrim($endpointOrUrl, '/'));

        $ch = curl_init();
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 35,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => '9sty-MetaPublisher/1.0',
        ];

        if ($method === 'GET' || $method === 'DELETE') {
            if (!empty($params)) {
                $sep = str_contains($url, '?') ? '&' : '?';
                $url .= $sep . http_build_query($params);
            }
            $opts[CURLOPT_URL] = $url;
            if ($method === 'DELETE') {
                $opts[CURLOPT_CUSTOMREQUEST] = 'DELETE';
            }
        } else {
            $opts[CURLOPT_URL] = $url;
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
        }

        curl_setopt_array($ch, $opts);
        $rawBody = curl_exec($ch);
        $curlErr = curl_error($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $decoded = is_string($rawBody) ? json_decode($rawBody, true) : null;
        $isOk = ($curlErr === '' && $httpCode >= 200 && $httpCode < 300 && is_array($decoded) && empty($decoded['error']));

        $errorCode = null;
        $errorSubcode = null;
        $errorMsg = null;
        $friendlyError = null;
        if (!$isOk) {
            if ($curlErr !== '') {
                $errorMsg = 'cURL error: ' . $curlErr;
                $friendlyError = 'تعذر الاتصال بخوادم Meta. تحقق من اتصال السيرفر.';
            } elseif (is_array($decoded) && !empty($decoded['error'])) {
                $err = $decoded['error'];
                $errorCode = (int) ($err['code'] ?? 0);
                $errorSubcode = (int) ($err['error_subcode'] ?? 0);
                $errorMsg = (string) ($err['message'] ?? 'Unknown Meta Graph API error');
                $friendlyError = self::translateGraphError($errorCode, $errorSubcode, $errorMsg);
            } else {
                $errorMsg = 'HTTP ' . $httpCode . ' unexpected response from Meta.';
                $friendlyError = 'استجابة غير متوقعة من Meta (HTTP ' . $httpCode . ').';
            }
        }

        $this->writeLog(
            $logCtx['post_id'] ?? null,
            $logCtx['target_id'] ?? null,
            $logCtx['account_id'] ?? null,
            $logCtx['platform'] ?? 'meta',
            $logCtx['action'] ?? ($method . ' ' . ($isAbsolute ? 'graph_next' : $endpointOrUrl)),
            $httpCode,
            ['method' => $method, 'endpoint' => MetaSocialCrypto::redactForLog($endpointOrUrl), 'params' => MetaSocialCrypto::redactForLog($params)],
            is_array($decoded) ? MetaSocialCrypto::redactForLog($decoded) : MetaSocialCrypto::redactForLog((string) $rawBody)
        );

        return [
            'ok'             => $isOk,
            'http_status'    => $httpCode,
            'data'           => is_array($decoded) ? $decoded : [],
            'error_code'     => $errorCode,
            'error_subcode'  => $errorSubcode,
            'error_message'  => $errorMsg,
            'friendly_error' => $friendlyError,
            'is_temporary'   => self::isTemporaryError($httpCode, $errorCode),
        ];
    }

    public static function translateGraphError(?int $code, ?int $subcode, string $raw): string
    {
        if ($code === 190) {
            return 'انتهت صلاحية رمز الوصول (Access Token) أو تم إلغاؤه. يرجى تجديد التوكن وإعادة اكتشاف الحسابات.';
        }
        if (in_array($code, [10, 200, 294], true)) {
            return 'صلاحية مفقودة في التوكن (تأكد من منح pages_show_list, pages_manage_posts, pages_read_engagement, read_insights, instagram_basic, instagram_content_publish, instagram_manage_comments): ' . $raw;
        }
        if (in_array($code, [4, 17, 32, 613], true)) {
            return 'تم تجاوز حد الطلبات المؤقت من Meta (Rate Limit). سيتم المحاولة لاحقاً.';
        }
        if ($code === 9007) {
            return 'الوسائط لا تزال قيد المعالجة على خوادم إنستغرام.';
        }
        return 'خطأ من Meta (' . ($code ?: 'API') . '): ' . $raw;
    }

    public static function isTemporaryError(int $httpStatus, ?int $code): bool
    {
        if ($httpStatus === 0 || $httpStatus >= 500 || $httpStatus === 429) {
            return true;
        }
        return in_array($code, [1, 2, 4, 17, 32, 613, 9007], true);
    }

    /**
     * Exchange short-lived user token for a long-lived (~60-day) user token.
     */
    public function exchangeLongLivedUserToken(string $appId, string $appSecret, string $userToken): array
    {
        return $this->request('GET', '/oauth/access_token', [
            'grant_type'        => 'fb_exchange_token',
            'client_id'         => $appId,
            'client_secret'     => $appSecret,
            'fb_exchange_token' => $userToken,
        ], ['action' => 'exchange_long_lived_token']);
    }

    /**
     * Inspect token validity, expiry timestamp, and granted permissions via /debug_token.
     */
    public function debugToken(string $appId, string $appSecret, string $inputToken): array
    {
        return $this->request('GET', '/debug_token', [
            'input_token'  => $inputToken,
            'access_token' => $appId . '|' . $appSecret,
        ], ['action' => 'debug_token']);
    }

    /**
     * Discover all managed Facebook Pages & linked Instagram Business profiles (with full pagination).
     */
    public function discoverManagedPages(string $userAccessToken): array
    {
        $pages = [];
        $nextUrl = null;
        $pageGuard = 0;

        do {
            $pageGuard++;
            if ($nextUrl !== null) {
                $res = $this->request('GET', $nextUrl, [], ['action' => 'discover_pages_next_' . $pageGuard]);
            } else {
                $res = $this->request('GET', '/me/accounts', [
                    'fields'       => 'id,name,access_token,picture.type(large){url},instagram_business_account{id,username,profile_picture_url}',
                    'limit'        => 50,
                    'access_token' => $userAccessToken,
                ], ['action' => 'discover_pages']);
            }

            if (!$res['ok']) {
                return ['ok' => false, 'pages' => $pages, 'error' => $res['friendly_error'] ?: $res['error_message'], 'error_code' => $res['error_code']];
            }

            foreach (($res['data']['data'] ?? []) as $row) {
                if (empty($row['id']) || empty($row['access_token'])) {
                    continue;
                }
                $ig = is_array($row['instagram_business_account'] ?? null) ? $row['instagram_business_account'] : null;
                $pages[] = [
                    'page_id'      => (string) $row['id'],
                    'page_name'    => (string) ($row['name'] ?? 'Facebook Page'),
                    'page_picture' => (string) ($row['picture']['data']['url'] ?? ''),
                    'access_token' => (string) $row['access_token'],
                    'ig_user_id'   => $ig ? (string) ($ig['id'] ?? '') : null,
                    'ig_username'  => $ig ? (string) ($ig['username'] ?? '') : null,
                    'ig_picture'   => $ig ? (string) ($ig['profile_picture_url'] ?? '') : null,
                ];
            }

            $nextUrl = !empty($res['data']['paging']['next']) ? (string) $res['data']['paging']['next'] : null;
        } while ($nextUrl !== null && $pageGuard < 20);

        return ['ok' => true, 'pages' => $pages];
    }

    /**
     * Test a stored Page token (and linked IG profile if present).
     */
    public function testPageConnection(string $pageId, string $pageAccessToken, ?string $igUserId = null, ?int $accountId = null): array
    {
        $fbRes = $this->request('GET', '/' . $pageId, [
            'fields'       => 'id,name,picture.type(large){url},instagram_business_account{id,username,profile_picture_url}',
            'access_token' => $pageAccessToken,
        ], ['account_id' => $accountId, 'platform' => 'facebook', 'action' => 'test_page_connection']);

        if (!$fbRes['ok']) {
            return [
                'ok'           => false,
                'token_status' => ($fbRes['error_code'] === 190) ? 'expired' : 'error',
                'error'        => $fbRes['friendly_error'] ?: $fbRes['error_message'],
            ];
        }

        $igOk = true;
        $igError = null;
        $igData = $fbRes['data']['instagram_business_account'] ?? null;
        $checkIgId = !empty($igData['id']) ? (string) $igData['id'] : ($igUserId ?: '');
        if ($checkIgId !== '') {
            $igRes = $this->request('GET', '/' . $checkIgId, [
                'fields'       => 'id,username,profile_picture_url',
                'access_token' => $pageAccessToken,
            ], ['account_id' => $accountId, 'platform' => 'instagram', 'action' => 'test_ig_connection']);
            if (!$igRes['ok']) {
                $igOk = false;
                $igError = $igRes['friendly_error'] ?: $igRes['error_message'];
            } else {
                $igData = $igRes['data'];
            }
        }

        return [
            'ok'           => $igOk,
            'token_status' => $igOk ? 'valid' : 'error',
            'page_name'    => (string) ($fbRes['data']['name'] ?? ''),
            'page_picture' => (string) ($fbRes['data']['picture']['data']['url'] ?? ''),
            'ig_user_id'   => !empty($igData['id']) ? (string) $igData['id'] : null,
            'ig_username'  => !empty($igData['username']) ? (string) $igData['username'] : null,
            'ig_picture'   => !empty($igData['profile_picture_url']) ? (string) $igData['profile_picture_url'] : null,
            'error'        => $igError,
        ];
    }

    /**
     * Fetch lifetime views count for a published Facebook Page post or video.
     * Uses Meta's unified `post_media_view` metric (with fallback to `total_video_views` for video nodes).
     */
    public function getFacebookPostViews(
        string $remotePostId,
        string $pageAccessToken,
        ?string $pageId = null,
        array $logCtx = []
    ): array {
        $remotePostId = trim($remotePostId);
        if ($remotePostId === '' || $pageAccessToken === '') {
            return ['ok' => false, 'views' => null, 'permission_missing' => false, 'error' => 'معرف المنشور أو التوكن مفقود.'];
        }

        $baseCtx = $logCtx + ['platform' => 'facebook'];
        $extractVal = static function (array $data): ?int {
            $rows = $data['data'] ?? [];
            if (!is_array($rows) || empty($rows[0])) {
                return null;
            }
            $row = $rows[0];
            if (isset($row['values'][0]['value']) && is_numeric($row['values'][0]['value'])) {
                return (int) $row['values'][0]['value'];
            }
            if (isset($row['total_value']['value']) && is_numeric($row['total_value']['value'])) {
                return (int) $row['total_value']['value'];
            }
            return null;
        };

        $isPermErr = static function (array $res): bool {
            $code = (int) ($res['error_code'] ?? 0);
            $msg = strtolower((string) ($res['error_message'] ?? ''));
            if (in_array($code, [10, 200, 294], true)) {
                return true;
            }
            return str_contains($msg, 'read_insights') || str_contains($msg, 'permission');
        };

        // 1. Primary: GET /{remote_post_id}/insights?metric=post_media_view
        $res = $this->request('GET', '/' . $remotePostId . '/insights', [
            'metric'       => 'post_media_view',
            'access_token' => $pageAccessToken,
        ], $baseCtx + ['action' => 'fb_get_post_views']);

        if ($res['ok']) {
            $val = $extractVal($res['data']);
            if ($val !== null) {
                return ['ok' => true, 'views' => $val, 'permission_missing' => false, 'error' => null];
            }
        } elseif ($isPermErr($res)) {
            return [
                'ok'                 => false,
                'views'              => null,
                'permission_missing' => true,
                'error'              => $res['friendly_error'] ?: $res['error_message'],
            ];
        }

        // 2. Fallback for video posts where remote_post_id is a raw video ID (no underscore)
        if (!str_contains($remotePostId, '_')) {
            if ($pageId !== null && $pageId !== '') {
                $compoundRes = $this->request('GET', '/' . $pageId . '_' . $remotePostId . '/insights', [
                    'metric'       => 'post_media_view',
                    'access_token' => $pageAccessToken,
                ], $baseCtx + ['action' => 'fb_get_post_views_compound']);
                if ($compoundRes['ok']) {
                    $val = $extractVal($compoundRes['data']);
                    if ($val !== null) {
                        return ['ok' => true, 'views' => $val, 'permission_missing' => false, 'error' => null];
                    }
                } elseif ($isPermErr($compoundRes)) {
                    return [
                        'ok'                 => false,
                        'views'              => null,
                        'permission_missing' => true,
                        'error'              => $compoundRes['friendly_error'] ?: $compoundRes['error_message'],
                    ];
                }
            }

            $vidRes = $this->request('GET', '/' . $remotePostId . '/video_insights', [
                'metric'       => 'total_video_views',
                'access_token' => $pageAccessToken,
            ], $baseCtx + ['action' => 'fb_get_video_views']);
            if ($vidRes['ok']) {
                $val = $extractVal($vidRes['data']);
                if ($val !== null) {
                    return ['ok' => true, 'views' => $val, 'permission_missing' => false, 'error' => null];
                }
            } elseif ($isPermErr($vidRes)) {
                return [
                    'ok'                 => false,
                    'views'              => null,
                    'permission_missing' => true,
                    'error'              => $vidRes['friendly_error'] ?: $vidRes['error_message'],
                ];
            }
        }

        return [
            'ok'                 => false,
            'views'              => null,
            'permission_missing' => false,
            'error'              => $res['friendly_error'] ?: ($res['error_message'] ?: 'لا تتوفر بيانات مشاهدات لهذا المنشور بعد.'),
        ];
    }

    private function writeLog(
        ?int $postId,
        ?int $targetId,
        ?int $accountId,
        ?string $platform,
        string $action,
        int $httpStatus,
        $requestSummary,
        $responseBody
    ): void {
        try {
            $reqJson = is_string($requestSummary)
                ? $requestSummary
                : (json_encode($requestSummary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
            $resJson = is_string($responseBody)
                ? $responseBody
                : (json_encode($responseBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
            if (strlen($reqJson) > 4000) {
                $reqJson = substr($reqJson, 0, 3997) . '...';
            }
            if (strlen($resJson) > 4000) {
                $resJson = substr($resJson, 0, 3997) . '...';
            }
            $stmt = $this->pdo->prepare("
                INSERT INTO social_logs (post_id, target_id, account_id, platform, action, http_status, request_summary, response_body)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$postId, $targetId, $accountId, $platform, substr($action, 0, 80), $httpStatus, $reqJson, $resJson]);
        } catch (Throwable $e) {
            error_log('[social_logs] ' . $e->getMessage());
        }
    }
}
