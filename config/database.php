<?php
/**
 * Database Configuration (PDO MySQL)
 * Works locally on XAMPP and automatically reads Railway / cloud MySQL environment variables.
 */

$envHost = getenv('DB_HOST') ?: getenv('MYSQLHOST');
$envPort = getenv('DB_PORT') ?: getenv('MYSQLPORT');
$envName = getenv('DB_NAME') ?: getenv('MYSQLDATABASE');
$envUser = getenv('DB_USER') ?: getenv('MYSQLUSER');
$envPass = getenv('DB_PASS');
if ($envPass === false) {
    $envPass = getenv('MYSQLPASSWORD');
}

define('DB_HOST', $envHost ?: '127.0.0.1');
define('DB_PORT', $envPort ?: '3306');
define('DB_NAME', $envName ?: 'ewallet_db');
define('DB_USER', $envUser ?: 'root');
define('DB_PASS', $envPass !== false ? $envPass : '');

function bootstrapEwalletTables(PDO $pdo): void
{
    $sqlPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database.sql';
    if (!is_file($sqlPath)) {
        return;
    }

    $rawSql = file_get_contents($sqlPath);
    if ($rawSql === false) {
        return;
    }

    // Strip CREATE DATABASE and USE statements so schema imports cleanly into pre-provisioned cloud DBs (e.g. Railway)
    $filteredSql = preg_replace('/^\s*(CREATE\s+DATABASE|USE\s+).*?;\s*$/im', '', $rawSql);
    $pdo->exec($filteredSql);
}

function getDbConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

        // Auto-create tables and seed data on first run if database is empty (e.g. fresh Railway MySQL)
        $hasUsersTable = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
        if (!$hasUsersTable) {
            $multiOpts = $options;
            $multiOpts[PDO::ATTR_EMULATE_PREPARES] = true;
            $bootPdo = new PDO($dsn, DB_USER, DB_PASS, $multiOpts);
            bootstrapEwalletTables($bootPdo);
        }

        return $pdo;
    } catch (PDOException $e) {
        // Local XAMPP auto-create database fallback if ewallet_db doesn't exist yet
        if (str_contains($e->getMessage(), 'Unknown database') || (int) $e->getCode() === 1049) {
            $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', DB_HOST, DB_PORT);
            $multiOpts = $options;
            $multiOpts[PDO::ATTR_EMULATE_PREPARES] = true;
            $bootstrapPdo = new PDO($serverDsn, DB_USER, DB_PASS, $multiOpts);
            $sqlPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database.sql';
            if (is_file($sqlPath)) {
                $bootstrapPdo->exec(file_get_contents($sqlPath));
                $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME);
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                return $pdo;
            }
        }
        error_log('Database connection error: ' . $e->getMessage());
        die('Unable to connect to the E-Wallet database. Please verify MySQL environment settings.');
    }
}
