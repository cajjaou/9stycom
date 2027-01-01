<?php
/**
 * Reversible migration: Create Meta (Facebook & Instagram) publishing tables.
 */

declare(strict_types=1);

return [
    'name' => '2027_01_01_000001_create_meta_social_tables',

    'up' => static function (PDO $pdo): void {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `social_accounts` (
              `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
              `page_id` VARCHAR(64) NOT NULL,
              `page_name` VARCHAR(190) NOT NULL,
              `page_picture` VARCHAR(500) DEFAULT NULL,
              `ig_user_id` VARCHAR(64) DEFAULT NULL,
              `ig_username` VARCHAR(120) DEFAULT NULL,
              `ig_picture` VARCHAR(500) DEFAULT NULL,
              `access_token_enc` TEXT NOT NULL,
              `token_expires_at` DATETIME DEFAULT NULL,
              `token_status` ENUM('valid','expiring','expired','error') NOT NULL DEFAULT 'valid',
              `token_error` VARCHAR(255) DEFAULT NULL,
              `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
              `disconnected_at` DATETIME DEFAULT NULL,
              `last_tested_at` DATETIME DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_social_accounts_page_id` (`page_id`),
              KEY `idx_social_accounts_enabled` (`is_enabled`, `disconnected_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `social_posts` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `caption` TEXT NOT NULL,
              `first_comment` TEXT DEFAULT NULL,
              `status` ENUM('draft','pending','scheduled','publishing','published','partial','failed') NOT NULL DEFAULT 'draft',
              `scheduled_at` DATETIME DEFAULT NULL COMMENT 'Stored in UTC',
              `created_by` INT UNSIGNED DEFAULT NULL,
              `source` ENUM('dashboard','mcp') NOT NULL DEFAULT 'dashboard',
              `idempotency_key` VARCHAR(120) DEFAULT NULL,
              `locked_at` DATETIME DEFAULT NULL,
              `published_at` DATETIME DEFAULT NULL,
              `deleted_at` DATETIME DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_social_posts_idempotency` (`idempotency_key`),
              KEY `idx_social_posts_status_sched` (`status`, `scheduled_at`),
              KEY `idx_social_posts_deleted` (`deleted_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `social_post_media` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `post_id` BIGINT UNSIGNED DEFAULT NULL,
              `file_path` VARCHAR(500) NOT NULL,
              `public_url` VARCHAR(500) NOT NULL,
              `jpeg_path` VARCHAR(500) DEFAULT NULL,
              `jpeg_public_url` VARCHAR(500) DEFAULT NULL,
              `media_type` ENUM('image','video') NOT NULL DEFAULT 'image',
              `mime_type` VARCHAR(80) NOT NULL,
              `width` INT UNSIGNED DEFAULT NULL,
              `height` INT UNSIGNED DEFAULT NULL,
              `file_size` INT UNSIGNED DEFAULT NULL,
              `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_spm_post_order` (`post_id`, `sort_order`),
              CONSTRAINT `fk_spm_post` FOREIGN KEY (`post_id`) REFERENCES `social_posts` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `social_post_targets` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `post_id` BIGINT UNSIGNED NOT NULL,
              `account_id` INT UNSIGNED NOT NULL,
              `platform` ENUM('facebook','instagram') NOT NULL,
              `status` ENUM('pending','processing','published','failed') NOT NULL DEFAULT 'pending',
              `ig_container_id` VARCHAR(100) DEFAULT NULL,
              `ig_child_containers` TEXT DEFAULT NULL,
              `remote_post_id` VARCHAR(120) DEFAULT NULL,
              `permalink` VARCHAR(500) DEFAULT NULL,
              `comment_status` ENUM('none','pending','published','failed') NOT NULL DEFAULT 'none',
              `comment_id` VARCHAR(120) DEFAULT NULL,
              `comment_error` VARCHAR(500) DEFAULT NULL,
              `last_error` VARCHAR(500) DEFAULT NULL,
              `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
              `next_retry_at` DATETIME DEFAULT NULL,
              `published_at` DATETIME DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_spt_post_acc_plat` (`post_id`, `account_id`, `platform`),
              KEY `idx_spt_status_retry` (`status`, `next_retry_at`),
              CONSTRAINT `fk_spt_post` FOREIGN KEY (`post_id`) REFERENCES `social_posts` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_spt_account` FOREIGN KEY (`account_id`) REFERENCES `social_accounts` (`id`) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `social_logs` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `post_id` BIGINT UNSIGNED DEFAULT NULL,
              `target_id` BIGINT UNSIGNED DEFAULT NULL,
              `account_id` INT UNSIGNED DEFAULT NULL,
              `platform` VARCHAR(32) DEFAULT NULL,
              `action` VARCHAR(80) NOT NULL,
              `http_status` SMALLINT UNSIGNED DEFAULT NULL,
              `request_summary` TEXT DEFAULT NULL,
              `response_body` TEXT DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_slogs_post` (`post_id`),
              KEY `idx_slogs_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    },

    'down' => static function (PDO $pdo): void {
        $pdo->exec("DROP TABLE IF EXISTS `social_logs`");
        $pdo->exec("DROP TABLE IF EXISTS `social_post_targets`");
        $pdo->exec("DROP TABLE IF EXISTS `social_post_media`");
        $pdo->exec("DROP TABLE IF EXISTS `social_posts`");
        $pdo->exec("DROP TABLE IF EXISTS `social_accounts`");
    },
];
