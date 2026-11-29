<?php
// SAMPLE SETTINGS. Copy this file, rename the copy to config.php, and fill in your own details.
// Never upload config.php to GitHub, because it holds your real database password.

// Site-wide constants (Chapter 2: constants)
define("SITE_NAME", "Django Girls");
define("BASE_URL", "/auth-system");   // the folder name in the web address, or "" if the site is at the root
define("SESSION_TIMEOUT", 1800);    // log out after 30 minutes of inactivity
define("MAX_LOGIN_ATTEMPTS", 5);    // failed logins allowed before a short lock
define("LOCKOUT_SECONDS", 60);
define("DEBUG_MODE", true);         // set to false on the live website

date_default_timezone_set("Africa/Freetown");

// While building, show errors on screen. On a live site, keep them in the log instead.
error_reporting(E_ALL);
if (DEBUG_MODE) {
    ini_set("display_errors", "1");
} else {
    ini_set("display_errors", "0");
    ini_set("log_errors", "1");
}

// Security headers sent with every page
if (!headers_sent()) {
    header("X-Frame-Options: SAMEORIGIN");
    header("X-Content-Type-Options: nosniff");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
}

// Stop a request that sends lists where we only expect text
function bad_request() {
    http_response_code(400);
    exit("Bad request.");
}

foreach ($_GET as $value) {
    if (!is_string($value)) {
        bad_request();
    }
}

foreach ($_POST as $key => $value) {
    if (is_string($value)) {
        continue;
    }
    // The only list we expect is the interests checkboxes
    if ($key === "interests" && is_array($value) && count($value) <= 20
        && count(array_filter($value, "is_string")) === count($value)) {
        continue;
    }
    bad_request();
}

// Database settings. These are the XAMPP defaults; change them to match your own server.
$host     = "localhost";
$username = "root";
$password = "";
$database = "auth_system";

// Let us handle connection errors ourselves instead of showing them to visitors
mysqli_report(MYSQLI_REPORT_OFF);

$conn = mysqli_connect($host, $username, $password, $database);

if (!$conn) {
    error_log("Database connection failed: " . mysqli_connect_error());
    die("Sorry, we could not connect to the database. Please try again later.");
}

mysqli_set_charset($conn, "utf8mb4");
?>