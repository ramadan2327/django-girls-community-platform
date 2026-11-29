<?php
require_once "config.php";
require_once "includes/functions.php";
start_secure_session();
require_login();

// Never let the browser keep a copy of this private page
header("Cache-Control: no-store, no-cache, must-revalidate");

$user_id = (int) $_SESSION["user_id"];

// Load the member's current profile
$stmt = mysqli_prepare(
    $conn,
    "SELECT full_name, email, role, member_type, interests, bio, avatar, created_at FROM users WHERE id = ?"
);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$user   = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

// If the account no longer exists, end the session
if (!$user) {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php");
    exit;
}

$member_types = member_types();
$topics       = topic_list();

$errors      = [];
$saved       = isset($_GET["saved"]);
$full_name   = $user["full_name"];
$member_type = $user["member_type"];
$chosen      = interests_to_array($user["interests"]);
$bio         = $user["bio"] ?? "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // A picture bigger than the server limit makes PHP drop the whole form
    if (empty($_POST) && empty($_FILES) && !empty($_SERVER["CONTENT_LENGTH"])) {
        $errors[] = "The picture is too large. Please choose one under 2 MB.";
    } else {
        $full_name     = format_name($_POST["full_name"] ?? "");
        $member_type   = $_POST["member_type"] ?? "";
        $chosen        = clean_interests($_POST["interests"] ?? []);
        $bio           = trim($_POST["bio"] ?? "");
        $remove_avatar = isset($_POST["remove_avatar"]);

        // 1. Validate on the server (Chapter 8)
        if (!csrf_valid()) {
            $errors[] = "Your session expired. Please try again.";
        }
        if (!valid_name($full_name)) {
            $errors[] = "Please enter your full name (letters and spaces only).";
        }
        if (!array_key_exists($member_type, $member_types)) {
            $errors[] = "Please choose whether you are a learner or a mentor.";
        }
        if (empty($chosen)) {
            $errors[] = "Please choose at least one interest.";
        }
        if (mb_strlen($bio, "UTF-8") > 500) {
            $errors[] = "Your bio must be 500 characters or fewer.";
        }

        // 2. Check and save the new picture, if there is one
        $uploaded_name = null;
        $has_upload    = isset($_FILES["avatar"]) && $_FILES["avatar"]["error"] !== UPLOAD_ERR_NO_FILE;

        if (empty($errors) && $has_upload) {
            $upload = save_avatar($_FILES["avatar"], $user_id);
            if ($upload["ok"]) {
                $uploaded_name = $upload["file"];
            } else {
                $errors[] = $upload["error"];
            }
        }

        // 3. Save everything to the database
        if (empty($errors)) {
            $new_avatar = $user["avatar"];
            if ($uploaded_name !== null) {
                $new_avatar = $uploaded_name;
            } elseif ($remove_avatar) {
                $new_avatar = null;
            }

            $interests_text = implode(",", $chosen);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE users SET full_name = ?, member_type = ?, interests = ?, bio = ?, avatar = ? WHERE id = ?"
            );
            mysqli_stmt_bind_param($stmt, "sssssi", $full_name, $member_type, $interests_text, $bio, $new_avatar, $user_id);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                // Remove the old picture file if it was replaced or removed
                if ($new_avatar !== $user["avatar"]) {
                    delete_avatar($user["avatar"]);
                }

                $_SESSION["full_name"] = $full_name;
                header("Location: profile.php?saved=1");
                exit;
            }

            mysqli_stmt_close($stmt);

            // The save failed, so throw away the file we just stored
            if ($uploaded_name !== null) {
                delete_avatar($uploaded_name);
            }
            $errors[] = "Something went wrong. Please try again.";
        }
    }
}

$type_label = $member_types[$user["member_type"]][0] ?? "Learner";
$saved_tags = interests_to_array($user["interests"]);

$page_title = "My Profile";
require_once "includes/header.php";
?>

<?php if ($saved): ?>
    <div class="auth-card auth-card-xl" style="padding: 14px 20px; margin-bottom: 20px;">
        <div class="alert alert-success" style="margin: 0;">Your profile has been saved.</div>
    </div>
<?php endif; ?>

<section class="profile-hero">
    <?php echo avatar_html($user["full_name"], $user["avatar"]); ?>

    <div class="profile-info">
        <h1><?php echo e($user["full_name"]); ?></h1>
        <p class="profile-meta">
            <span class="badge"><?php echo e($type_label); ?></span>
            <?php if ($user["role"] === "admin"): ?>
                <span class="badge badge-admin">Admin</span>
            <?php endif; ?>
            <span>Member since <?php echo date("j F Y", strtotime($user["created_at"])); ?></span>
        </p>
        <p class="profile-email"><?php echo e($user["email"]); ?></p>

        <?php if (!empty($saved_tags)): ?>
            <ul class="tag-list">
                <?php foreach ($saved_tags as $tag): ?>
                    <li class="tag"><?php echo e($tag); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="tag-empty">No interests chosen yet.</p>
        <?php endif; ?>

        <?php if (!empty($user["bio"])): ?>
            <p class="profile-bio"><?php echo e($user["bio"]); ?></p>
        <?php endif; ?>
    </div>
</section>

<div class="auth-card auth-card-xl">
    <h1>Edit your profile</h1>
    <p class="subtitle">Keep your details up to date so we can personalize your experience.</p>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?php echo e($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" action="profile.php" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>

        <fieldset class="choice-field">
            <legend>Profile picture</legend>
            <div class="upload-box">
                <?php echo avatar_html($user["full_name"], $user["avatar"]); ?>
                <div>
                    <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
                    <p class="field-hint" style="margin: 6px 0 0;">JPG, PNG, WEBP or GIF, up to 2 MB.</p>
                    <?php if (!empty($user["avatar"])): ?>
                        <label class="check-line">
                            <input type="checkbox" name="remove_avatar" value="1"> Remove my current picture
                        </label>
                    <?php endif; ?>
                </div>
            </div>
        </fieldset>

        <div class="form-group">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name" maxlength="100"
                   value="<?php echo e($full_name); ?>" required>
        </div>

        <div class="form-group">
            <label for="email">Email address</label>
            <input type="email" id="email" value="<?php echo e($user["email"]); ?>" disabled>
            <small>Your email is your login, so it can't be changed here.</small>
        </div>

        <fieldset class="choice-field">
            <legend>I am a</legend>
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
            <p class="field-hint">Pick at least one. Your dashboard shows events and resources that match.</p>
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

        <div class="form-group">
            <label for="bio">About you</label>
            <textarea id="bio" name="bio" maxlength="500"><?php echo e($bio); ?></textarea>
            <small>Up to 500 characters. Tell other members a little about yourself.</small>
        </div>

        <button type="submit" class="btn btn-block">Save profile</button>
    </form>
</div>

<section class="panel" style="max-width: 760px; margin: 20px auto 0;">
    <h2>Password and security</h2>
    <p class="muted-text">Change your password regularly, and never share it with anyone.</p>
    <a class="btn btn-sm btn-outline-dark" style="margin: 0;" href="change_password.php">Change my password</a>
</section>

<?php require_once "includes/footer.php"; ?>