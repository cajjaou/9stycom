<?php
/**
 * Reversible migration: Widen social_accounts picture columns to TEXT for long signed Meta CDN URLs.
 */

declare(strict_types=1);

return [
    'name' => '2027_01_01_000002_widen_social_picture_columns',

    'up' => static function (PDO $pdo): void {
        $pdo->exec("
            ALTER TABLE `social_accounts`
              MODIFY COLUMN `page_picture` TEXT DEFAULT NULL,
              MODIFY COLUMN `ig_picture` TEXT DEFAULT NULL
        ");
    },

    'down' => static function (PDO $pdo): void {
        $pdo->exec("
            ALTER TABLE `social_accounts`
              MODIFY COLUMN `page_picture` VARCHAR(500) DEFAULT NULL,
              MODIFY COLUMN `ig_picture` VARCHAR(500) DEFAULT NULL
        ");
    },
];
