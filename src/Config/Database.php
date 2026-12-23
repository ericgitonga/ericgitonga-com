<?php
declare(strict_types=1);

namespace EricGitonga\Config;

use PDO;
use PDOException;

final class Database
{
    private static ?PDO $pdo = null;

    public static function getPdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }

        $driver = strtolower(AppConfig::env('DB_DRIVER', ''));
        // In preview and testing, use isolated SQLite (just like for Busherian Biasharas)
        if (AppConfig::isPreview() || AppConfig::isTesting()) {
            $driver = 'sqlite';
        } elseif ($driver === '') {
            $driver = AppConfig::env('DB_NAME') ? 'mysql' : 'sqlite';
        }

        if ($driver === 'mysql') {
            try {
                $host = AppConfig::env('DB_HOST', 'localhost');
                $port = AppConfig::env('DB_PORT', '3306');
                $name = AppConfig::env('DB_NAME', 'egimba_main');
                $user = AppConfig::env('DB_USER', 'egimba_mainuser');
                $pass = AppConfig::env('DB_PASS', '');

                $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
                self::$pdo = $pdo;
                self::initSchema($pdo, 'mysql');
                return self::$pdo;
            } catch (PDOException $e) {
                if (!AppConfig::isProduction()) {
                    error_log("MySQL connection failed, falling back to SQLite: " . $e->getMessage());
                } else {
                    throw $e;
                }
            }
        }

        // Isolated SQLite database
        $sqlitePath = AppConfig::env('DB_SQLITE_PATH');
        if (!$sqlitePath) {
            $sqlitePath = AppConfig::storageDir('database.sqlite');
        }
        $dir = dirname($sqlitePath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $pdo = new PDO("sqlite:{$sqlitePath}", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        self::$pdo = $pdo;
        self::initSchema($pdo, 'sqlite');
        return self::$pdo;
    }

    public static function setPdo(?PDO $pdo): void
    {
        self::$pdo = $pdo;
    }

    private static function initSchema(PDO $pdo, string $driver): void
    {
        if ($driver === 'mysql') {
            $pdo->exec("CREATE TABLE IF NOT EXISTS used_signatures (
                sig VARCHAR(64) PRIMARY KEY,
                created_at INT UNSIGNED NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $pdo->exec("CREATE TABLE IF NOT EXISTS spam_rate_limits (
                ip_hash VARCHAR(64) NOT NULL,
                window_hour INT UNSIGNED NOT NULL,
                count INT UNSIGNED NOT NULL,
                PRIMARY KEY (ip_hash, window_hour)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mpesa_codes (
                code_hash VARCHAR(64) PRIMARY KEY,
                code_preview VARCHAR(32) NOT NULL,
                customer_email VARCHAR(191) NOT NULL,
                amount INT UNSIGNED NOT NULL,
                order_id VARCHAR(32) NULL,
                created_at INT UNSIGNED NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
                order_id VARCHAR(32) PRIMARY KEY,
                customer_name VARCHAR(191) NOT NULL,
                customer_email VARCHAR(191) NOT NULL,
                customer_phone VARCHAR(64) NOT NULL,
                mpesa_code_preview VARCHAR(32) NOT NULL,
                amount INT UNSIGNED NOT NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'pending_verification',
                notification_status VARCHAR(32) NOT NULL DEFAULT 'pending',
                delivery_address TEXT NOT NULL,
                items_json TEXT NOT NULL,
                created_at INT UNSIGNED NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            self::ensureColumn($pdo, 'mysql', 'mpesa_codes', 'order_id', 'VARCHAR(32) NULL');
            self::ensureColumn($pdo, 'mysql', 'orders', 'notification_status', "VARCHAR(32) NOT NULL DEFAULT 'pending'");

            $pdo->exec("CREATE TABLE IF NOT EXISTS blog_subscribers (
                email_hash VARCHAR(64) PRIMARY KEY,
                email VARCHAR(191) NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                source VARCHAR(48) NOT NULL DEFAULT 'web',
                confirm_token_hash VARCHAR(64) NULL,
                confirm_expires_at INT UNSIGNED NULL,
                unsub_token VARCHAR(64) NOT NULL,
                consent_notice_version VARCHAR(48) NOT NULL DEFAULT '2026-12-22',
                subscribed_at INT UNSIGNED NOT NULL,
                confirmed_at INT UNSIGNED NULL,
                unsubscribed_at INT UNSIGNED NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $pdo->exec("CREATE TABLE IF NOT EXISTS blog_dispatch_log (
                slug VARCHAR(191) PRIMARY KEY,
                recipient_count INT UNSIGNED NOT NULL,
                sent_count INT UNSIGNED NOT NULL,
                failed_count INT UNSIGNED NOT NULL,
                dispatched_at INT UNSIGNED NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $pdo->exec("CREATE TABLE IF NOT EXISTS blog_commenters (
                email_hash VARCHAR(64) PRIMARY KEY,
                email VARCHAR(191) NOT NULL,
                display_name VARCHAR(80) NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                approved_at INT UNSIGNED NULL,
                revoked_at INT UNSIGNED NULL,
                updated_at INT UNSIGNED NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $pdo->exec("CREATE TABLE IF NOT EXISTS blog_comments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                slug VARCHAR(191) NOT NULL,
                parent_id INT UNSIGNED NULL,
                author_name VARCHAR(80) NOT NULL,
                email_hash VARCHAR(64) NOT NULL,
                author_email VARCHAR(191) NOT NULL,
                is_author TINYINT(1) NOT NULL DEFAULT 0,
                body_text TEXT NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                consent_notice_version VARCHAR(48) NOT NULL DEFAULT '2026-12-23',
                created_at INT UNSIGNED NOT NULL,
                moderated_at INT UNSIGNED NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            self::ensureIndex($pdo, 'mysql', 'blog_comments', 'idx_blog_comments_slug_status', '(slug, status, created_at)');
            self::ensureIndex($pdo, 'mysql', 'blog_comments', 'idx_blog_comments_email_hash', '(email_hash)');
        } else {
            $pdo->exec("CREATE TABLE IF NOT EXISTS used_signatures (
                sig TEXT PRIMARY KEY,
                created_at INTEGER NOT NULL
            )");

            $pdo->exec("CREATE TABLE IF NOT EXISTS spam_rate_limits (
                ip_hash TEXT NOT NULL,
                window_hour INTEGER NOT NULL,
                count INTEGER NOT NULL,
                PRIMARY KEY (ip_hash, window_hour)
            )");

            $pdo->exec("CREATE TABLE IF NOT EXISTS mpesa_codes (
                code_hash TEXT PRIMARY KEY,
                code_preview TEXT NOT NULL,
                customer_email TEXT NOT NULL,
                amount INTEGER NOT NULL,
                order_id TEXT NULL,
                created_at INTEGER NOT NULL
            )");

            $pdo->exec("CREATE TABLE IF NOT EXISTS orders (
                order_id TEXT PRIMARY KEY,
                customer_name TEXT NOT NULL,
                customer_email TEXT NOT NULL,
                customer_phone TEXT NOT NULL,
                mpesa_code_preview TEXT NOT NULL,
                amount INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending_verification',
                notification_status TEXT NOT NULL DEFAULT 'pending',
                delivery_address TEXT NOT NULL,
                items_json TEXT NOT NULL,
                created_at INTEGER NOT NULL
            )");

            self::ensureColumn($pdo, 'sqlite', 'mpesa_codes', 'order_id', 'TEXT NULL');
            self::ensureColumn($pdo, 'sqlite', 'orders', 'notification_status', "TEXT NOT NULL DEFAULT 'pending'");

            $pdo->exec("CREATE TABLE IF NOT EXISTS blog_subscribers (
                email_hash TEXT PRIMARY KEY,
                email TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                source TEXT NOT NULL DEFAULT 'web',
                confirm_token_hash TEXT NULL,
                confirm_expires_at INTEGER NULL,
                unsub_token TEXT NOT NULL,
                consent_notice_version TEXT NOT NULL DEFAULT '2026-12-22',
                subscribed_at INTEGER NOT NULL,
                confirmed_at INTEGER NULL,
                unsubscribed_at INTEGER NULL
            )");

            $pdo->exec("CREATE TABLE IF NOT EXISTS blog_dispatch_log (
                slug TEXT PRIMARY KEY,
                recipient_count INTEGER NOT NULL,
                sent_count INTEGER NOT NULL,
                failed_count INTEGER NOT NULL,
                dispatched_at INTEGER NOT NULL
            )");

            $pdo->exec("CREATE TABLE IF NOT EXISTS blog_commenters (
                email_hash TEXT PRIMARY KEY,
                email TEXT NOT NULL,
                display_name TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                approved_at INTEGER NULL,
                revoked_at INTEGER NULL,
                updated_at INTEGER NOT NULL
            )");

            $pdo->exec("CREATE TABLE IF NOT EXISTS blog_comments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL,
                parent_id INTEGER NULL,
                author_name TEXT NOT NULL,
                email_hash TEXT NOT NULL,
                author_email TEXT NOT NULL,
                is_author INTEGER NOT NULL DEFAULT 0,
                body_text TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'pending',
                consent_notice_version TEXT NOT NULL DEFAULT '2026-12-23',
                created_at INTEGER NOT NULL,
                moderated_at INTEGER NULL
            )");

            self::ensureIndex($pdo, 'sqlite', 'blog_comments', 'idx_blog_comments_slug_status', '(slug, status, created_at)');
            self::ensureIndex($pdo, 'sqlite', 'blog_comments', 'idx_blog_comments_email_hash', '(email_hash)');
        }
    }

    private static function ensureIndex(PDO $pdo, string $driver, string $table, string $indexName, string $columnsSql): void
    {
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?"
            );
            $stmt->execute([$table, $indexName]);
            if ((int)$stmt->fetchColumn() === 0) {
                $pdo->exec("CREATE INDEX `{$indexName}` ON `{$table}` {$columnsSql}");
            }
            return;
        }

        $pdo->exec("CREATE INDEX IF NOT EXISTS {$indexName} ON {$table} {$columnsSql}");
    }

    private static function ensureColumn(PDO $pdo, string $driver, string $table, string $column, string $definition): void
    {
        if ($driver === 'mysql') {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
            );
            $stmt->execute([$table, $column]);
            if ((int)$stmt->fetchColumn() === 0) {
                $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
            }
            return;
        }

        $cols = $pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array($column, $cols, true)) {
            $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
        }
    }

    /**
     * Expire short-lived anti-spam records and abandoned pending blog signups (#59, #64, H04).
     * - used_signatures older than 24h
     * - spam_rate_limits `_15m` buckets older than 24h (window_hour stores floor(ts/900))
     * - spam_rate_limits hourly buckets older than 48h (window_hour stores floor(ts/3600))
     * - blog_subscribers still `pending` more than 7 days past confirm token expiry
     * - blog_comments still `pending` or `rejected` older than 30 days (approved comments & revoked commenters retained)
     *
     * @return array{used_signatures: int, rate_15m: int, rate_hourly: int, abandoned_subscribers: int, expired_comments: int}
     */
    public static function pruneExpiredOperationalRecords(?PDO $pdo = null, int $now = 0): array
    {
        $db = $pdo ?? self::getPdo();
        $ts = $now > 0 ? $now : time();

        $sigCutoff = $ts - 86400;
        $sigStmt = $db->prepare("DELETE FROM used_signatures WHERE created_at < ?");
        $sigStmt->execute([$sigCutoff]);

        $cut15m = (int)floor(($ts - 86400) / 900);
        $r15Stmt = $db->prepare("DELETE FROM spam_rate_limits WHERE ip_hash LIKE '%_15m' AND window_hour < ?");
        $r15Stmt->execute([$cut15m]);

        $cutHour = (int)floor(($ts - 172800) / 3600);
        $rhStmt = $db->prepare("DELETE FROM spam_rate_limits WHERE ip_hash NOT LIKE '%_15m' AND window_hour < ?");
        $rhStmt->execute([$cutHour]);

        $subCutoff = $ts - 604800; // 7 days after confirm token expiry
        $subStmt = $db->prepare("DELETE FROM blog_subscribers WHERE status = 'pending' AND confirm_expires_at IS NOT NULL AND confirm_expires_at < ?");
        $subStmt->execute([$subCutoff]);

        $commentCutoff = $ts - 2592000; // 30 days
        $cmtStmt = $db->prepare("DELETE FROM blog_comments WHERE status IN ('pending', 'rejected') AND created_at < ?");
        $cmtStmt->execute([$commentCutoff]);

        return [
            'used_signatures' => $sigStmt->rowCount(),
            'rate_15m' => $r15Stmt->rowCount(),
            'rate_hourly' => $rhStmt->rowCount(),
            'abandoned_subscribers' => $subStmt->rowCount(),
            'expired_comments' => $cmtStmt->rowCount(),
        ];
    }
}
