<?php
/**
 * Crystal Ballpark — Database Connection Manager
 * Automatically loads shared scovell.xyz DB credentials from ../api/db-config.php when present.
 * Optional standalone/local overrides can be placed in config.local.php (gitignored).
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

date_default_timezone_set('Pacific/Auckland');

require_once __DIR__ . '/session_init.php';

$sharedDbConfig = dirname(__DIR__) . '/api/db-config.php';
if (is_file($sharedDbConfig)) {
    require_once $sharedDbConfig;
}

$localDbConfig = __DIR__ . '/config.local.php';
if (is_file($localDbConfig)) {
    require_once $localDbConfig;
}

$servername = defined('DB_HOST') ? DB_HOST : 'localhost';
$username   = defined('DB_USER') ? DB_USER : '';
$password   = defined('DB_PASS') ? DB_PASS : '';
$dbname     = defined('DB_NAME') ? DB_NAME : 'scovell';

$conn = @new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    error_log("Crystal Ballpark DB Connection Failed: " . $conn->connect_error);
    die("Database connection failed. Please try again later.");
}

$conn->set_charset("utf8mb4");
