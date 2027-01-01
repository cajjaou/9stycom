<?php
/**
 * meta-social/MediaManager.php — Secure media upload, CMS library picker,
 * SSRF-safe URL fetcher, Base64 uploader, and automatic PNG/WebP -> JPEG conversion for Instagram.
 */

declare(strict_types=1);

class MetaSocialMediaManager
{
    private const MAX_IMAGE_BYTES = 8 * 1024 * 1024;   // 8 MB (Instagram limit)
    private const MAX_VIDEO_BYTES = 100 * 1024 * 1024; // 100 MB

    private const IMAGE_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    private const VIDEO_MIMES = [
        'video/mp4'       => 'mp4',
        'video/quicktime' => 'mov',
    ];

    private PDO $pdo;
    private string $uploadDir;
    private string $publicBaseUrl;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $baseUpload = defined('UPLOAD_DIR') ? rtrim((string) UPLOAD_DIR, '/\\') : (dirname(__DIR__) . '/uploads');
        $this->uploadDir = $baseUpload . DIRECTORY_SEPARATOR . 'social';
        if (!is_dir($this->uploadDir)) {
            @mkdir($this->uploadDir, 0755, true);
        }
        $imgBase = defined('IMAGE_BASE_URL') ? rtrim((string) IMAGE_BASE_URL, '/') : 'https://cdn.9sty.com/uploads';
        $this->publicBaseUrl = $imgBase . '/social';
    }

    /**
     * Handle a single uploaded file array from $_FILES.
     */
    public function uploadFromFile(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('فشل رفع الملف (رمز الخطأ: ' . (int) ($file['error'] ?? -1) . ').');
        }
        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw new RuntimeException('ملف الرفع غير صالح.');
        }
        $binary = file_get_contents($tmpPath);
        if (!is_string($binary) || $binary === '') {
            throw new RuntimeException('الملف فارغ.');
        }
        return $this->storeBinary($binary);
    }

    /**
     * Handle Base64-encoded media (used by MCP upload_social_media).
     */
    public function uploadFromBase64(string $b64): array
    {
        $b64 = trim($b64);
        if (preg_match('#^data:[a-z0-9.+/-]+;base64,(.+)$#is', $b64, $m)) {
            $b64 = $m[1];
        }
        $binary = base64_decode($b64, true);
        if ($binary === false || $binary === '') {
            throw new RuntimeException('بيانات Base64 غير صالحة.');
        }
        return $this->storeBinary($binary);
    }

    /**
     * Download media safely from an HTTPS URL (SSRF protected).
     */
    public function uploadFromUrl(string $url): array
    {
        $url = trim($url);
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($scheme !== 'https' || $host === '') {
            throw new RuntimeException('يجب أن يكون رابط الوسائط HTTPS صالحاً.');
        }

        // SSRF protection: resolve DNS and reject private/loopback/reserved IPs
        $ips = @gethostbynamel($host) ?: [];
        if (empty($ips)) {
            throw new RuntimeException('تعذر تحليل نطاق رابط الوسائط.');
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException('تم رفض الرابط لأسباب أمنية (SSRF protection).');
            }
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false, // Avoid redirect-based SSRF bypass
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => '9sty-SocialMediaFetcher/1.0',
        ]);
        $binary = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '' || !is_string($binary) || $code < 200 || $code >= 300 || $binary === '') {
            throw new RuntimeException('تعذر تحميل الوسائط من الرابط (HTTP ' . $code . ').');
        }
        return $this->storeBinary($binary);
    }

    /**
     * Import an existing image from the CMS uploads/ directory into social_post_media.
     */
    public function importExistingCmsFile(string $relativeName): array
    {
        $clean = ltrim(str_replace(['\\', '..'], ['/', ''], $relativeName), '/');
        if ($clean === '' || !preg_match('/^(?:social\/)?[a-zA-Z0-9._-]+\.(jpg|jpeg|png|webp)$/i', $clean)) {
            throw new RuntimeException('اسم الملف من المكتبة غير صالح.');
        }
        $baseUpload = defined('UPLOAD_DIR') ? rtrim((string) UPLOAD_DIR, '/\\') : (dirname(__DIR__) . '/uploads');
        $fullPath = $baseUpload . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (!is_file($fullPath) || !is_readable($fullPath)) {
            throw new RuntimeException('الملف غير موجود في مكتبة الوسائط.');
        }
        $binary = file_get_contents($fullPath);
        if (!is_string($binary) || $binary === '') {
            throw new RuntimeException('تعذر قراءة الملف من المكتبة.');
        }
        return $this->storeBinary($binary);
    }

    /**
     * List existing images in uploads/ and uploads/social/ for the CMS Media Library picker.
     */
    public function listCmsLibrary(int $limit = 48): array
    {
        $baseUpload = defined('UPLOAD_DIR') ? rtrim((string) UPLOAD_DIR, '/\\') : (dirname(__DIR__) . '/uploads');
        $imgBase = defined('IMAGE_BASE_URL') ? rtrim((string) IMAGE_BASE_URL, '/') : 'https://cdn.9sty.com/uploads';
        $items = [];

        $scanDirs = [
            ['dir' => $this->uploadDir, 'prefix' => 'social/'],
            ['dir' => $baseUpload, 'prefix' => ''],
        ];

        foreach ($scanDirs as $sd) {
            if (!is_dir($sd['dir'])) {
                continue;
            }
            $entries = @scandir($sd['dir']) ?: [];
            foreach ($entries as $f) {
                if ($f === '.' || $f === '..') {
                    continue;
                }
                if (!preg_match('/\.(jpg|jpeg|png|webp)$/i', $f)) {
                    continue;
                }
                $full = $sd['dir'] . DIRECTORY_SEPARATOR . $f;
                if (!is_file($full)) {
                    continue;
                }
                $items[] = [
                    'name'  => $sd['prefix'] . $f,
                    'url'   => $imgBase . '/' . $sd['prefix'] . rawurlencode($f),
                    'mtime' => (int) (@filemtime($full) ?: 0),
                    'size'  => (int) (@filesize($full) ?: 0),
                ];
            }
        }

        usort($items, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        return array_slice($items, 0, $limit);
    }

    /**
     * Validate MIME/size, save to uploads/social/, convert PNG/WebP -> JPEG if needed, and insert row.
     */
    private function storeBinary(string $binary): array
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->buffer($binary);
        $size = strlen($binary);

        $mediaType = null;
        $ext = null;
        if (isset(self::IMAGE_MIMES[$mime])) {
            if ($size > self::MAX_IMAGE_BYTES) {
                throw new RuntimeException('حجم الصورة يتجاوز الحد الأقصى (8MB).');
            }
            $mediaType = 'image';
            $ext = self::IMAGE_MIMES[$mime];
        } elseif (isset(self::VIDEO_MIMES[$mime])) {
            if ($size > self::MAX_VIDEO_BYTES) {
                throw new RuntimeException('حجم الفيديو يتجاوز الحد الأقصى (100MB).');
            }
            $mediaType = 'video';
            $ext = self::VIDEO_MIMES[$mime];
        } else {
            throw new RuntimeException('نوع الملف غير مدعوم (' . $mime . '). المسموح: JPG, PNG, WebP, MP4, MOV.');
        }

        $baseName = 'sm_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5));
        $filename = $baseName . '.' . $ext;
        $fullPath = $this->uploadDir . DIRECTORY_SEPARATOR . $filename;
        if (@file_put_contents($fullPath, $binary) === false) {
            throw new RuntimeException('تعذر حفظ الملف على السيرفر.');
        }

        $relPath = 'uploads/social/' . $filename;
        $publicUrl = $this->publicBaseUrl . '/' . $filename;

        $width = null;
        $height = null;
        $jpegRelPath = null;
        $jpegPublicUrl = null;

        if ($mediaType === 'image') {
            $dim = @getimagesizefromstring($binary);
            if (is_array($dim)) {
                $width = (int) ($dim[0] ?? 0) ?: null;
                $height = (int) ($dim[1] ?? 0) ?: null;
            }
            if ($mime === 'image/jpeg') {
                $jpegRelPath = $relPath;
                $jpegPublicUrl = $publicUrl;
            } else {
                // Convert PNG / WebP -> JPEG automatically for Instagram API compatibility
                $converted = $this->convertToJpeg($binary, $mime, $baseName);
                if ($converted !== null) {
                    $jpegRelPath = $converted['rel_path'];
                    $jpegPublicUrl = $converted['public_url'];
                }
            }
        }

        $stmt = $this->pdo->prepare("
            INSERT INTO social_post_media
                (post_id, file_path, public_url, jpeg_path, jpeg_public_url, media_type, mime_type, width, height, file_size, sort_order)
            VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
        ");
        $stmt->execute([
            $relPath,
            $publicUrl,
            $jpegRelPath,
            $jpegPublicUrl,
            $mediaType,
            $mime,
            $width,
            $height,
            $size,
        ]);

        return [
            'id'              => (int) $this->pdo->lastInsertId(),
            'file_path'       => $relPath,
            'public_url'      => $publicUrl,
            'jpeg_public_url' => $jpegPublicUrl ?: $publicUrl,
            'media_type'      => $mediaType,
            'mime_type'       => $mime,
            'width'           => $width,
            'height'          => $height,
            'file_size'       => $size,
        ];
    }

    private function convertToJpeg(string $binary, string $mime, string $baseName): ?array
    {
        if (!function_exists('imagejpeg') || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $src = @imagecreatefromstring($binary);
        if (!$src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $canvas = imagecreatetruecolor($w, $h);
        if (!$canvas) {
            imagedestroy($src);
            return null;
        }
        // White background for transparent PNG/WebP
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $src, 0, 0, 0, 0, $w, $h);

        $jpgFile = $baseName . '_ig.jpg';
        $jpgFull = $this->uploadDir . DIRECTORY_SEPARATOR . $jpgFile;
        $ok = @imagejpeg($canvas, $jpgFull, 92);
        imagedestroy($src);
        imagedestroy($canvas);

        if (!$ok) {
            return null;
        }
        return [
            'rel_path'   => 'uploads/social/' . $jpgFile,
            'public_url' => $this->publicBaseUrl . '/' . $jpgFile,
        ];
    }
}
