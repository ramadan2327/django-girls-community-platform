<?php
require_once __DIR__ . "/config.php";
require_once __DIR__ . "/includes/functions.php";
start_secure_session();

http_response_code(404);

$page_title = "Page not found";
require_once __DIR__ . "/includes/header.php";
?>

<div class="not-found">
    <p class="not-found-code">404</p>
    <h1>We could not find that page</h1>
    <p>The page may have moved, or the address may have a typing mistake.</p>

    <a class="btn" href="<?php echo BASE_URL; ?>/index.php">Back to the home page</a>
    <?php if (is_logged_in()): ?>
        <a class="btn btn-outline-dark" href="<?php echo BASE_URL; ?>/dashboard.php">Go to my dashboard</a>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . "/includes/footer.php"; ?>