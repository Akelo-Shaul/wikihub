<?php
/**
 * WikiHub Relay — Logout
 * Destroys the admin session and redirects to the login page.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$_SESSION = [];
session_destroy();
header('Location: admin-login.php');
exit;
