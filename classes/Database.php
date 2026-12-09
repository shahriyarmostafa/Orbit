<?php
/**
 * Database Singleton Class using PDO
 */

require_once __DIR__ . '/../config/config.php';

class Database {
    private static ?PDO $instance = null;

    private function __construct() {}
    private function __clone() {}

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            if (defined('DB_SSL') && DB_SSL) {
                $caPath = (defined('DB_SSL_CA') && DB_SSL_CA !== '')
                    ? DB_SSL_CA
                    : '/etc/ssl/certs/ca-certificates.crt';
                if (file_exists($caPath)) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
                }
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            }

            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                error_log('Orbit DB connection failed: ' . $e->getMessage());
                $host = $_SERVER['HTTP_HOST'] ?? '';
                $isLocal = $host === '' || str_starts_with($host, 'localhost') || str_starts_with($host, '127.0.0.1');
                if ($isLocal) {
                    die("Database connection failed: " . htmlspecialchars($e->getMessage()));
                }
                die("Database connection failed. Please try again later.");
            }
        }

        return self::$instance;
    }
}

