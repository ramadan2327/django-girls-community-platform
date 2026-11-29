<?php
require_once __DIR__ . "/../config.php";
require_once __DIR__ . "/functions.php";
start_secure_session();

if (!isset($page_title)) {
    $page_title = "Welcome";
}

// Stylesheets to load, in order (Chapter 4: loops). brand.css goes last so it wins.
$stylesheets = [
    "style.css", "app.css", "events.css", "resources.css",
    "community.css", "dashboard.css", "admin.css", "polish.css", "brand.css"
];

// Menu links stored in associative arrays (Chapter 3): label => file
if (is_logged_in()) {
    $nav_links = [
        "Home"      => "index.php",
        "Dashboard" => "dashboard.php",
        "Events"    => "events.php",
        "Resources" => "resources.php",
        "Community" => "forum.php",
        "Profile"   => "profile.php"
    ];

    // Admins get one extra link
    $stmt = mysqli_prepare($conn, "SELECT role FROM users WHERE id = ?");
    $header_user_id = (int) $_SESSION["user_id"];
    mysqli_stmt_bind_param($stmt, "i", $header_user_id);
    mysqli_stmt_execute($stmt);
    $header_user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($header_user && $header_user["role"] === "admin") {
        $nav_links["Admin"] = "admin.php";
    }
    $nav_links["Logout"] = "logout.php";
} else {
    $nav_links = ["Home" => "index.php", "Sign Up" => "signup.php", "Login" => "login.php"];
}

// Look for the logo in several formats
$logo_file = "";
foreach (["png", "jpg", "jpeg", "svg", "webp"] as $ext) {
    if (file_exists(__DIR__ . "/../images/logo." . $ext)) {
        $logo_file = "images/logo." . $ext;
        break;
    }
}

// A page can set $nav_active to highlight a different menu item than its own file
$active_file = $nav_active ?? basename($_SERVER["PHP_SELF"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?php echo SITE_NAME; ?> community platform: events, learning resources, a discussion board and mentorship.">
    <title><?php echo e($page_title); ?> | <?php echo SITE_NAME; ?></title>
    <?php foreach ($stylesheets as $sheet): ?>
        <link rel="stylesheet" href="<?php echo BASE_URL; ?>/css/<?php echo $sheet; ?>">
    <?php endforeach; ?>
</head>
<body>

<a class="skip-link" href="#main">Skip to main content</a>

<header class="site-header">
    <a class="logo-area" href="<?php echo BASE_URL; ?>/index.php">
        <?php if ($logo_file !== ""): ?>
            <img src="<?php echo BASE_URL . "/" . $logo_file; ?>" alt="<?php echo SITE_NAME; ?> logo" class="logo">
        <?php else: ?>
            <span class="logo-text"><?php echo SITE_NAME; ?></span>
        <?php endif; ?>
    </a>

    <nav class="main-nav" aria-label="Main menu">
        <?php foreach ($nav_links as $label => $file): ?>
            <a href="<?php echo BASE_URL . "/" . $file; ?>"
               class="<?php echo ($active_file === $file) ? "active" : ""; ?>"><?php echo $label; ?></a>
        <?php endforeach; ?>
    </nav>
</header>

<main class="content" id="main">