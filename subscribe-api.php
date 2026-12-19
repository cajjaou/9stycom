<?php
// subscribe-api.php - AJAX endpoint for email newsletter subscriptions
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/bot-guard.php';
require_once __DIR__ . '/email-helper.php';

$pdo = get_db();
bot_guard_enforce($pdo, ['json' => true]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'طريقة الطلب غير صالحة.']);
    exit;
}

$raw = file_get_contents('php://input');
$json = json_decode((string)$raw, true);

$email = trim((string)($json['email'] ?? $_POST['email'] ?? ''));
$name = trim((string)($json['name'] ?? $_POST['name'] ?? ''));
$postId = (int)($json['post_id'] ?? $_POST['post_id'] ?? 0);
$postId = $postId > 0 ? $postId : null;

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'يرجى إدخال بريد إلكتروني صحيح.']);
    exit;
}

if (mb_strlen($name) > 120) {
    $name = mb_substr($name, 0, 120);
}

$ip = bot_guard_client_ip();
$ipHash = $ip !== '' ? hash('sha256', $ip . '|9sty_email_sub') : null;

$res = email_collect_subscriber($pdo, $email, $name, 'subscribe', $postId, $ipHash);

if (!$res['success']) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $res['message']]);
    exit;
}

// Send thank-you email to subscriber (non-blocking if Resend is not configured)
try {
    resend_send_subscribe_thankyou($pdo, [
        'email' => $email,
        'name' => $name,
    ]);
} catch (Throwable $e) {
    error_log('[subscribe-email-hook] ' . $e->getMessage());
}

echo json_encode([
    'success' => true,
    'status' => $res['status'],
    'message' => $res['message'],
]);
