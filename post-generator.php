<?php
/**
 * post-generator.php — Self-contained 1080x1350 (4:5) Social Media News Image Generator for 9sty.com
 * Generates ready-to-post Facebook & Instagram images using HTML5 Canvas + Cairo Arabic font.
 */

declare(strict_types=1);

session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Strict',
    'path' => '/',
]);
session_start();

if (empty($_SESSION['admin_logged'])) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' || isset($_GET['action'])) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'يجب تسجيل الدخول كمدير أولاً.']);
        exit;
    }
    header('Location: /dashbarod/');
    exit;
}

if (file_exists(__DIR__ . '/errors.php')) {
    require_once __DIR__ . '/errors.php';
}

// Resolve default site logo URL/path safely
$defaultLogoUrl = 'https://cdn.9sty.com/uploads/logo_akhbaralmghrib.svg';
$siteDisplayUrl = 'www.9sty.com';
if (file_exists(__DIR__ . '/db.php')) {
    try {
        require_once __DIR__ . '/db.php';
        $configuredLogo = trim((string) get_setting('site_logo', ''));
        if ($configuredLogo !== '') {
            $defaultLogoUrl = $configuredLogo;
        }
        $configuredSiteUrl = trim((string) get_setting('site_url', ''));
        if ($configuredSiteUrl !== '') {
            $host = parse_url($configuredSiteUrl, PHP_URL_HOST);
            if (!empty($host)) {
                $siteDisplayUrl = str_starts_with($host, 'www.') ? $host : ('www.' . $host);
            }
        }
    } catch (Throwable $e) {
    }
}

// Same-origin logo proxy so HTML5 Canvas toDataURL() / download is NEVER tainted by CORS
if (isset($_GET['action']) && $_GET['action'] === 'logo') {
    $candidates = [
        __DIR__ . '/logo.png',
        __DIR__ . '/assets/logo.png',
        __DIR__ . '/uploads/logo_akhbaralmghrib.svg',
    ];
    foreach ($candidates as $localPath) {
        if (is_file($localPath) && is_readable($localPath)) {
            $ext = strtolower(pathinfo($localPath, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'svg'  => 'image/svg+xml',
                'png'  => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                default => 'application/octet-stream',
            };
            header('Content-Type: ' . $mime);
            header('Cache-Control: public, max-age=3600');
            readfile($localPath);
            exit;
        }
    }
    if (preg_match('#^https?://#i', $defaultLogoUrl)) {
        $ch = curl_init($defaultLogoUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $data = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ct = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        if ($code === 200 && is_string($data) && $data !== '') {
            $allowed = ['image/svg+xml', 'image/png', 'image/jpeg', 'image/webp', 'image/gif'];
            $cleanMime = trim(explode(';', $ct)[0]);
            if (in_array($cleanMime, $allowed, true)) {
                header('Content-Type: ' . $cleanMime);
                header('Cache-Control: public, max-age=3600');
                echo $data;
                exit;
            }
        }
    }
    http_response_code(404);
    exit;
}

// Optional: Save generated base64 image to exports/ folder
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_export') {
    header('Content-Type: application/json; charset=utf-8');
    $dataUrl = (string) ($_POST['image_data'] ?? '');
    $format = strtolower(trim((string) ($_POST['format'] ?? 'png')));
    if (!in_array($format, ['png', 'jpg', 'jpeg'], true)) {
        $format = 'png';
    }

    if (!preg_match('#^data:image/(png|jpeg|jpg);base64,(.+)$#s', $dataUrl, $m)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'صيغة الصورة غير صالحة.']);
        exit;
    }

    $binary = base64_decode($m[2], true);
    if ($binary === false || strlen($binary) === 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'فشل فك ترميز الصورة.']);
        exit;
    }

    if (strlen($binary) > 10 * 1024 * 1024) {
        http_response_code(413);
        echo json_encode(['success' => false, 'message' => 'حجم الصورة يتجاوز الحد المسموح (10MB).']);
        exit;
    }

    $imgInfo = @getimagesizefromstring($binary);
    if ($imgInfo === false || !in_array($imgInfo['mime'] ?? '', ['image/png', 'image/jpeg'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'الملف ليس صورة صالحة.']);
        exit;
    }

    $exportsDir = __DIR__ . '/exports';
    if (!is_dir($exportsDir) && !@mkdir($exportsDir, 0755, true)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'تعذر إنشاء مجلد exports/.']);
        exit;
    }

    $ext = ($imgInfo['mime'] === 'image/jpeg') ? 'jpg' : 'png';
    $filename = '9sty_post_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
    $targetPath = $exportsDir . '/' . $filename;

    if (@file_put_contents($targetPath, $binary) === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'تعذر حفظ الصورة في السيرفر.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'تم حفظ الصورة بنجاح!',
        'filename' => $filename,
        'url' => '/exports/' . $filename,
    ]);
    exit;
}

$defaultFooterText = 'الموقع : ' . $siteDisplayUrl;

// Logged-in admin profile (shown in the topbar)
$adminUsername = $_SESSION['admin_username'] ?? 'Admin';
$adminInitial  = mb_strtoupper(mb_substr($adminUsername, 0, 1));
$adminRole     = (int) ($_SESSION['admin_role'] ?? 1);
$adminRoleLabel = $adminRole === 1 ? 'مدير النظام' : 'مستخدم';
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>مولّد صور السوشيال ميديا (1080×1350) | 9sty.com</title>
<link rel="icon" type="image/svg+xml" href="post-generator.php?action=logo">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800;900&display=swap" rel="stylesheet">
<style>
  :root {
    --bg: #f0f7fa;
    --surface: #ffffff;
    --surface-2: #f6fafd;
    --border: #dcebf2;
    --navy: #18324D;
    --yellow: #F2D622;
    --red: #EF4444;
    --text: #1c3452;
    --muted: #556b86;
    --radius: 14px;
    --shadow: 0 6px 20px rgba(24, 50, 77, 0.08);
  }
  *, *::before, *::after { box-sizing: border-box; }
  body {
    margin: 0;
    font-family: 'Cairo', system-ui, sans-serif;
    background: var(--bg);
    color: var(--text);
    min-height: 100vh;
  }
  .topbar {
    background: var(--navy);
    color: #fff;
    padding: 14px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    border-bottom: 3px solid var(--yellow);
  }
  .topbar-brand {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 17px;
    font-weight: 800;
  }
  .topbar-brand span.badge {
    background: var(--yellow);
    color: var(--navy);
    font-size: 11px;
    padding: 2px 10px;
    border-radius: 999px;
    font-weight: 900;
  }
  .topbar a {
    color: #d1ebf3;
    text-decoration: none;
    font-size: 13px;
    font-weight: 700;
    padding: 6px 12px;
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.1);
  }
  .topbar a:hover { background: rgba(255, 255, 255, 0.18); color: #fff; }

  .workspace {
    max-width: 1280px;
    margin: 24px auto;
    padding: 0 20px 40px;
    display: grid;
    grid-template-columns: 440px minmax(0, 1fr);
    gap: 24px;
    align-items: start;
  }
  @media (max-width: 960px) {
    .workspace { grid-template-columns: 1fr; }
  }

  .panel {
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 20px;
    box-shadow: var(--shadow);
  }
  .panel h2 {
    margin: 0 0 16px;
    font-size: 16px;
    font-weight: 800;
    padding-bottom: 10px;
    border-bottom: 2px solid var(--border);
  }

  .field { margin-bottom: 16px; }
  .field label {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 13px;
    font-weight: 800;
    margin-bottom: 6px;
    color: var(--text);
  }
  .field small { font-size: 11.5px; color: var(--muted); display: block; margin-top: 5px; line-height: 1.5; }
  .input, textarea {
    width: 100%;
    font-family: inherit;
    font-size: 13.5px;
    padding: 10px 12px;
    border: 1.5px solid var(--border);
    border-radius: 10px;
    background: var(--surface-2);
    color: var(--text);
    outline: none;
    transition: border-color .15s;
  }
  .input:focus, textarea:focus { border-color: var(--navy); background: #fff; }
  textarea { resize: vertical; min-height: 92px; line-height: 1.6; font-weight: 700; }

  .dropzone {
    border: 2px dashed #9ec2d4;
    border-radius: 12px;
    padding: 18px;
    text-align: center;
    background: var(--surface-2);
    cursor: pointer;
    transition: all .15s;
  }
  .dropzone:hover, .dropzone.dragover {
    border-color: var(--navy);
    background: #fefbe8;
  }
  .dropzone strong { display: block; font-size: 13.5px; margin-bottom: 4px; }
  .dropzone span { font-size: 11.5px; color: var(--muted); }

  .sliders {
    display: grid;
    grid-template-columns: 1fr;
    gap: 10px;
    margin-top: 10px;
    background: var(--surface-2);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 10px 12px;
  }
  .slider-row {
    display: grid;
    grid-template-columns: 78px 1fr 44px;
    gap: 8px;
    align-items: center;
    font-size: 12px;
    font-weight: 700;
  }
  .slider-row input[type="range"] { width: 100%; accent-color: var(--navy); }
  .slider-row span.val { text-align: left; color: var(--muted); font-family: monospace; font-size: 11.5px; }

  .presets {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 8px;
  }
  .preset-btn {
    border: 1px solid var(--border);
    background: var(--surface-2);
    color: var(--text);
    font-family: inherit;
    font-size: 11.5px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 999px;
    cursor: pointer;
  }
  .preset-btn:hover { background: var(--yellow); color: var(--navy); border-color: var(--yellow); }

  .highlight-hint {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    font-size: 11.5px;
    margin-top: 6px;
  }
  .hl-y { background: #fef3c7; color: #92400e; padding: 2px 8px; border-radius: 6px; font-weight: 700; }
  .hl-r { background: #fee2e2; color: #b91c1c; padding: 2px 8px; border-radius: 6px; font-weight: 700; }

  .toggle-row {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
    margin-top: 8px;
  }
  .toggle-row input { width: 16px; height: 16px; accent-color: var(--navy); }

  .theme-swatches { display: flex; gap: 8px; flex-wrap: wrap; }
  .swatch-btn {
    border: 2px solid var(--border);
    background: #fff;
    border-radius: 10px;
    padding: 6px 10px;
    font-family: inherit;
    font-size: 11.5px;
    font-weight: 800;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }
  .swatch-btn.active { border-color: var(--navy); box-shadow: 0 0 0 2px var(--yellow); }
  .swatch-dot { width: 14px; height: 14px; border-radius: 50%; border: 1px solid rgba(0,0,0,.15); }

  .actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 18px; }
  .btn {
    border: none;
    border-radius: 11px;
    padding: 12px 14px;
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 800;
    cursor: pointer;
    transition: transform .12s, filter .12s;
  }
  .btn:hover { transform: translateY(-1px); filter: brightness(1.04); }
  .btn-primary { background: var(--yellow); color: var(--navy); }
  .btn-navy { background: var(--navy); color: #fff; }
  .btn-save { grid-column: 1 / -1; background: #10b981; color: #fff; }
  .status-msg {
    display: none;
    margin-top: 12px;
    padding: 10px 12px;
    border-radius: 10px;
    font-size: 12.5px;
    font-weight: 700;
    text-align: center;
  }
  .status-msg.ok { display: block; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
  .status-msg.err { display: block; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }

  /* Preview Stage */
  .preview-panel {
    display: flex;
    flex-direction: column;
    align-items: center;
  }
  @media (min-width: 961px) {
    .preview-panel {
      position: sticky;
      top: 20px;
      align-self: start;
    }
  }
  .preview-meta {
    width: 100%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
    font-size: 12.5px;
    font-weight: 700;
    color: var(--muted);
  }
  .canvas-frame {
    width: 100%;
    max-width: 540px;
    border-radius: 14px;
    overflow: hidden;
    box-shadow: 0 18px 44px rgba(24, 50, 77, 0.22);
    border: 1px solid var(--border);
    background: #18324D;
    cursor: grab;
  }
  .canvas-frame:active { cursor: grabbing; }
  #preview-canvas {
    width: 100%;
    height: auto;
    display: block;
  }
</style>
</head>
<body>

<div class="topbar">
  <div class="topbar-brand">
    <span>مولّد صور السوشيال ميديا</span>
    <span class="badge">1080×1350 • 4:5</span>
  </div>
  <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
    <a href="/dashbarod/posts">العودة للمنشورات القصيرة</a>
    <a href="/">عرض الموقع</a>
    <div style="display:flex;align-items:center;gap:8px;padding:4px 10px;border-radius:999px;background:rgba(255,255,255,0.12);" title="<?= htmlspecialchars($adminUsername) ?> • <?= htmlspecialchars($adminRoleLabel) ?>">
      <span style="width:28px;height:28px;border-radius:50%;background:var(--yellow);color:var(--navy);display:inline-flex;align-items:center;justify-content:center;font-size:13px;font-weight:900;"><?= htmlspecialchars($adminInitial) ?></span>
      <span style="font-size:12px;font-weight:700;color:#fff;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?= htmlspecialchars($adminUsername) ?></span>
      <span style="font-size:10.5px;color:#d1ebf3;font-weight:600;"><?= htmlspecialchars($adminRoleLabel) ?></span>
    </div>
    <a href="/dashbarod/index.php?logout=1" style="background:rgba(239,68,68,0.18);color:#fecaca;">تسجيل الخروج</a>
  </div>
</div>

<div class="workspace">
  <!-- Controls Panel -->
  <div class="panel">
    <h2>إعدادات التصميم</h2>

    <div class="field">
      <label>
        <span>1. صورة الخبر</span>
        <button type="button" class="preset-btn" onclick="resetPanZoom()">إعادة ضبط الإطار</button>
      </label>
      <div class="dropzone" id="dropzone" onclick="document.getElementById('photo-input').click()">
        <strong>اسحب الصورة هنا أو اضغط للاختيار</strong>
        <span>يدعم JPG, PNG, WebP — ويمكنك السحب مباشرة فوق المعاينة</span>
        <input type="file" id="photo-input" accept="image/*" style="display:none;">
      </div>
      <div class="sliders">
        <div class="slider-row">
          <span>تكبير</span>
          <input type="range" id="zoom-range" min="1" max="3" step="0.02" value="1">
          <span class="val" id="zoom-val">1.00×</span>
        </div>
        <div class="slider-row">
          <span>أفقي (X)</span>
          <input type="range" id="pan-x-range" min="-100" max="100" step="1" value="0">
          <span class="val" id="pan-x-val">0</span>
        </div>
        <div class="slider-row">
          <span>عمودي (Y)</span>
          <input type="range" id="pan-y-range" min="-100" max="100" step="1" value="0">
          <span class="val" id="pan-y-val">0</span>
        </div>
      </div>
    </div>

    <div class="field">
      <label for="headline-input">2. العنوان الرئيسي (Headline)</label>
      <textarea id="headline-input" placeholder="اكتب عنوان الخبر هنا...">تحول *كبير* في قطاع الطاقة والذكاء الاصطناعي بـ !المغرب!</textarea>
      <div class="highlight-hint">
        <span class="hl-y">*كلمة* ← أصفر ذهبي</span>
        <span class="hl-r">!كلمة! ← أحمر عاجل</span>
      </div>
    </div>

    <div class="field">
      <label for="category-input">3. شارة القسم (اختياري — اتركها فارغة لإخفائها)</label>
      <input type="text" id="category-input" class="input" value="" placeholder="مثال: عاجل، رياضة، اقتصاد...">
      <div class="presets">
        <button type="button" class="preset-btn" onclick="setCategory('')">بدون شارة</button>
        <button type="button" class="preset-btn" onclick="setCategory('عاجل')">عاجل</button>
        <button type="button" class="preset-btn" onclick="setCategory('أخبار وطنية')">أخبار وطنية</button>
        <button type="button" class="preset-btn" onclick="setCategory('رياضة')">رياضة</button>
        <button type="button" class="preset-btn" onclick="setCategory('اقتصاد')">اقتصاد</button>
        <button type="button" class="preset-btn" onclick="setCategory('سياسة')">سياسة</button>
        <button type="button" class="preset-btn" onclick="setCategory('مجتمع')">مجتمع</button>
        <button type="button" class="preset-btn" onclick="setCategory('الذكاء الاصطناعي')">الذكاء الاصطناعي</button>
        <button type="button" class="preset-btn" onclick="setCategory('أخبار دولية')">أخبار دولية</button>
      </div>
    </div>

    <div class="field">
      <label for="footer-input">4. نص الموقع أسفل الصورة</label>
      <input type="text" id="footer-input" class="input" value="<?= htmlspecialchars($defaultFooterText) ?>">
    </div>

    <div class="field">
      <label>5. الشعار (Logo) وثيم الألوان</label>
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
        <button type="button" class="preset-btn" onclick="document.getElementById('logo-input').click()">رفع شعار مخصص (Override)</button>
        <input type="file" id="logo-input" accept="image/*" style="display:none;">
      </div>
      <div class="sliders" style="margin-top:8px;">
        <div class="slider-row">
          <span>حجم الشعار</span>
          <input type="range" id="logo-size-range" min="40" max="180" step="2" value="92">
          <span class="val" id="logo-size-val">92px</span>
        </div>
      </div>
      <label class="toggle-row">
        <input type="checkbox" id="logo-white-toggle">
        <span>تحويل الشعار للأبيض مع ظل واضح (مفيد للصور الداكنة)</span>
      </label>
      <div class="theme-swatches" style="margin-top:10px;">
        <button type="button" class="swatch-btn active" data-navy="#18324D" data-accent="#F2D622" onclick="selectTheme(this)">
          <span class="swatch-dot" style="background:#18324D;"></span>كحلي وذهبي (الافتراضي)
        </button>
        <button type="button" class="swatch-btn" data-navy="#111827" data-accent="#EF4444" onclick="selectTheme(this)">
          <span class="swatch-dot" style="background:#EF4444;"></span>عاجل أحمر
        </button>
        <button type="button" class="swatch-btn" data-navy="#0F2922" data-accent="#10B981" onclick="selectTheme(this)">
          <span class="swatch-dot" style="background:#10B981;"></span>أخضر زمردي
        </button>
      </div>
    </div>

    <div class="actions">
      <button type="button" class="btn btn-primary" onclick="downloadImage('png')">تحميل الصورة (PNG)</button>
      <button type="button" class="btn btn-navy" onclick="downloadImage('jpg')">تحميل الصورة (JPG)</button>
      <button type="button" class="btn btn-save" id="btn-save-server" onclick="saveToServer()">حفظ في السيرفر (exports/)</button>
    </div>
    <div id="status-msg" class="status-msg"></div>
  </div>

  <!-- Live Canvas Preview -->
  <div class="panel preview-panel">
    <div class="preview-meta">
      <span>المعاينة المباشرة (اسحب فوق الصورة لتحريكها)</span>
      <span>1080 × 1350 px</span>
    </div>
    <div class="canvas-frame" id="canvas-frame">
      <canvas id="preview-canvas" width="1080" height="1350"></canvas>
    </div>
  </div>
</div>

<script>
(function () {
  var W = 1080, H = 1350, PHOTO_H = 770, DIVIDER_H = 10;
  var canvas = document.getElementById('preview-canvas');
  var ctx = canvas.getContext('2d');

  var state = {
    photoImg: null,
    logoImg: null,
    zoom: 1,
    panX: 0,
    panY: 0,
    navy: '#18324D',
    accent: '#F2D622',
    red: '#EF4444',
    whiteLogo: false,
    logoSize: 92
  };

  function showStatus(msg, ok) {
    var el = document.getElementById('status-msg');
    el.className = 'status-msg ' + (ok ? 'ok' : 'err');
    el.textContent = msg;
  }

  function parseHeadlineSegments(rawText) {
    var lines = String(rawText || '').split(/\r?\n/);
    return lines.map(function (line) {
      var tokens = [];
      var re = /(\*[^*]+\*|![^!]+!)/g;
      var last = 0, m;
      while ((m = re.exec(line)) !== null) {
        if (m.index > last) {
          pushWords(tokens, line.slice(last, m.index), '#FFFFFF');
        }
        var part = m[0];
        if (part.startsWith('*') && part.endsWith('*')) {
          pushWords(tokens, part.slice(1, -1), state.accent);
        } else if (part.startsWith('!') && part.endsWith('!')) {
          pushWords(tokens, part.slice(1, -1), state.red);
        }
        last = re.lastIndex;
      }
      if (last < line.length) {
        pushWords(tokens, line.slice(last), '#FFFFFF');
      }
      return tokens;
    });
  }

  function pushWords(arr, text, color) {
    var words = text.trim().split(/\s+/).filter(Boolean);
    words.forEach(function (w) { arr.push({ text: w, color: color }); });
  }

  function wrapTokens(paragraphs, fontSize, maxWidth) {
    ctx.font = '900 ' + fontSize + 'px Cairo, sans-serif';
    var spaceW = ctx.measureText(' ').width;
    var wrapped = [];
    paragraphs.forEach(function (words) {
      if (!words.length) return;
      var line = [];
      var lineW = 0;
      words.forEach(function (tok) {
        var tw = ctx.measureText(tok.text).width;
        var addW = line.length ? (spaceW + tw) : tw;
        if (line.length && lineW + addW > maxWidth) {
          wrapped.push(line);
          line = [tok];
          lineW = tw;
        } else {
          line.push(tok);
          lineW += addW;
        }
      });
      if (line.length) wrapped.push(line);
    });
    return wrapped;
  }

  function drawRoundedRect(x, y, w, h, r) {
    r = Math.max(0, Math.min(r, w / 2, h / 2));
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h - r);
    ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    ctx.lineTo(x + r, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
  }

  function drawLogoAt(x, y, targetH, opts) {
    if (!state.logoImg || !state.logoImg.naturalWidth) return;
    var ratio = state.logoImg.naturalWidth / state.logoImg.naturalHeight;
    var targetW = targetH * ratio;
    ctx.save();
    ctx.globalAlpha = opts.alpha !== undefined ? opts.alpha : 1;
    if (opts.shadow) {
      ctx.shadowColor = 'rgba(0,0,0,0.45)';
      ctx.shadowBlur = 18;
      ctx.shadowOffsetY = 5;
    }
    if (opts.white) {
      ctx.filter = 'brightness(0) invert(1)';
    }
    ctx.drawImage(state.logoImg, x, y, targetW, targetH);
    ctx.restore();
  }

  function render() {
    ctx.clearRect(0, 0, W, H);

    // 1) Top 57% photo area (y: 0..770)
    ctx.save();
    ctx.beginPath();
    ctx.rect(0, 0, W, PHOTO_H);
    ctx.clip();

    if (state.photoImg && state.photoImg.naturalWidth) {
      var img = state.photoImg;
      var coverScale = Math.max(W / img.naturalWidth, PHOTO_H / img.naturalHeight);
      var drawW = img.naturalWidth * coverScale * state.zoom;
      var drawH = img.naturalHeight * coverScale * state.zoom;
      var maxShiftX = Math.max(0, (drawW - W) / 2);
      var maxShiftY = Math.max(0, (drawH - PHOTO_H) / 2);
      var offsetX = (W - drawW) / 2 + (state.panX / 100) * Math.max(maxShiftX, 180);
      var offsetY = (PHOTO_H - drawH) / 2 + (state.panY / 100) * Math.max(maxShiftY, 180);
      ctx.drawImage(img, offsetX, offsetY, drawW, drawH);
    } else {
      var phGrad = ctx.createLinearGradient(0, 0, W, PHOTO_H);
      phGrad.addColorStop(0, '#24476b');
      phGrad.addColorStop(1, '#102438');
      ctx.fillStyle = phGrad;
      ctx.fillRect(0, 0, W, PHOTO_H);
      ctx.fillStyle = 'rgba(255,255,255,0.65)';
      ctx.font = '700 34px Cairo, sans-serif';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText('ارفع صورة الخبر من القائمة الجانبية', W / 2, PHOTO_H / 2);
    }
    ctx.restore();

    // Subtle soft top vignette for logo readability
    var topVig = ctx.createLinearGradient(0, 0, 0, 170);
    topVig.addColorStop(0, 'rgba(0,0,0,0.34)');
    topVig.addColorStop(1, 'transparent');
    ctx.fillStyle = topVig;
    ctx.fillRect(0, 0, W, 170);

    // Top-right brand logo
    if (state.logoImg && state.logoImg.naturalWidth) {
      var logoH = state.logoSize || 92;
      var logoW = logoH * (state.logoImg.naturalWidth / state.logoImg.naturalHeight);
      drawLogoAt(W - 45 - logoW, 40, logoH, { shadow: true, white: state.whiteLogo });
    }

    // 2) Divider bar (y: 770..780)
    ctx.fillStyle = state.accent;
    ctx.fillRect(0, PHOTO_H, W, DIVIDER_H);

    // 3) Bottom 43% navy panel (y: 780..1350)
    var panelY = PHOTO_H + DIVIDER_H;
    var panelH = H - panelY;
    ctx.fillStyle = state.navy;
    ctx.fillRect(0, panelY, W, panelH);

    // Subtle oversized watermark in bottom-left (~6% opacity)
    if (state.logoImg && state.logoImg.naturalWidth) {
      ctx.save();
      ctx.beginPath();
      ctx.rect(0, panelY, W, panelH);
      ctx.clip();
      drawLogoAt(-45, H - 310, 340, { alpha: 0.06, white: true });
      ctx.restore();
    }

    var headlineTopLimit = panelY + 46;
    var categoryText = (document.getElementById('category-input').value || '').trim();
    if (categoryText !== '') {
      ctx.font = '800 30px Cairo, sans-serif';
      var catW = ctx.measureText(categoryText).width + 64;
      var catH = 54;
      var catX = (W - catW) / 2;
      var catY = panelY + 34;
      ctx.fillStyle = state.accent;
      drawRoundedRect(catX, catY, catW, catH, 999);
      ctx.fill();
      ctx.fillStyle = state.navy;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.direction = 'rtl';
      ctx.fillText(categoryText, W / 2, catY + catH / 2 + 2);
      headlineTopLimit = catY + catH + 22;
    }

    // Headline area (auto-sized, centered, RTL word-level coloring)
    var footerPillY = H - 102;
    var dividerLineY = footerPillY - 46;
    var maxHeadlineHeight = dividerLineY - headlineTopLimit - 16;
    var maxTextWidth = W - 130; // 65px left/right safe margin

    var rawHeadline = document.getElementById('headline-input').value || '';
    var paragraphs = parseHeadlineSegments(rawHeadline);
    var fontSize = categoryText ? 66 : 78;
    var lines = wrapTokens(paragraphs, fontSize, maxTextWidth);
    var lineHeight = Math.round(fontSize * 1.26);

    while ((lines.length > 3 || lines.length * lineHeight > maxHeadlineHeight) && fontSize > 38) {
      fontSize -= 2;
      lines = wrapTokens(paragraphs, fontSize, maxTextWidth);
      lineHeight = Math.round(fontSize * 1.24);
    }

    ctx.font = '900 ' + fontSize + 'px Cairo, sans-serif';
    ctx.textBaseline = 'middle';
    ctx.direction = 'rtl';
    var spaceW = ctx.measureText(' ').width;
    var totalTextH = lines.length * lineHeight;
    var startY = headlineTopLimit + (maxHeadlineHeight - totalTextH) / 2 + lineHeight / 2;

    lines.forEach(function (tokens, rowIdx) {
      var rowWidth = tokens.reduce(function (acc, tok, i) {
        return acc + ctx.measureText(tok.text).width + (i > 0 ? spaceW : 0);
      }, 0);
      // Draw right-to-left cleanly so word order & inline highlights are exact
      var cursorX = (W + rowWidth) / 2;
      var y = startY + rowIdx * lineHeight;
      tokens.forEach(function (tok) {
        var tw = ctx.measureText(tok.text).width;
        ctx.fillStyle = tok.color;
        ctx.textAlign = 'right';
        ctx.fillText(tok.text, cursorX, y);
        cursorX -= (tw + spaceW);
      });
    });

    // Short white divider line (500 x 4px)
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect((W - 500) / 2, dividerLineY, 500, 4);

    // Golden yellow footer pill
    var footerText = (document.getElementById('footer-input').value || '').trim();
    if (footerText !== '') {
      ctx.font = '800 30px Cairo, sans-serif';
      var fw = Math.max(360, ctx.measureText(footerText).width + 76);
      var fh = 58;
      var fx = (W - fw) / 2;
      ctx.fillStyle = state.accent;
      drawRoundedRect(fx, footerPillY, fw, fh, 999);
      ctx.fill();
      ctx.fillStyle = state.navy;
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.direction = 'rtl';
      ctx.fillText(footerText, W / 2, footerPillY + fh / 2 + 2);
    }
  }

  function loadPhotoFile(file) {
    if (!file || !file.type.startsWith('image/')) return;
    var reader = new FileReader();
    reader.onload = function (ev) {
      var img = new Image();
      img.onload = function () {
        state.photoImg = img;
        resetPanZoom();
      };
      img.src = ev.target.result;
    };
    reader.readAsDataURL(file);
  }

  function loadDefaultLogo() {
    var img = new Image();
    img.crossOrigin = 'anonymous';
    img.onload = function () { state.logoImg = img; render(); };
    img.src = 'post-generator.php?action=logo';
  }

  // Drag directly on canvas to pan photo
  var dragging = false, dragStartX = 0, dragStartY = 0, startPanX = 0, startPanY = 0;
  var frame = document.getElementById('canvas-frame');
  frame.addEventListener('pointerdown', function (e) {
    if (!state.photoImg) return;
    dragging = true;
    dragStartX = e.clientX;
    dragStartY = e.clientY;
    startPanX = state.panX;
    startPanY = state.panY;
  });
  window.addEventListener('pointermove', function (e) {
    if (!dragging) return;
    var dx = (e.clientX - dragStartX) * 0.45;
    var dy = (e.clientY - dragStartY) * 0.45;
    state.panX = Math.max(-100, Math.min(100, Math.round(startPanX + dx)));
    state.panY = Math.max(-100, Math.min(100, Math.round(startPanY + dy)));
    document.getElementById('pan-x-range').value = state.panX;
    document.getElementById('pan-y-range').value = state.panY;
    document.getElementById('pan-x-val').textContent = state.panX;
    document.getElementById('pan-y-val').textContent = state.panY;
    render();
  });
  window.addEventListener('pointerup', function () { dragging = false; });

  // Events
  document.getElementById('photo-input').addEventListener('change', function (e) {
    loadPhotoFile(e.target.files[0]);
  });
  var dz = document.getElementById('dropzone');
  dz.addEventListener('dragover', function (e) { e.preventDefault(); dz.classList.add('dragover'); });
  dz.addEventListener('dragleave', function () { dz.classList.remove('dragover'); });
  dz.addEventListener('drop', function (e) {
    e.preventDefault();
    dz.classList.remove('dragover');
    loadPhotoFile(e.dataTransfer.files[0]);
  });

  document.getElementById('logo-input').addEventListener('change', function (e) {
    var file = e.target.files[0];
    if (!file) return;
    var reader = new FileReader();
    reader.onload = function (ev) {
      var img = new Image();
      img.onload = function () { state.logoImg = img; render(); };
      img.src = ev.target.result;
    };
    reader.readAsDataURL(file);
  });

  document.getElementById('logo-white-toggle').addEventListener('change', function (e) {
    state.whiteLogo = e.target.checked;
    render();
  });

  document.getElementById('logo-size-range').addEventListener('input', function (e) {
    state.logoSize = parseInt(e.target.value, 10) || 92;
    document.getElementById('logo-size-val').textContent = state.logoSize + 'px';
    render();
  });

  ['headline-input', 'category-input', 'footer-input'].forEach(function (id) {
    document.getElementById(id).addEventListener('input', render);
  });

  document.getElementById('zoom-range').addEventListener('input', function (e) {
    state.zoom = parseFloat(e.target.value);
    document.getElementById('zoom-val').textContent = state.zoom.toFixed(2) + '×';
    render();
  });
  document.getElementById('pan-x-range').addEventListener('input', function (e) {
    state.panX = parseInt(e.target.value, 10);
    document.getElementById('pan-x-val').textContent = state.panX;
    render();
  });
  document.getElementById('pan-y-range').addEventListener('input', function (e) {
    state.panY = parseInt(e.target.value, 10);
    document.getElementById('pan-y-val').textContent = state.panY;
    render();
  });

  window.resetPanZoom = function () {
    state.zoom = 1; state.panX = 0; state.panY = 0;
    document.getElementById('zoom-range').value = 1;
    document.getElementById('pan-x-range').value = 0;
    document.getElementById('pan-y-range').value = 0;
    document.getElementById('zoom-val').textContent = '1.00×';
    document.getElementById('pan-x-val').textContent = '0';
    document.getElementById('pan-y-val').textContent = '0';
    render();
  };

  window.setCategory = function (val) {
    document.getElementById('category-input').value = val;
    render();
  };

  window.selectTheme = function (btn) {
    document.querySelectorAll('.swatch-btn').forEach(function (b) { b.classList.remove('active'); });
    btn.classList.add('active');
    state.navy = btn.getAttribute('data-navy');
    state.accent = btn.getAttribute('data-accent');
    render();
  };

  function safeFilename(ext) {
    var title = (document.getElementById('headline-input').value || '')
      .replace(/[*!]/g, '')
      .trim()
      .replace(/\s+/g, '-')
      .slice(0, 40);
    return '9sty-' + (title || Date.now()) + '.' + ext;
  }

  window.downloadImage = function (fmt) {
    document.fonts.ready.then(function () {
      render();
      var mime = fmt === 'jpg' ? 'image/jpeg' : 'image/png';
      var quality = fmt === 'jpg' ? 0.92 : undefined;
      try {
        var dataUrl = canvas.toDataURL(mime, quality);
        var a = document.createElement('a');
        a.href = dataUrl;
        a.download = safeFilename(fmt);
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
      } catch (e) {
        showStatus('تعذر التحميل بسبب قيود CORS على الصورة. جرّب رفع الصورة من الجهاز.', false);
      }
    });
  };

  window.saveToServer = function () {
    document.fonts.ready.then(function () {
      render();
      var btn = document.getElementById('btn-save-server');
      btn.disabled = true;
      btn.textContent = 'جارٍ الحفظ...';
      var dataUrl = canvas.toDataURL('image/png');
      var fd = new FormData();
      fd.append('action', 'save_export');
      fd.append('format', 'png');
      fd.append('image_data', dataUrl);
      fetch('post-generator.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          btn.disabled = false;
          btn.textContent = 'حفظ في السيرفر (exports/)';
          if (d.success) {
            showStatus('تم الحفظ بنجاح: ' + d.url, true);
          } else {
            showStatus(d.message || 'فشل الحفظ.', false);
          }
        })
        .catch(function () {
          btn.disabled = false;
          btn.textContent = 'حفظ في السيرفر (exports/)';
          showStatus('خطأ في الاتصال بالسيرفر.', false);
        });
    });
  };

  document.fonts.ready.then(function () {
    loadDefaultLogo();
    render();
  });
})();
</script>
</body>
</html>
