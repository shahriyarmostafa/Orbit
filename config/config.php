<?php
/**
 * Database Configuration & Connection Helper
 */

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'orbit_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : ''); // Default XAMPP password is empty
define('DB_SSL', filter_var(getenv('DB_SSL') ?: 'false', FILTER_VALIDATE_BOOLEAN));
define('DB_SSL_CA', getenv('DB_SSL_CA') ?: '');

// App configuration
define('APP_NAME', 'Orbit');

$envBaseUrl = getenv('BASE_URL');
if ($envBaseUrl !== false && $envBaseUrl !== '') {
    $resolvedBaseUrl = rtrim($envBaseUrl, '/');
} elseif (!empty($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] !== 'localhost' && $_SERVER['HTTP_HOST'] !== '127.0.0.1') {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $resolvedBaseUrl = ($isHttps ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'];
} else {
    $resolvedBaseUrl = 'http://localhost/Orbit'; // Adjust based on your XAMPP path
}
define('BASE_URL', $resolvedBaseUrl);

// Google OAuth 2.0 Credentials
// Obtain these from https://console.cloud.google.com/apis/credentials
if (file_exists(__DIR__ . '/secrets.php')) {
    require_once __DIR__ . '/secrets.php';
}
if (!defined('GOOGLE_CLIENT_ID')) {
    define('GOOGLE_CLIENT_ID', getenv('GOOGLE_CLIENT_ID') ?: 'YOUR_GOOGLE_CLIENT_ID');
}
if (!defined('GOOGLE_CLIENT_SECRET')) {
    define('GOOGLE_CLIENT_SECRET', getenv('GOOGLE_CLIENT_SECRET') ?: 'YOUR_GOOGLE_CLIENT_SECRET');
}
define('GOOGLE_REDIRECT_URI', BASE_URL . '/google_callback.php');

