<?php
require_once __DIR__ . '/errors.php';
/**
 * db.php — connexion PDO l database dyal 9sty.
 * Bdel les valeurs b 7sab l'environnement dyalek (local/production).
 * Khaseha tkon barra mn webroot ila mmkn, wla mzida f .htaccess/nginx
 * bach matb9ach accessible mباشرة b URL.
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'u973920806_9sty_com');
define('DB_USER', 'u973920806_9sty_com');
define('DB_PASS', 'Anas0664@@');
define('DB_CHARSET', 'utf8mb4');

function get_db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);

        // Auto-migration: Ensure parent_id column exists in news_comments
        try {
            $pdo->query("SELECT parent_id FROM news_comments LIMIT 1");
        } catch (PDOException $e) {
            try {
                $pdo->exec("ALTER TABLE news_comments ADD COLUMN parent_id INT(11) DEFAULT NULL AFTER post_id");
                $pdo->exec("ALTER TABLE news_comments ADD INDEX idx_parent_id (parent_id)");
            } catch (PDOException $ex) {
                // Ignore or log error
            }
        }
    }
    return $pdo;
}

/*
 * IMAGE_BASE_URL: `image` f news_posts fiha ghi smiya dial fichier
 * (mtl "1780260271_363f3c6d.jpg"), machi URL kamla. Bdel hadi b l'path
 * l7a9i9i fin mkhznin les images f server dyalek.
 */
define('IMAGE_BASE_URL', 'https://9sty.com/uploads/posts/');

/**
 * news_categories ma fihach 3mod dyal loun (color). Bach kol category
 * ykhrj biha loun tabet w mayet bddelch f kol load, kanjeneriw loun
 * mn palette fixe b 7sab category_id (modulo).
 */
function category_color(int $categoryId): string
{
    $palette = ['#A32638', '#1C6E4A', '#B8860B', '#5B4B8A', '#2F6690', '#8A4B2F'];
    return $palette[$categoryId % count($palette)];
}

function post_thumb(?string $image): string
{
    return $image ? IMAGE_BASE_URL . $image : 'https://9sty.com/uploads/no-images-news.webp';
}

function time_ago(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 3600) return 'منذ ' . max(1, floor($diff / 60)) . ' دقيقة';
    if ($diff < 86400) return 'منذ ' . floor($diff / 3600) . ' ساعة';
    return 'منذ ' . floor($diff / 86400) . ' يوم';
}

/**
 * slug_is_available() — khdmha f l'admin panel dyalek mli kaykhal9o
 * post jdid wla category jdida, bach ma ywq3ch conflit bin les deux
 * jdolat (news_posts.slug w news_categories.slug 3andhom UNIQUE b
 * wa7dhom, walakin MySQL ma3andouch UNIQUE cross-table, khaskha
 * check b PHP).
 *
 * @param string $slug
 * @param string $excludeType 'post' wla 'category' — jdol li ghadi
 *   n excludiw منو l id ($excludeId), bach l'update dyal nafs l
 *   post/category ma yban lich conflit m3a rassou.
 * @param int|null $excludeId
 */
function slug_is_available(string $slug, string $excludeType = '', ?int $excludeId = null): bool
{
    $pdo = get_db();

    $postSql = "SELECT id FROM news_posts WHERE slug = ?" . ($excludeType === 'post' && $excludeId ? " AND id != ?" : '');
    $params = $excludeType === 'post' && $excludeId ? [$slug, $excludeId] : [$slug];
    $stmt = $pdo->prepare($postSql);
    $stmt->execute($params);
    if ($stmt->fetch()) {
        return false;
    }

    $catSql = "SELECT id FROM news_categories WHERE slug = ?" . ($excludeType === 'category' && $excludeId ? " AND id != ?" : '');
    $params = $excludeType === 'category' && $excludeId ? [$slug, $excludeId] : [$slug];
    $stmt = $pdo->prepare($catSql);
    $stmt->execute($params);
    if ($stmt->fetch()) {
        return false;
    }

    return true;
}

/*
 * Schema l7a9i9i dyal 9sty (news_posts / news_categories / news_comments):
 *
 * news_posts: id, post_id, auther_id, category_id, short_code, title,
 *   slug, excerpt, content (text 3adi, paragraphes mfarqin b \r\n,
 *   machi JSON), metas, image (ghi smiya dial fichier), status
 *   ('draft'|'published'|'archived'), fb_status, created_at, views.
 *
 * news_categories: id, name, slug, status, at_home, meta_title,
 *   meta_description, created_at. (ma fihach color - chouf category_color())
 *
 * news_comments: id, post_id, name, email, comment, created_at.
 */
