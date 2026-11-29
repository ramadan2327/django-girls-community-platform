<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/community_functions.php";
start_secure_session();
require_login();

// Never let the browser keep a copy of this private page
header("Cache-Control: no-store, no-cache, must-revalidate");

$user_id = (int) $_SESSION["user_id"];
$errors  = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Passwords are never trimmed or changed. They are used exactly as typed.
    $current = $_POST["current_password"] ?? "";
    $new     = $_POST["new_password"] ?? "";
    $confirm = $_POST["confirm_password"] ?? "";

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";

    } elseif (login_locked_seconds() > 0) {
        $errors[] = "Too many incorrect attempts. Please wait " . login_locked_seconds() . " seconds and try again.";

    } else {
        // 1. Check the current password against the stored hash
        $rows = fetch_rows($conn, "SELECT password_hash FROM users WHERE id = ?", "i", [$user_id]);
        $hash = $rows[0]["password_hash"] ?? "";

        if ($hash === "" || !password_verify($current, $hash)) {
            record_failed_login();

            if (login_locked_seconds() > 0) {
                $errors[] = "Too many incorrect attempts. Please wait " . login_locked_seconds() . " seconds and try again.";
            } else {
                $errors[] = "Your current password is not correct.";
            }

        } else {
            // 2. Check the new password follows the same rules as sign-up
            $errors = password_problems($new, $confirm);

            if (empty($errors) && $new === $current) {
                $errors[] = "Your new password must be different from your current one.";
            }

            // 3. Hash the new password and save it
            if (empty($errors)) {
                $new_hash = password_hash($new, PASSWORD_DEFAULT);
                $result   = execute_statement(
                    $conn,
                    "UPDATE users SET password_hash = ? WHERE id = ?",
                    "si",
                    [$new_hash, $user_id]
                );

                if ($result["ok"]) {
                    // A fresh session ID after a security change
                    session_regenerate_id(true);
                    clear_failed_logins();
                    header("Location: change_password.php?done=1");
                    exit;
                }
                $errors[] = "Something went wrong. Please try again.";
            }
        }
    }
}

$changed = isset($_GET["done"]);

$page_title = "Change Password";
$nav_active = "profile.php";
require_once "includes/header.php";
?>

<a class="back-link" href="profile.php">&larr; Back to my profile</a>

<div class="auth-card auth-card-wide">
    <h1>Change your password</h1>
    <p class="subtitle">Enter your current password, then choose a new one.</p>

    <?php if ($changed): ?>
        <div class="alert alert-success">Your password has been changed. Use the new one next time you log in.</div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?php echo e($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="change_password.php">
        <?php echo csrf_field(); ?>

        <div class="form-group">
            <label for="current_password">Current password</label>
            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
        </div>

        <div class="form-group">
            <label for="new_password">New password</label>
            <input type="password" id="new_password" name="new_password" autocomplete="new-password" required>
            <small>At least 8 characters, with a letter and a number.</small>
        </div>

        <div class="form-group">
            <label for="confirm_password">Confirm new password</label>
            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
        </div>

        <button type="submit" class="btn btn-block">Change password</button>
    </form>
</div>

<?php require_once "includes/footer.php"; ?>