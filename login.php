<?php
require_once "config.php";
require_once "includes/functions.php";
start_secure_session();

// Logged-in users don't need the login page
if (is_logged_in()) {
    header("Location: dashboard.php");
    exit;
}

$errors = [];
$email  = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email    = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";

    } elseif (login_locked_seconds() > 0) {
        $errors[] = "Too many failed attempts. Please wait " . login_locked_seconds() . " seconds and try again.";

    } elseif ($email === "" || $password === "") {
        $errors[] = "Please enter your email and password.";

    } else {
        // Look the user up
        $stmt = mysqli_prepare($conn, "SELECT id, full_name, email, password_hash FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user   = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        // Compare the typed password with the stored hash
        if ($user && password_verify($password, $user["password_hash"])) {

            // Fresh session ID at login prevents session fixation
            session_regenerate_id(true);
            clear_failed_logins();

            $_SESSION["user_id"]       = (int) $user["id"];
            $_SESSION["full_name"]     = $user["full_name"];
            $_SESSION["email"]         = $user["email"];
            $_SESSION["last_activity"] = time();

            header("Location: dashboard.php");
            exit;
        }

        // Wrong details: count the failure
        record_failed_login();

        if (login_locked_seconds() > 0) {
            $errors[] = "Too many failed attempts. Please wait " . login_locked_seconds() . " seconds and try again.";
        } else {
            // Same message whether the email or the password was wrong
            $errors[] = "Incorrect email or password.";
        }
    }
}

$page_title = "Login";
require_once "includes/header.php";
?>

<div class="auth-card">
    <h1>Welcome back</h1>
    <p class="subtitle">Log in to access your dashboard.</p>

    <?php if (isset($_GET["registered"])): ?>
        <div class="alert alert-success">Account created successfully. Please log in.</div>
    <?php endif; ?>

    <?php if (isset($_GET["loggedout"])): ?>
        <div class="alert alert-success">You have been logged out safely.</div>
    <?php endif; ?>

    <?php if (isset($_GET["timeout"])): ?>
        <div class="alert alert-info">You were logged out after 30 minutes of inactivity. Please log in again.</div>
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

    <form method="POST" action="login.php">
        <?php echo csrf_field(); ?>

        <div class="form-group">
            <label for="email">Email address</label>
            <input type="email" id="email" name="email" value="<?php echo e($email); ?>" required>
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required>
        </div>

        <button type="submit" class="btn btn-block">Log In</button>
    </form>

    <p class="form-footer">New here? <a href="signup.php">Create an account</a></p>
</div>

<?php require_once "includes/footer.php"; ?>