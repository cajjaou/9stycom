<?php
/**
 * cron/social-publish.php — Every-minute scheduler for Meta (Facebook & Instagram) posts.
 *
 * Responsibilities:
 *  1. Publish due `scheduled` posts (`scheduled_at <= UTC_TIMESTAMP()`).
 *     NOTE: `draft` and `pending` posts are NEVER picked up or published by cron.
 *  2. Resume long Instagram video/carousel container processing (`status = 'processing'`).
 *  3. Retry transient failures with backoff (`status = 'failed' AND attempts < 3 AND next_retry_at <= NOW()`).
 *  4. Prevent duplicate publishing via process file lock (flock) + DB row lock (`social_posts.locked_at`).
 *
 * Usage (CLI — recommended, every minute):
 *   * * * * * php /var/www/html/cron/social-publish.php >> /var/www/html/cache/social-cron.log 2>&1
 *
 * Optional HTTP trigger (for container platforms without system cron):
 *   Set env var `SOCIAL_CRON_SECRET` (or `site_settings.setting_key = 'social_cron_secret'`)
 *   and call: GET/POST /cron/social-publish.php with header `X-Cron-Secret: <secret>`
 *   or `Authorization: Bearer <secret>` or `?token=<secret>`.
 */

declare(strict_types=1);

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../migrations/migrate.php';
require_once __DIR__ . '/../meta-social/MetaPublisherService.php';

$pdo = get_db();

// Security gate for non-CLI (HTTP) invocations
if (!$isCli) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $configuredSecret = trim((string) (getenv('SOCIAL_CRON_SECRET') ?: ''));
    if ($configuredSecret === '') {
        try {
            $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'social_cron_secret' LIMIT 1");
            $st->execute();
            $configuredSecret = trim((string) ($st->fetchColumn() ?: ''));
        } catch (Throwable $e) {
            $configuredSecret = '';
        }
    }

    $provided = '';
    if (!empty($_SERVER['HTTP_X_CRON_SECRET'])) {
        $provided = trim((string) $_SERVER['HTTP_X_CRON_SECRET']);
    } elseif (!empty($_SERVER['HTTP_AUTHORIZATION']) && preg_match('/^Bearer\s+(.+)$/i', (string) $_SERVER['HTTP_AUTHORIZATION'], $m)) {
        $provided = trim($m[1]);
    } elseif (isset($_GET['token'])) {
        $provided = trim((string) $_GET['token']);
    }

    if ($configuredSecret === '' || $provided === '' || !hash_equals($configuredSecret, $provided)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Forbidden']);
        exit;
    }
}

@set_time_limit($isCli ? 120 : 55);

// Process-level non-blocking lock to prevent overlapping cron runs on the same host
$lockFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . '9sty_social_publish.lock';
$lockFp = @fopen($lockFile, 'c+');
if ($lockFp !== false && !@flock($lockFp, LOCK_EX | LOCK_NB)) {
    $skipPayload = [
        'ok'      => true,
        'skipped' => true,
        'reason'  => 'another_worker_running',
        'utc'     => gmdate('Y-m-d\TH:i:s\Z'),
    ];
    echo json_encode($skipPayload, JSON_UNESCAPED_UNICODE) . ($isCli ? PHP_EOL : '');
    fclose($lockFp);
    exit;
}

$startedAt = microtime(true);
$timeBudgetSec = $isCli ? 95.0 : 45.0;

try {
    meta_social_ensure_tables($pdo);
    $service = new MetaPublisherService($pdo);

    // 1) Due scheduled posts (STRICTLY status = 'scheduled' only — never draft or pending)
    $dueStmt = $pdo->query("
        SELECT id
        FROM social_posts
        WHERE deleted_at IS NULL
          AND status = 'scheduled'
          AND scheduled_at IS NOT NULL
          AND scheduled_at <= UTC_TIMESTAMP()
          AND (locked_at IS NULL OR locked_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE))
        ORDER BY scheduled_at ASC, id ASC
        LIMIT 15
    ");
    $dueIds = array_map('intval', $dueStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);

    // 2) Resumable Instagram processing containers & retryable transient failures
    $resumeStmt = $pdo->query("
        SELECT DISTINCT p.id
        FROM social_posts p
        JOIN social_post_targets t ON t.post_id = p.id
        WHERE p.deleted_at IS NULL
          AND p.status IN ('publishing', 'partial', 'failed')
          AND (p.locked_at IS NULL OR p.locked_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE))
          AND (
              (t.status = 'processing' AND (t.next_retry_at IS NULL OR t.next_retry_at <= NOW()))
              OR (t.status = 'failed' AND t.attempts < 3 AND t.next_retry_at IS NOT NULL AND t.next_retry_at <= NOW())
          )
        ORDER BY p.id ASC
        LIMIT 15
    ");
    $resumeIds = array_map('intval', $resumeStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $resumeIds = array_values(array_diff($resumeIds, $dueIds));

    $processed = [];

    foreach ($dueIds as $postId) {
        if ((microtime(true) - $startedAt) >= $timeBudgetSec) {
            break;
        }
        $res = $service->publishPost($postId, false, true);
        $processed[] = [
            'post_id' => $postId,
            'mode'    => 'scheduled',
            'ok'      => !empty($res['ok']),
            'status'  => $res['status'] ?? null,
        ];
    }

    foreach ($resumeIds as $postId) {
        if ((microtime(true) - $startedAt) >= $timeBudgetSec) {
            break;
        }
        $res = $service->publishPost($postId, true, true);
        $processed[] = [
            'post_id' => $postId,
            'mode'    => 'resume_or_retry',
            'ok'      => !empty($res['ok']),
            'status'  => $res['status'] ?? null,
        ];
    }

    $casaTz = new DateTimeZone('Africa/Casablanca');
    $nowCasa = (new DateTimeImmutable('now', $casaTz))->format('Y-m-d H:i:s');

    $summary = [
        'ok'             => true,
        'utc'            => gmdate('Y-m-d\TH:i:s\Z'),
        'casablanca'     => $nowCasa,
        'due_found'      => count($dueIds),
        'resume_found'   => count($resumeIds),
        'processed'      => $processed,
        'elapsed_ms'     => (int) round((microtime(true) - $startedAt) * 1000),
    ];

    echo json_encode($summary, JSON_UNESCAPED_UNICODE) . ($isCli ? PHP_EOL : '');
} catch (Throwable $e) {
    if (!$isCli) {
        http_response_code(500);
    }
    echo json_encode([
        'ok'    => false,
        'utc'   => gmdate('Y-m-d\TH:i:s\Z'),
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE) . ($isCli ? PHP_EOL : '');
} finally {
    if ($lockFp !== false) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }
}
