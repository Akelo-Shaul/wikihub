<?php
/**
 * WikiHub Relay — Database Configuration Template
 *
 * Copy this file to db-config.php and fill in your MySQL credentials.
 * db-config.php is created automatically by relay-setup.php on first deploy.
 *
 * NEVER commit db-config.php — it is listed in .gitignore.
 * NEVER include db-config.php in deploy-relay.zip.
 */

define('DB_DSN',  'mysql:host=localhost;dbname=YOUR_DB_NAME;charset=utf8mb4');
define('DB_USER', 'YOUR_DB_USERNAME');
define('DB_PASS', 'YOUR_DB_PASSWORD');

function dbConnect(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
