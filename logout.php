<?php
require_once "config.php";
require_once "includes/functions.php";
start_secure_session();

// 1. Empty all session data
$_SESSION = [];

// 2. Delete the session cookie from the browser
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        "",
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// 3. Destroy the session on the server
session_destroy();

// 4. Back to the login page with a confirmation message
header("Location: login.php?loggedout=1");
exit;
?>