<?php
/**
 * meta-social/MetaPublisherService.php — Single unified publishing engine for
 * Facebook Pages & Instagram Professional accounts (used by Dashboard, Cron, and MCP).
 *
 * Implements:
 *  - Row locking to prevent duplicate publishing
 *  - Facebook single photo, carousel (unpublished photos + attached_media), video, text-only
 *  - Instagram content_publishing_limit check, JPEG/aspect-ratio validation, containers,
 *    status_code polling (resumable for long videos), Reels for video, media_publish
 *  - Independent per-platform success/failure (published / partial / failed / publishing)
 *  - Separate First Comment step AFTER publish with independent retry (never reposts)
 *  - Safe retry with backoff (max 3) & container verification before retrying unknown publish results
 */

declare(strict_types=1);

require_once __DIR__ . '/Crypto.php';
require_once __DIR__ . '/MetaGraphClient.php';

class MetaPublisherService
{
    private const MAX_ATTEMPTS = 3;

    private PDO $pdo;
    private MetaGraphClient $client;

    public function __construct(PDO $pdo, ?MetaGraphClient $client = null)
    {
        $this->pdo = $pdo;
        $this->client = $client ?: new MetaGraphClient($pdo);
    }

    /**
     * Publish all eligible targets of a social_post (or only failed/processing targets).
     */
    public function publishPost(int $postId, bool $retryFailedOnly = false, bool $isCron = false): array
    {
        // Acquire non-blocking row lock (10-minute stale lock recovery)
        $lockStmt = $this->pdo->prepare("
            UPDATE social_posts
            SET locked_at = NOW(), status = 'publishing'
            WHERE id = ?
              AND deleted_at IS NULL
              AND (locked_at IS NULL OR locked_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE))
        ");
        $lockStmt->execute([$postId]);
        if ($lockStmt->rowCount() === 0) {
            return ['ok' => false, 'message' => 'المنشور قيد النشر حالياً أو غير موجود.'];
        }

        try {
            $postStmt = $this->pdo->prepare("SELECT * FROM social_posts WHERE id = ? AND deleted_at IS NULL LIMIT 1");
            $postStmt->execute([$postId]);
            $post = $postStmt->fetch();
            if (!$post) {
                return ['ok' => false, 'message' => 'المنشور غير موجود.'];
            }

            $mStmt = $this->pdo->prepare("
                SELECT * FROM social_post_media
                WHERE post_id = ?
                ORDER BY sort_order ASC, id ASC
            ");
            $mStmt->execute([$postId]);
            $media = $mStmt->fetchAll();

            $targetSql = "
                SELECT t.*, a.page_id, a.page_name, a.ig_user_id, a.ig_username,
                       a.access_token_enc, a.is_enabled, a.disconnected_at
                FROM social_post_targets t
                JOIN social_accounts a ON a.id = t.account_id
                WHERE t.post_id = ?
            ";
            if ($isCron && $retryFailedOnly) {
                $targetSql .= " AND (
                    t.status = 'pending'
                    OR (t.status = 'processing' AND (t.next_retry_at IS NULL OR t.next_retry_at <= NOW()))
                    OR (t.status = 'failed' AND t.attempts < " . self::MAX_ATTEMPTS . " AND t.next_retry_at IS NOT NULL AND t.next_retry_at <= NOW())
                )";
            } elseif ($retryFailedOnly) {
                $targetSql .= " AND t.status IN ('failed', 'processing', 'pending')";
            } else {
                $targetSql .= " AND t.status != 'published'";
            }
            $targetSql .= " ORDER BY t.id ASC";
            $tStmt = $this->pdo->prepare($targetSql);
            $tStmt->execute([$postId]);
            $targets = $tStmt->fetchAll();

            $results = [];
            foreach ($targets as $target) {
                if ((int) $target['is_enabled'] !== 1 || $target['disconnected_at'] !== null) {
                    $this->markTargetFailed((int) $target['id'], 'الحساب معطّل أو مفصول.', false, (int) $target['attempts']);
                    $results[] = ['target_id' => (int) $target['id'], 'platform' => $target['platform'], 'ok' => false, 'error' => 'الحساب معطّل أو مفصول.'];
                    continue;
                }

                $token = MetaSocialCrypto::decrypt((string) $target['access_token_enc']);
                if ($token === '') {
                    $this->markTargetFailed((int) $target['id'], 'توكن الصفحة مفقود أو تالف.', false, (int) $target['attempts']);
                    $results[] = ['target_id' => (int) $target['id'], 'platform' => $target['platform'], 'ok' => false, 'error' => 'توكن الصفحة مفقود.'];
                    continue;
                }

                if ($target['platform'] === 'facebook') {
                    $res = $this->publishFacebookTarget($post, $media, $target, $token);
                } else {
                    $res = $this->publishInstagramTarget($post, $media, $target, $token, $isCron);
                }
                $results[] = $res;

                // Separate First Comment step ONLY AFTER target publish succeeded & comment is non-empty
                $firstComment = trim((string) ($post['first_comment'] ?? ''));
                if (!empty($res['ok']) && !empty($res['remote_post_id']) && $firstComment !== '') {
                    $this->postFirstComment(
                        (int) $target['id'],
                        (int) $post['id'],
                        (int) $target['account_id'],
                        (string) $target['platform'],
                        (string) $res['remote_post_id'],
                        $firstComment,
                        $token
                    );
                }
            }

            $overallStatus = $this->recomputePostStatus($postId);

            $okCount = count(array_filter($results, static fn($r) => !empty($r['ok'])));
            $procCount = count(array_filter($results, static fn($r) => !empty($r['processing'])));
            $msg = match ($overallStatus) {
                'published'  => 'تم نشر المنشور بنجاح على جميع المنصات المختارة.',
                'publishing' => 'الفيديو قيد المعالجة على خوادم Meta وسيُستكمل النشر تلقائياً.',
                'partial'    => 'تم النشر بنجاح على بعض المنصات وفشل على أخرى (يمكنك إعادة المحاولة للهدف الفاشل فقط).',
                default      => 'فشل نشر المنشور. راجع تفاصيل الخطأ بجانب كل منصة.',
            };

            return [
                'ok' => in_array($overallStatus, ['published', 'partial', 'publishing'], true),
                'status' => $overallStatus,
                'published_count' => $okCount,
                'processing_count' => $procCount,
                'results' => $results,
                'message' => $msg,
            ];
        } finally {
            $this->pdo->prepare("UPDATE social_posts SET locked_at = NULL WHERE id = ?")->execute([$postId]);
        }
    }

    /**
     * Retry ONLY the failed First Comment on an already-published target (never reposts!).
     */
    public function retryTargetComment(int $targetId): array
    {
        $st = $this->pdo->prepare("
            SELECT t.*, p.first_comment, a.access_token_enc, a.is_enabled, a.disconnected_at
            FROM social_post_targets t
            JOIN social_posts p ON p.id = t.post_id
            JOIN social_accounts a ON a.id = t.account_id
            WHERE t.id = ? AND p.deleted_at IS NULL
            LIMIT 1
        ");
        $st->execute([$targetId]);
        $row = $st->fetch();
        if (!$row) {
            return ['ok' => false, 'message' => 'الهدف غير موجود.'];
        }
        if ($row['status'] !== 'published' || empty($row['remote_post_id'])) {
            return ['ok' => false, 'message' => 'لا يمكن إرسال التعليق قبل نجاح نشر المنشور.'];
        }
        $commentText = trim((string) ($row['first_comment'] ?? ''));
        if ($commentText === '') {
            return ['ok' => false, 'message' => 'لا يوجد نص للتعليق الأول.'];
        }
        if ((int) $row['is_enabled'] !== 1 || $row['disconnected_at'] !== null) {
            return ['ok' => false, 'message' => 'الحساب معطّل أو مفصول.'];
        }
        $token = MetaSocialCrypto::decrypt((string) $row['access_token_enc']);
        if ($token === '') {
            return ['ok' => false, 'message' => 'توكن الصفحة غير متاح.'];
        }

        return $this->postFirstComment(
            (int) $row['id'],
            (int) $row['post_id'],
            (int) $row['account_id'],
            (string) $row['platform'],
            (string) $row['remote_post_id'],
            $commentText,
            $token
        );
    }

    /**
     * Publish to a Facebook Page:
     *  - Text only: POST /{page-id}/feed
     *  - 1 image: POST /{page-id}/photos
     *  - 2..10 images: upload unpublished photos -> POST /{page-id}/feed with attached_media
     *  - 1 video: POST /{page-id}/videos
     */
    private function publishFacebookTarget(array $post, array $media, array $target, string $token): array
    {
        $targetId = (int) $target['id'];
        $postId = (int) $post['id'];
        $accountId = (int) $target['account_id'];
        $pageId = (string) $target['page_id'];
        $caption = (string) ($post['caption'] ?? '');
        $attempts = (int) $target['attempts'] + 1;
        $logCtx = ['post_id' => $postId, 'target_id' => $targetId, 'account_id' => $accountId, 'platform' => 'facebook'];

        $this->pdo->prepare("UPDATE social_post_targets SET attempts = ? WHERE id = ?")->execute([$attempts, $targetId]);

        $count = count($media);
        $remoteId = null;

        if ($count === 0) {
            $res = $this->client->request('POST', '/' . $pageId . '/feed', [
                'message'      => $caption,
                'access_token' => $token,
            ], $logCtx + ['action' => 'fb_publish_text']);
            if (!$res['ok']) {
                return $this->handleTargetError($targetId, 'facebook', $res, $attempts);
            }
            $remoteId = (string) ($res['data']['id'] ?? '');
        } elseif ($count === 1 && $media[0]['media_type'] === 'video') {
            $res = $this->client->request('POST', '/' . $pageId . '/videos', [
                'file_url'     => (string) $media[0]['public_url'],
                'description'  => $caption,
                'access_token' => $token,
            ], $logCtx + ['action' => 'fb_publish_video']);
            if (!$res['ok']) {
                return $this->handleTargetError($targetId, 'facebook', $res, $attempts);
            }
            $remoteId = (string) ($res['data']['id'] ?? '');
        } elseif ($count === 1) {
            $res = $this->client->request('POST', '/' . $pageId . '/photos', [
                'url'          => (string) $media[0]['public_url'],
                'caption'      => $caption,
                'published'    => 'true',
                'access_token' => $token,
            ], $logCtx + ['action' => 'fb_publish_photo']);
            if (!$res['ok']) {
                return $this->handleTargetError($targetId, 'facebook', $res, $attempts);
            }
            $remoteId = (string) ($res['data']['post_id'] ?? $res['data']['id'] ?? '');
        } else {
            // Carousel / Multi-photo: upload each unpublished, then publish feed with attached_media
            $attached = [];
            foreach ($media as $idx => $m) {
                $up = $this->client->request('POST', '/' . $pageId . '/photos', [
                    'url'          => (string) $m['public_url'],
                    'published'    => 'false',
                    'access_token' => $token,
                ], $logCtx + ['action' => 'fb_upload_unpublished_' . $idx]);
                if (!$up['ok'] || empty($up['data']['id'])) {
                    return $this->handleTargetError($targetId, 'facebook', $up, $attempts);
                }
                $attached['attached_media[' . $idx . ']'] = json_encode(['media_fbid' => (string) $up['data']['id']]);
            }

            $feedParams = array_merge([
                'message'      => $caption,
                'access_token' => $token,
            ], $attached);
            $res = $this->client->request('POST', '/' . $pageId . '/feed', $feedParams, $logCtx + ['action' => 'fb_publish_carousel']);
            if (!$res['ok']) {
                return $this->handleTargetError($targetId, 'facebook', $res, $attempts);
            }
            $remoteId = (string) ($res['data']['id'] ?? '');
        }

        if ($remoteId === '') {
            $this->markTargetFailed($targetId, 'لم يُرجع فيسبوك معرف المنشور بعد النشر.', false, $attempts);
            return ['target_id' => $targetId, 'platform' => 'facebook', 'ok' => false, 'error' => 'لم يُرجع فيسبوك معرف المنشور.'];
        }

        // Fetch permalink
        $permalink = 'https://www.facebook.com/' . $remoteId;
        $pRes = $this->client->request('GET', '/' . $remoteId, [
            'fields'       => 'permalink_url',
            'access_token' => $token,
        ], $logCtx + ['action' => 'fb_get_permalink']);
        if ($pRes['ok'] && !empty($pRes['data']['permalink_url'])) {
            $permalink = (string) $pRes['data']['permalink_url'];
        }

        $this->markTargetPublished($targetId, $remoteId, $permalink);
        return ['target_id' => $targetId, 'platform' => 'facebook', 'ok' => true, 'remote_post_id' => $remoteId, 'permalink' => $permalink];
    }

    /**
     * Publish to an Instagram Professional account:
     *  - Check content_publishing_limit
     *  - Validate JPEG URL & aspect ratio
     *  - Create container(s) (Reels for video, Carousel for 2..10 images)
     *  - Poll status_code until FINISHED (resumable across cron ticks for long videos)
     *  - Verify container status before retrying an unknown media_publish
     *  - Call media_publish
     */
    private function publishInstagramTarget(array $post, array $media, array $target, string $token, bool $isCron): array
    {
        $targetId = (int) $target['id'];
        $postId = (int) $post['id'];
        $accountId = (int) $target['account_id'];
        $igUserId = trim((string) ($target['ig_user_id'] ?? ''));
        $caption = (string) ($post['caption'] ?? '');
        $attempts = (int) $target['attempts'] + 1;
        $logCtx = ['post_id' => $postId, 'target_id' => $targetId, 'account_id' => $accountId, 'platform' => 'instagram'];

        if ($igUserId === '') {
            $this->markTargetFailed($targetId, 'لا يوجد حساب إنستغرام احترافي مرتبط بهذه الصفحة.', false, $attempts);
            return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => false, 'error' => 'لا يوجد حساب إنستغرام مرتبط.'];
        }
        if (empty($media)) {
            $this->markTargetFailed($targetId, 'النشر على إنستغرام يتطلب صورة أو فيديو واحد على الأقل.', false, $attempts);
            return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => false, 'error' => 'الوسائط مطلوبة لإنستغرام.'];
        }

        // Validate image JPEG availability & aspect ratio (Instagram feed accepts ~0.8 to 1.91)
        foreach ($media as $m) {
            if ($m['media_type'] === 'image') {
                $urlToUse = (string) ($m['jpeg_public_url'] ?: $m['public_url']);
                if (!str_starts_with($urlToUse, 'https://')) {
                    $this->markTargetFailed($targetId, 'يجب أن تكون صورة إنستغرام على رابط HTTPS عام.', false, $attempts);
                    return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => false, 'error' => 'رابط HTTPS مطلوب.'];
                }
                $w = (int) ($m['width'] ?? 0);
                $h = (int) ($m['height'] ?? 0);
                if ($w > 0 && $h > 0) {
                    $ratio = $w / $h;
                    if ($ratio < 0.75 || $ratio > 1.95) {
                        $this->markTargetFailed($targetId, sprintf('نسبة أبعاد الصورة (%.2f) خارج نطاق إنستغرام المسموح (4:5 إلى 1.91:1).', $ratio), false, $attempts);
                        return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => false, 'error' => 'نسبة أبعاد الصورة غير مدعومة في إنستغرام.'];
                    }
                }
            }
        }

        $this->pdo->prepare("UPDATE social_post_targets SET attempts = ? WHERE id = ?")->execute([$attempts, $targetId]);

        $containerId = trim((string) ($target['ig_container_id'] ?? ''));

        // If we already created a container previously, check its status FIRST (never blindly re-publish!)
        if ($containerId === '') {
            // Check content_publishing_limit before creating a new container
            $lim = $this->client->request('GET', '/' . $igUserId . '/content_publishing_limit', [
                'fields'       => 'quota_usage,config',
                'access_token' => $token,
            ], $logCtx + ['action' => 'ig_check_limit']);
            if ($lim['ok'] && !empty($lim['data']['data'][0])) {
                $qRow = $lim['data']['data'][0];
                $usage = (int) ($qRow['quota_usage'] ?? 0);
                $total = (int) ($qRow['config']['quota_total'] ?? 50);
                if ($total > 0 && $usage >= $total) {
                    $this->markTargetFailed($targetId, "تم بلوغ الحد اليومي للنشر على إنستغرام ($usage/$total).", true, $attempts);
                    return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => false, 'error' => 'تم بلوغ الحد اليومي لإنستغرام.'];
                }
            }

            // Create media container(s)
            $count = count($media);
            if ($count === 1 && $media[0]['media_type'] === 'video') {
                // Feed videos publish as Reels on Instagram Graph API
                $cRes = $this->client->request('POST', '/' . $igUserId . '/media', [
                    'media_type'    => 'REELS',
                    'video_url'     => (string) $media[0]['public_url'],
                    'caption'       => $caption,
                    'share_to_feed' => 'true',
                    'access_token'  => $token,
                ], $logCtx + ['action' => 'ig_create_reel_container']);
                if (!$cRes['ok'] || empty($cRes['data']['id'])) {
                    return $this->handleTargetError($targetId, 'instagram', $cRes, $attempts);
                }
                $containerId = (string) $cRes['data']['id'];
            } elseif ($count === 1) {
                $imgUrl = (string) ($media[0]['jpeg_public_url'] ?: $media[0]['public_url']);
                $cRes = $this->client->request('POST', '/' . $igUserId . '/media', [
                    'image_url'    => $imgUrl,
                    'caption'      => $caption,
                    'access_token' => $token,
                ], $logCtx + ['action' => 'ig_create_image_container']);
                if (!$cRes['ok'] || empty($cRes['data']['id'])) {
                    return $this->handleTargetError($targetId, 'instagram', $cRes, $attempts);
                }
                $containerId = (string) $cRes['data']['id'];
            } else {
                // Carousel (2..10 images)
                $childIds = [];
                foreach ($media as $idx => $m) {
                    $imgUrl = (string) ($m['jpeg_public_url'] ?: $m['public_url']);
                    $chRes = $this->client->request('POST', '/' . $igUserId . '/media', [
                        'image_url'        => $imgUrl,
                        'is_carousel_item' => 'true',
                        'access_token'     => $token,
                    ], $logCtx + ['action' => 'ig_create_carousel_child_' . $idx]);
                    if (!$chRes['ok'] || empty($chRes['data']['id'])) {
                        return $this->handleTargetError($targetId, 'instagram', $chRes, $attempts);
                    }
                    $childIds[] = (string) $chRes['data']['id'];
                }
                $this->pdo->prepare("UPDATE social_post_targets SET ig_child_containers = ? WHERE id = ?")
                    ->execute([json_encode($childIds), $targetId]);

                $parentRes = $this->client->request('POST', '/' . $igUserId . '/media', [
                    'media_type'   => 'CAROUSEL',
                    'children'     => implode(',', $childIds),
                    'caption'      => $caption,
                    'access_token' => $token,
                ], $logCtx + ['action' => 'ig_create_carousel_parent']);
                if (!$parentRes['ok'] || empty($parentRes['data']['id'])) {
                    return $this->handleTargetError($targetId, 'instagram', $parentRes, $attempts);
                }
                $containerId = (string) $parentRes['data']['id'];
            }

            $this->pdo->prepare("UPDATE social_post_targets SET ig_container_id = ?, status = 'processing' WHERE id = ?")
                ->execute([$containerId, $targetId]);
        }

        // Poll status_code until FINISHED (quick polls in interactive mode, resumable across cron runs for long videos)
        $maxPolls = $isCron ? 3 : 6;
        $statusCode = 'IN_PROGRESS';
        for ($i = 0; $i < $maxPolls; $i++) {
            $stRes = $this->client->request('GET', '/' . $containerId, [
                'fields'       => 'status_code,status',
                'access_token' => $token,
            ], $logCtx + ['action' => 'ig_poll_container']);
            if (!$stRes['ok']) {
                return $this->handleTargetError($targetId, 'instagram', $stRes, $attempts);
            }
            $statusCode = strtoupper((string) ($stRes['data']['status_code'] ?? 'FINISHED'));
            if ($statusCode === 'FINISHED' || $statusCode === 'PUBLISHED') {
                break;
            }
            if ($statusCode === 'ERROR' || $statusCode === 'EXPIRED') {
                $errDetail = (string) ($stRes['data']['status'] ?? $statusCode);
                $this->markTargetFailed($targetId, 'فشلت معالجة الوسائط في إنستغرام: ' . $errDetail, false, $attempts);
                return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => false, 'error' => $errDetail];
            }
            if ($i < $maxPolls - 1) {
                sleep(2);
            }
        }

        if ($statusCode === 'PUBLISHED') {
            // Container was already published on a prior attempt (verified on Meta — do not duplicate!)
            $latest = $this->client->request('GET', '/' . $igUserId . '/media', [
                'fields'       => 'id,permalink',
                'limit'        => 1,
                'access_token' => $token,
            ], $logCtx + ['action' => 'ig_verify_published']);
            $remId = (string) ($latest['data']['data'][0]['id'] ?? $containerId);
            $plink = (string) ($latest['data']['data'][0]['permalink'] ?? '');
            $this->markTargetPublished($targetId, $remId, $plink);
            return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => true, 'remote_post_id' => $remId, 'permalink' => $plink];
        }

        if ($statusCode !== 'FINISHED') {
            // Still processing (e.g., long Reel video) — resume automatically on next cron run!
            $this->pdo->prepare("
                UPDATE social_post_targets
                SET status = 'processing', next_retry_at = DATE_ADD(NOW(), INTERVAL 60 SECOND), last_error = 'قيد المعالجة على خوادم إنستغرام...'
                WHERE id = ?
            ")->execute([$targetId]);
            return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => false, 'processing' => true];
        }

        // Publish container
        $pubRes = $this->client->request('POST', '/' . $igUserId . '/media_publish', [
            'creation_id'  => $containerId,
            'access_token' => $token,
        ], $logCtx + ['action' => 'ig_media_publish']);
        if (!$pubRes['ok'] || empty($pubRes['data']['id'])) {
            return $this->handleTargetError($targetId, 'instagram', $pubRes, $attempts);
        }

        $remoteId = (string) $pubRes['data']['id'];
        $permalink = '';
        $pRes = $this->client->request('GET', '/' . $remoteId, [
            'fields'       => 'permalink',
            'access_token' => $token,
        ], $logCtx + ['action' => 'ig_get_permalink']);
        if ($pRes['ok'] && !empty($pRes['data']['permalink'])) {
            $permalink = (string) $pRes['data']['permalink'];
        }

        $this->markTargetPublished($targetId, $remoteId, $permalink);
        return ['target_id' => $targetId, 'platform' => 'instagram', 'ok' => true, 'remote_post_id' => $remoteId, 'permalink' => $permalink];
    }

    /**
     * Separate First Comment call executed ONLY after post is published.
     */
    private function postFirstComment(
        int $targetId,
        int $postId,
        int $accountId,
        string $platform,
        string $remotePostId,
        string $commentText,
        string $token
    ): array {
        $commentText = trim($commentText);
        if ($commentText === '') {
            return ['ok' => true, 'skipped' => true];
        }

        $res = $this->client->request('POST', '/' . $remotePostId . '/comments', [
            'message'      => $commentText,
            'access_token' => $token,
        ], [
            'post_id'    => $postId,
            'target_id'  => $targetId,
            'account_id' => $accountId,
            'platform'   => $platform,
            'action'     => $platform . '_first_comment',
        ]);

        if ($res['ok'] && !empty($res['data']['id'])) {
            $commentId = (string) $res['data']['id'];
            $this->pdo->prepare("
                UPDATE social_post_targets
                SET comment_status = 'published', comment_id = ?, comment_error = NULL
                WHERE id = ?
            ")->execute([$commentId, $targetId]);
            return ['ok' => true, 'comment_id' => $commentId, 'message' => 'تم نشر التعليق الأول بنجاح.'];
        }

        $err = substr((string) ($res['friendly_error'] ?: $res['error_message'] ?: 'فشل نشر التعليق الأول'), 0, 480);
        $this->pdo->prepare("
            UPDATE social_post_targets
            SET comment_status = 'failed', comment_error = ?
            WHERE id = ?
        ")->execute([$err, $targetId]);
        return ['ok' => false, 'message' => 'نُشر المنشور ولكن فشل التعليق الأول: ' . $err];
    }

    private function handleTargetError(int $targetId, string $platform, array $res, int $attempts): array
    {
        $err = (string) ($res['friendly_error'] ?: $res['error_message'] ?: 'خطأ غير معروف');
        $isTemp = !empty($res['is_temporary']) && $attempts < self::MAX_ATTEMPTS;
        $this->markTargetFailed($targetId, $err, $isTemp, $attempts);
        return ['target_id' => $targetId, 'platform' => $platform, 'ok' => false, 'error' => $err];
    }

    private function markTargetPublished(int $targetId, string $remoteId, string $permalink): void
    {
        $this->pdo->prepare("
            UPDATE social_post_targets
            SET status = 'published', remote_post_id = ?, permalink = ?, last_error = NULL, next_retry_at = NULL, published_at = NOW()
            WHERE id = ?
        ")->execute([$remoteId, $permalink !== '' ? $permalink : null, $targetId]);
    }

    private function markTargetFailed(int $targetId, string $error, bool $scheduleRetry, int $attempts): void
    {
        $backoffMinutes = match ($attempts) {
            1 => 2,
            2 => 5,
            default => 15,
        };
        if ($scheduleRetry) {
            $this->pdo->prepare("
                UPDATE social_post_targets
                SET status = 'failed', last_error = ?, next_retry_at = DATE_ADD(NOW(), INTERVAL ? MINUTE)
                WHERE id = ?
            ")->execute([substr($error, 0, 480), $backoffMinutes, $targetId]);
        } else {
            $this->pdo->prepare("
                UPDATE social_post_targets
                SET status = 'failed', last_error = ?, next_retry_at = NULL
                WHERE id = ?
            ")->execute([substr($error, 0, 480), $targetId]);
        }
    }

    private function recomputePostStatus(int $postId): string
    {
        $statuses = $this->pdo->prepare("SELECT status FROM social_post_targets WHERE post_id = ?");
        $statuses->execute([$postId]);
        $list = $statuses->fetchAll(PDO::FETCH_COLUMN) ?: [];

        $pub = 0;
        $fail = 0;
        $proc = 0;
        foreach ($list as $s) {
            if ($s === 'published') $pub++;
            elseif ($s === 'failed') $fail++;
            elseif ($s === 'processing') $proc++;
        }

        if ($proc > 0) {
            $overall = 'publishing';
        } elseif ($pub > 0 && $pub === count($list)) {
            $overall = 'published';
        } elseif ($pub > 0 && $fail > 0) {
            $overall = 'partial';
        } elseif ($pub > 0) {
            $overall = 'partial';
        } else {
            $overall = 'failed';
        }

        if ($overall === 'published' || $overall === 'partial') {
            $this->pdo->prepare("UPDATE social_posts SET status = ?, published_at = COALESCE(published_at, NOW()) WHERE id = ?")
                ->execute([$overall, $postId]);
        } else {
            $this->pdo->prepare("UPDATE social_posts SET status = ? WHERE id = ?")
                ->execute([$overall, $postId]);
        }
        return $overall;
    }
}
