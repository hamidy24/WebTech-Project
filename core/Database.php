<?php
declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Shared PDO_MYSQL database connection manager with transaction helpers.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connect(?array $config = null): PDO
    {
        return self::pdo($config);
    }

    public static function pdo(?array $config = null): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $cfg = $config ?? require dirname(__DIR__) . '/config/database.php';
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $cfg['host'],
            $cfg['port'],
            $cfg['database'],
            $cfg['charset'] ?? 'utf8mb4'
        );

        self::$pdo = new PDO(
            $dsn,
            (string) $cfg['username'],
            (string) $cfg['password'],
            $cfg['options'] ?? [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );

        return self::$pdo;
    }

    /**
     * Executes a callback inside an atomic MySQL transaction.
     * Automatically rolls back if an exception is thrown.
     */
    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $startedHere = !$pdo->inTransaction();
        if ($startedHere) {
            $pdo->beginTransaction();
        }
        try {
            $result = $fn($pdo);
            if ($startedHere && $pdo->inTransaction()) {
                $pdo->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($startedHere && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
