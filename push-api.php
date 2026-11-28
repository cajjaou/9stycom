<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/push-helper.php';

header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

try {
    $pdo = get_db();

    if ($action === 'vapid_public_key') {
        $keys = push_get_vapid_keys($pdo);
        if (!$keys) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'VAPID keys unavailable']);
            exit;
        }
        echo json_encode(['success' => true, 'publicKey' => $keys['public']]);
        exit;
    }

    if ($action === 'latest') {
        $row = $pdo->query("
            SELECT id, title, slug, image, created_at
            FROM news_posts
            WHERE status = 'published' AND deleted_at IS NULL
            ORDER BY id DESC
            LIMIT 1
        ")->fetch();
        if ($row) {
            $img = trim((string) ($row['image'] ?? ''));
            $icon = $img !== '' ? (str_starts_with($img, 'http') ? $img : (IMAGE_BASE_URL . ltrim($img, '/'))) : FALLBACK_IMAGE;
            echo json_encode([
                'success' => true,
                'post' => [
                    'id' => (int) $row['id'],
                    'title' => (string) $row['title'],
                    'url' => '/' . ltrim((string) $row['slug'], '/'),
                    'icon' => $icon,
                    'created_at' => $row['created_at'],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            echo json_encode(['success' => true, 'post' => null]);
        }
        exit;
    }

    if ($action === 'subscribe' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($data)) {
            $data = $_POST;
        }
        $endpoint = trim((string) ($data['endpoint'] ?? ''));
        $p256dh = trim((string) ($data['keys']['p256dh'] ?? $data['p256dh'] ?? ''));
        $auth = trim((string) ($data['keys']['auth'] ?? $data['auth'] ?? ''));

        if ($endpoint === '' || !filter_var($endpoint, FILTER_VALIDATE_URL)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid endpoint']);
            exit;
        }

        $endpointHash = hash('sha256', $endpoint);
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        $ip = trim(explode(',', $ip)[0]);
        $ipHash = $ip !== '' ? hash('sha256', $ip . '9sty_push_salt') : null;
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);

        $stmt = $pdo->prepare("
            INSERT INTO push_subscriptions (endpoint, endpoint_hash, p256dh, auth, ip_hash, user_agent, is_active)
            VALUES (?, ?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                p256dh = VALUES(p256dh),
                auth = VALUES(auth),
                user_agent = VALUES(user_agent),
                is_active = 1
        ");
        $stmt->execute([substr($endpoint, 0, 512), $endpointHash, $p256dh ?: null, $auth ?: null, $ipHash, $ua]);
        echo json_encode(['success' => true]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
} catch (Throwable $e) {
    error_log('[push-api] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
