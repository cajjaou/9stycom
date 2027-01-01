<?php
/**
 * migrations/migrate.php — Reversible PHP Migration Runner.
 *
 * CLI usage:
 *   php migrations/migrate.php up
 *   php migrations/migrate.php down
 *
 * Programmatic usage:
 *   require_once __DIR__ . '/migrations/migrate.php';
 *   meta_social_ensure_tables($pdo);
 */

declare(strict_types=1);

function meta_social_run_migrations(PDO $pdo, string $direction = 'up'): array
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `schema_migrations` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `migration` VARCHAR(190) NOT NULL,
          `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uq_schema_migration` (`migration`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $files = glob(__DIR__ . '/*_*.php') ?: [];
    sort($files);
    if ($direction === 'down') {
        $files = array_reverse($files);
    }

    $applied = $pdo->query("SELECT migration FROM schema_migrations")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $results = [];

    foreach ($files as $file) {
        if (basename($file) === 'migrate.php') {
            continue;
        }
        $def = require $file;
        if (!is_array($def) || empty($def['name']) || !isset($def['up'], $def['down'])) {
            continue;
        }
        $name = (string) $def['name'];

        if ($direction === 'up') {
            if (in_array($name, $applied, true)) {
                continue;
            }
            $def['up']($pdo);
            $pdo->prepare("INSERT IGNORE INTO schema_migrations (migration) VALUES (?)")->execute([$name]);
            $results[] = "APPLIED: $name";
        } elseif ($direction === 'down') {
            if (!in_array($name, $applied, true)) {
                continue;
            }
            $def['down']($pdo);
            $pdo->prepare("DELETE FROM schema_migrations WHERE migration = ?")->execute([$name]);
            $results[] = "ROLLED BACK: $name";
            break; // Roll back one migration per `down` call for safety
        }
    }

    return $results;
}

function meta_social_ensure_tables(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    try {
        meta_social_run_migrations($pdo, 'up');
    } catch (Throwable $e) {
        error_log('[meta_social_ensure_tables] ' . $e->getMessage());
    }
}

if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    require_once dirname(__DIR__) . '/db.php';
    $dir = strtolower((string) ($argv[1] ?? 'up'));
    if (!in_array($dir, ['up', 'down'], true)) {
        fwrite(STDERR, "Usage: php migrations/migrate.php [up|down]\n");
        exit(1);
    }
    $pdo = get_db();
    $res = meta_social_run_migrations($pdo, $dir);
    if (empty($res)) {
        echo "Nothing to migrate ($dir).\n";
    } else {
        echo implode("\n", $res) . "\n";
    }
}
