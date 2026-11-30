<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dir = dirname(DB_PATH);
    if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
        throw new RuntimeException('Database directory is not writable.');
    }
    $conn = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT            => 5,
    ]);
    $conn->exec('PRAGMA busy_timeout = 5000');
    $conn->exec('PRAGMA foreign_keys = ON');
    $conn->exec('PRAGMA journal_mode = WAL');
    ensure_schema($conn);
    return $pdo = $conn;
}

/**
 * İşi yazma kilidi altında çalıştırır. Kilit baştan alındığı için
 * "önce oku, sonra yaz" yarışları oluşmaz.
 */
function tx(PDO $pdo, callable $work): mixed
{
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $result = $work($pdo);
        $pdo->exec('COMMIT');
        return $result;
    } catch (Throwable $ex) {
        try {
            $pdo->exec('ROLLBACK');
        } catch (PDOException $rollbackError) {
            error_log('Rollback failed: ' . $rollbackError->getMessage());
        }
        throw $ex;
    }
}

/** Uygulama saatine (Europe/Istanbul) göre zaman damgası. */
function now_sql(): string
{
    return date('Y-m-d H:i:s');
}
