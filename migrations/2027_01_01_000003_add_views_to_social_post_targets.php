<?php
/**
 * Reversible migration: Add cached views_count and views_updated_at to social_post_targets.
 */

declare(strict_types=1);

return [
    'name' => '2027_01_01_000003_add_views_to_social_post_targets',

    'up' => static function (PDO $pdo): void {
        $cols = $pdo->query("SHOW COLUMNS FROM `social_post_targets`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!in_array('views_count', $cols, true)) {
            $pdo->exec("
                ALTER TABLE `social_post_targets`
                  ADD COLUMN `views_count` INT UNSIGNED DEFAULT NULL AFTER `permalink`
            ");
        }
        if (!in_array('views_updated_at', $cols, true)) {
            $pdo->exec("
                ALTER TABLE `social_post_targets`
                  ADD COLUMN `views_updated_at` DATETIME DEFAULT NULL AFTER `views_count`
            ");
        }
    },

    'down' => static function (PDO $pdo): void {
        $cols = $pdo->query("SHOW COLUMNS FROM `social_post_targets`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (in_array('views_updated_at', $cols, true)) {
            $pdo->exec("ALTER TABLE `social_post_targets` DROP COLUMN `views_updated_at`");
        }
        if (in_array('views_count', $cols, true)) {
            $pdo->exec("ALTER TABLE `social_post_targets` DROP COLUMN `views_count`");
        }
    },
];
