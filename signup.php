<?php
require_once "config.php";
require_once "includes/functions.php";
start_secure_session();

// Logged-in users don't need the sign-up page
if (is_logged_in()) {
    header("Location: dashboard.php");
    exit;
}

$member_types = member_types();
$topics       = topic_list();

$errors      = [];
$full_name   = "";
$email       = "";
$member_type = "learner";
$chosen      = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name   = format_name($_POST["full_name"] ?? "");
    $email       = strtolower(trim($_POST["email"] ?? ""));
    $password    = $_POST["password"] ?? "";
    $confirm     = $_POST["confirm_password"] ?? "";
    $member_type = $_POST["member_type"] ?? "";
    $chosen      = clean_interests($_POST["interests"] ?? []);

    // 1. Validate on the server (Chapter 8)
    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";
    }
    if (!valid_name($full_name)) {
        $errors[] = "Please enter your full name (letters and spaces only).";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errors[] = "Please enter a valid email address.";
    }
    if (!array_key_exists($member_type, $member_types)) {
        $errors[] = "Please choose whether you are joining as a learner or a mentor.";
    }
    if (empty($chosen)) {
        $errors[] = "Please choose at least one interest.";
    }
    $errors = array_merge($errors, password_problems($password, $confirm));

    // 2. Check that the email is not already registered
    if (empty($errors)) {
        $stmt = mysqli_prepare($conn, "SELECT id FROM users WHERE email = ?");
        mysqli_stmt_bind_param($stmt, "s", $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) > 0) {
            $errors[] = "That email is already registered. Please log in instead.";
        }
        mysqli_stmt_close($stmt);
    }

    // 3. Hash the password and save the new member
    if (empty($errors)) {
        $hash      = password_hash($password, PASSWORD_DEFAULT);
        $interests = implode(",", $chosen);

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO users (full_name, email, password_hash, member_type, interests) VALUES (?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param($stmt, "sssss", $full_name, $email, $hash, $member_type, $interests);

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            header("Location: login.php?registered=1");
            exit;
        }
        $errors[] = "Something went wrong. Please try again.";
        mysqli_stmt_close($stmt);
    }
}

$page_title = "Sign Up";
require_once "includes/header.php";
?>

<div class="auth-card auth-card-wide">
    <h1>Create your account</h1>
    <p class="subtitle">Join <?php echo SITE_NAME; ?> in less than a minute.</p>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?php echo e($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="signup.php">
        <?php echo csrf_field(); ?>

        <div class="form-group">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" maxlength="100"
                   value="<?php echo e($full_name); ?>" required>
        </div>

        <div class="form-group">
            <label for="email">Email address</label>
            <input type="email" id="email" name="email" maxlength="150"
                   value="<?php echo e($email); ?>" required>
        </div>

        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="new-password" required>
            <small>At least 8 characters, with a letter and a number.</small>
        </div>

        <div class="form-group">
            <label for="confirm_password">Confirm password</label>
            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
        </div>

        <fieldset class="choice-field">
            <legend>I am joining as</legend>
            <div class="type-options">
                <?php foreach ($member_types as $value => $info): ?>
                    <label class="type-card">
                        <input type="radio" name="member_type" value="<?php echo e($value); ?>"
                               <?php echo ($member_type === $value) ? "checked" : ""; ?>>
                        <span class="type-body">
                            <strong><?php echo e($info[0]); ?></strong>
                            <small><?php echo e($info[1]); ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <fieldset class="choice-field">
            <legend>Your interests</legend>
            <p class="field-hint">Pick at least one. We use these to personalize your dashboard.</p>
            <div class="chip-list">
                <?php foreach ($topics as $topic): ?>
                    <label class="chip">
                        <input type="checkbox" name="interests[]" value="<?php echo e($topic); ?>"
                               <?php echo in_array($topic, $chosen, true) ? "checked" : ""; ?>>
                        <span><?php echo e($topic); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <button type="submit" class="btn btn-block">Sign Up</button>
    </form>

    <p class="form-footer">Already have an account? <a href="login.php">Log in</a></p>
</div>

<?php require_once "includes/footer.php"; ?>