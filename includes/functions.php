<?php
// Reusable helper functions (Chapter 4: user-defined functions)

// Start the session with safer settings (Chapter 5: sessions)
function start_secure_session() {
    if (session_status() === PHP_SESSION_NONE) {
        ini_set("session.use_strict_mode", 1);
        ini_set("session.use_only_cookies", 1);
        session_set_cookie_params([
            "lifetime" => 0,
            "path"     => "/",
            "httponly" => true,
            "samesite" => "Lax"
        ]);
        session_start();
    }
}

// Make text safe to print inside HTML
function e($text) {
    return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8");
}

function is_logged_in() {
    return isset($_SESSION["user_id"]);
}

// Protect a page: must be logged in, and not idle for too long
function require_login() {
    if (!is_logged_in()) {
        header("Location: login.php");
        exit;
    }

    if (isset($_SESSION["last_activity"]) && (time() - $_SESSION["last_activity"]) > SESSION_TIMEOUT) {
        $_SESSION = [];
        session_destroy();
        header("Location: login.php?timeout=1");
        exit;
    }

    $_SESSION["last_activity"] = time();
}

// Greeting that depends on the hour of the day
function get_greeting($hour) {
    if ($hour < 12) {
        return "Good morning";
    } elseif ($hour < 17) {
        return "Good afternoon";
    }
    return "Good evening";
}

// "mary kamara" or "MARY KAMARA" becomes "Mary Kamara"
function format_name($name) {
    return mb_convert_case(trim($name), MB_CASE_TITLE, "UTF-8");
}

function first_name($full_name) {
    $parts = explode(" ", trim($full_name));
    return $parts[0];
}

function valid_name($name) {
    return strlen($name) >= 2
        && strlen($name) <= 100
        && preg_match("/^[\p{L}][\p{L} .'-]*$/u", $name);
}

// Returns a list of problems with the chosen password (empty list = fine)
function password_problems($password, $confirm) {
    $problems = [];

    if (strlen($password) < 8) {
        $problems[] = "Your password must be at least 8 characters long.";
    }
    if (strlen($password) > 72) {
        $problems[] = "Your password must be 72 characters or fewer.";
    }
    if (!preg_match("/[A-Za-z]/", $password) || !preg_match("/[0-9]/", $password)) {
        $problems[] = "Your password must contain at least one letter and one number.";
    }
    if ($password !== $confirm) {
        $problems[] = "The two passwords do not match.";
    }
    return $problems;
}

// CSRF protection: a secret token that proves a form came from our own site
function csrf_token() {
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf_token"];
}

function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function csrf_valid() {
    return isset($_POST["csrf_token"], $_SESSION["csrf_token"])
        && hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"]);
}

// Slow down password guessing
function login_locked_seconds() {
    if (!empty($_SESSION["lock_until"]) && $_SESSION["lock_until"] > time()) {
        return $_SESSION["lock_until"] - time();
    }
    return 0;
}

function record_failed_login() {
    $_SESSION["failed_logins"] = ($_SESSION["failed_logins"] ?? 0) + 1;

    if ($_SESSION["failed_logins"] >= MAX_LOGIN_ATTEMPTS) {
        $_SESSION["lock_until"]    = time() + LOCKOUT_SECONDS;
        $_SESSION["failed_logins"] = 0;
    }
}

function clear_failed_logins() {
    unset($_SESSION["failed_logins"], $_SESSION["lock_until"]);
}

// ---------------------------------------------------------------
// Members, interests and profile pictures
// ---------------------------------------------------------------

// The topics members can be interested in (events and resources use the same list)
function topic_list() {
    return ["Python", "Django", "Web Development", "Databases", "Design", "Career"];
}

// The two kinds of member: value => [title, description]
function member_types() {
    return [
        "learner" => ["Learner", "I am new and want to learn."],
        "mentor"  => ["Mentor", "I have experience and want to guide others."]
    ];
}

// Keep only interests that really exist in our topic list
function clean_interests($chosen) {
    if (!is_array($chosen)) {
        return [];
    }
    $chosen = array_filter($chosen, "is_string");
    return array_values(array_intersect(topic_list(), $chosen));
}

// "Python,Design" (stored in the database) becomes ["Python", "Design"]
function interests_to_array($text) {
    if ($text === null || trim($text) === "") {
        return [];
    }
    return array_values(array_intersect(topic_list(), explode(",", $text)));
}

// Folder where profile pictures are saved
function avatar_dir() {
    return __DIR__ . "/../uploads/avatars/";
}

function avatar_url($file) {
    return BASE_URL . "/uploads/avatars/" . rawurlencode(basename($file));
}

// Shows the member's picture, or a circle with their first letter if they have none
function avatar_html($name, $avatar, $size_class = "") {
    $class = trim("avatar " . $size_class);

    if (!empty($avatar) && file_exists(avatar_dir() . basename($avatar))) {
        return '<img src="' . e(avatar_url($avatar)) . '" alt="' . e($name) . '" class="' . $class . '">';
    }

    $initial = mb_strtoupper(mb_substr(trim($name), 0, 1, "UTF-8"), "UTF-8");
    return '<span class="' . $class . ' avatar-initial" aria-label="' . e($name) . '">' . e($initial) . '</span>';
}

// Check and save an uploaded picture. Returns ["ok" => true, "file" => name] or ["ok" => false, "error" => message]
function save_avatar($file, $user_id) {
    $too_big = ["ok" => false, "error" => "The picture is too large. Please choose one under 2 MB."];

    if ($file["error"] === UPLOAD_ERR_INI_SIZE || $file["error"] === UPLOAD_ERR_FORM_SIZE) {
        return $too_big;
    }
    if ($file["error"] !== UPLOAD_ERR_OK || !is_uploaded_file($file["tmp_name"])) {
        return ["ok" => false, "error" => "The picture could not be uploaded. Please try again."];
    }
    if ($file["size"] > 2 * 1024 * 1024) {
        return $too_big;
    }

    // Check the real file type from its contents, not from its name
    $finfo   = new finfo(FILEINFO_MIME_TYPE);
    $mime    = $finfo->file($file["tmp_name"]);
    $allowed = [
        "image/jpeg" => "jpg",
        "image/png"  => "png",
        "image/webp" => "webp",
        "image/gif"  => "gif"
    ];

    if (!isset($allowed[$mime]) || @getimagesize($file["tmp_name"]) === false) {
        return ["ok" => false, "error" => "Please upload a JPG, PNG, WEBP or GIF picture."];
    }

    $dir = avatar_dir();
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    // We choose the file name ourselves, so a visitor can never pick a dangerous one
    $name = "user" . (int) $user_id . "_" . bin2hex(random_bytes(6)) . "." . $allowed[$mime];

    if (!move_uploaded_file($file["tmp_name"], $dir . $name)) {
        return ["ok" => false, "error" => "The picture could not be saved. Please try again."];
    }

    return ["ok" => true, "file" => $name];
}

// Remove an old picture from the folder
function delete_avatar($file) {
    if (!empty($file)) {
        $path = avatar_dir() . basename($file);
        if (is_file($path)) {
            unlink($path);
        }
    }
}
?>