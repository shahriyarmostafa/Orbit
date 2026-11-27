<?php
/**
 * Database Configuration & Connection Helper
 */

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'orbit_db');
define('DB_USER', 'root');
define('DB_PASS', ''); // Default XAMPP password is empty

// App configuration
define('APP_NAME', 'Orbit');
define('BASE_URL', 'http://localhost/Orbit'); // Adjust based on your XAMPP path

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

