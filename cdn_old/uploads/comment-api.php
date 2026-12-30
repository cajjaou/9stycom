<?php
// comment-api.php - AJAX endpoint for submitting comments and replies

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'طريقة الطلب غير صالحة.']);
    exit;
}

$postId    = isset($_POST['post_id']) ? (int)$_POST['post_id'] : null;
$parentId  = isset($_POST['parent_id']) && $_POST['parent_id'] !== '' ? (int)$_POST['parent_id'] : null;
$name      = trim($_POST['name'] ?? '');
$email     = trim($_POST['email'] ?? '');
$comment   = trim($_POST['comment'] ?? '');

$spamAnswer = isset($_POST['spam_answer']) ? (int)$_POST['spam_answer'] : null;
$spamTime   = isset($_POST['spam_time']) ? (int)$_POST['spam_time'] : 0;
$spamHash   = $_POST['spam_hash'] ?? '';

// 1) General input validation
if (!$postId || empty($name) || empty($email) || empty($comment)) {
    echo json_encode(['success' => false, 'message' => 'جميع الحقول مطلوبة (الاسم، البريد الإلكتروني، التعليق).']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'message' => 'البريد الإلكتروني غير صالح.']);
    exit;
}

if (mb_strlen($name) > 100) {
    echo json_encode(['success' => false, 'message' => 'الاسم طويل جداً (الحد الأقصى 100 حرف).']);
    exit;
}

// 2) Stateless Math Challenge verification
$salt = '9sty_comment_anti_spam_2026';
if (time() - $spamTime > 3600) { // Expires f 1 hour
    echo json_encode(['success' => false, 'message' => 'انتهت صلاحية رمز التحقق من السبام. يرجى المحاولة مرة أخرى.']);
    exit;
}

$expectedHash = hash('sha256', $spamAnswer . '|' . $spamTime . '|' . $salt);
if (!hash_equals($expectedHash, $spamHash)) {
    echo json_encode(['success' => false, 'message' => 'إجابة التحقق من السبام غير صحيحة!']);
    exit;
}

$pdo = get_db();

// Verify post exists
$postCheck = $pdo->prepare("SELECT id FROM news_posts WHERE id = ? LIMIT 1");
$postCheck->execute([$postId]);
if (!$postCheck->fetch()) {
    echo json_encode(['success' => false, 'message' => 'المقال غير موجود.']);
    exit;
}

// Verify parent comment exists if parent_id is set
if ($parentId) {
    $parentCheck = $pdo->prepare("SELECT id FROM news_comments WHERE id = ? AND post_id = ? LIMIT 1");
    $parentCheck->execute([$parentId, $postId]);
    if (!$parentCheck->fetch()) {
        echo json_encode(['success' => false, 'message' => 'التعليق الذي تحاول الرد عليه غير موجود.']);
        exit;
    }
}

// 3) Insert comment
try {
    $stmt = $pdo->prepare("
        INSERT INTO news_comments (post_id, parent_id, name, email, comment)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$postId, $parentId, $name, $email, $comment]);
    $commentId = $pdo->lastInsertId();
} catch (PDOException $e) {
    error_log('Comment insert failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'حدث خطأ في قاعدة البيانات أثناء حفظ التعليق.']);
    exit;
}

// 4) Calculate nesting depth for styling
$depth = 0;
$currentParentId = $parentId;
while ($currentParentId) {
    $stmt = $pdo->prepare("SELECT parent_id FROM news_comments WHERE id = ? LIMIT 1");
    $stmt->execute([$currentParentId]);
    $row = $stmt->fetch();
    if ($row) {
        $depth++;
        $currentParentId = $row['parent_id'];
    } else {
        break;
    }
}
$padding = min($depth * 40, 120);

// 5) Render newly created comment HTML
ob_start();
?>
<div class="comment" id="comment-<?= $commentId ?>" style="margin-right: <?= $padding ?>px; display: none;">
    <div class="avatar"><?= htmlspecialchars(mb_substr($name, 0, 1)) ?></div>
    <div class="comment-body">
        <div class="comment-head">
            <b><?= htmlspecialchars($name) ?></b>
            <span>الآن</span>
            <?php if ($depth > 0): ?>
                <span class="reply-to-badge">رد</span>
            <?php endif; ?>
        </div>
        <p><?= htmlspecialchars($comment) ?></p>
        <div class="comment-actions">
            <button type="button" class="btn-reply" data-comment-id="<?= $commentId ?>" data-comment-author="<?= htmlspecialchars($name) ?>">رد</button>
        </div>
    </div>
</div>
<?php
$commentHtml = ob_get_clean();

// 6) Generate a new math challenge for next comment (stateless)
$num1 = rand(1, 9);
$num2 = rand(1, 9);
$newAns = $num1 + $num2;
$newTime = time();
$newHash = hash('sha256', $newAns . '|' . $newTime . '|' . $salt);

// 7) Output success JSON response
echo json_encode([
    'success' => true,
    'html' => $commentHtml,
    'parent_id' => $parentId,
    'comment_id' => $commentId,
    'new_spam' => [
        'question' => "$num1 + $num2 = ?",
        'time' => $newTime,
        'hash' => $newHash
    ]
]);
