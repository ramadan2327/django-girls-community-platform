<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/community_functions.php";
start_secure_session();
require_login();

// Never let the browser keep a copy of this page
header("Cache-Control: no-store, no-cache, must-revalidate");

$user_id  = (int) $_SESSION["user_id"];
$topic_id = (int) ($_GET["id"] ?? 0);

// Load the discussion and its author
$rows = fetch_rows(
    $conn,
    "SELECT t.id, t.user_id, t.title, t.body, t.created_at, u.full_name, u.avatar, u.member_type, u.role
       FROM forum_topics t
       JOIN users u ON u.id = t.user_id
      WHERE t.id = ?",
    "i",
    [$topic_id]
);
$topic = $rows[0] ?? null;

// Unknown or deleted discussion
if (!$topic) {
    $page_title = "Discussion not found";
    $nav_active = "forum.php";
    require_once "includes/header.php";
    ?>
    <div class="empty-state">
        <p>This discussion could not be found. It may have been deleted.</p>
        <a class="btn btn-sm" href="forum.php">Back to discussions</a>
    </div>
    <?php
    require_once "includes/footer.php";
    exit;
}

$is_admin    = user_is_admin($conn, $user_id);
$can_delete  = ((int) $topic["user_id"] === $user_id) || $is_admin;
$errors      = [];
$reply_body  = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = post_text("action");

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";

    } elseif ($action === "reply") {
        $reply_body = post_text("body");

        if (post_too_fast()) {
            $errors[] = "Please wait a few seconds before posting again.";
        } else {
            $errors = reply_problems($reply_body);

            if (empty($errors)) {
                if (add_reply($conn, $topic_id, $user_id, $reply_body)) {
                    mark_posted();
                    header("Location: topic.php?id=" . $topic_id . "&done=reply#replies");
                    exit;
                }
                $errors[] = "Something went wrong. Please try again.";
            }
        }

    } elseif ($action === "delete_reply") {
        $post_id = (int) post_text("item_id");
        $found   = fetch_rows($conn, "SELECT user_id FROM forum_posts WHERE id = ? AND topic_id = ?", "ii", [$post_id, $topic_id]);

        if (empty($found)) {
            $errors[] = "That reply no longer exists.";
        } elseif ((int) $found[0]["user_id"] !== $user_id && !$is_admin) {
            $errors[] = "You can only delete your own replies.";
        } else {
            execute_statement($conn, "DELETE FROM forum_posts WHERE id = ?", "i", [$post_id]);
            header("Location: topic.php?id=" . $topic_id . "&done=replydeleted#replies");
            exit;
        }

    } elseif ($action === "delete_topic") {
        if (!$can_delete) {
            $errors[] = "You can only delete your own discussions.";
        } else {
            // The replies are deleted with it (ON DELETE CASCADE in the database)
            execute_statement($conn, "DELETE FROM forum_topics WHERE id = ?", "i", [$topic_id]);
            header("Location: forum.php?done=deleted");
            exit;
        }

    } else {
        $errors[] = "That request was not valid.";
    }
}

// Load the replies, oldest first
$replies = fetch_rows(
    $conn,
    "SELECT p.id, p.user_id, p.body, p.created_at, u.full_name, u.avatar, u.member_type, u.role
       FROM forum_posts p
       JOIN users u ON u.id = p.user_id
      WHERE p.topic_id = ?
      ORDER BY p.created_at ASC, p.id ASC",
    "i",
    [$topic_id]
);

$messages = [
    "topic"        => "Your discussion has been started.",
    "reply"        => "Your reply has been posted.",
    "replydeleted" => "The reply has been deleted."
];
$done = get_text("done", 20);

$page_title = $topic["title"];
$nav_active = "forum.php";
require_once "includes/header.php";
?>

<a class="back-link" href="forum.php">&larr; Back to discussions</a>

<?php if (isset($messages[$done])): ?>
    <div class="alert alert-success"><?php echo e($messages[$done]); ?></div>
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

<article class="thread-head">
    <?php echo avatar_html($topic["full_name"], $topic["avatar"], "avatar-sm"); ?>

    <div class="post-main">
        <h1><?php echo e($topic["title"]); ?></h1>
        <div class="post-head">
            <strong><?php echo e($topic["full_name"]); ?></strong>
            <?php echo role_badges($topic["member_type"], $topic["role"]); ?>
            <span class="post-time"><?php echo e(time_ago($topic["created_at"])); ?></span>
        </div>
        <p class="post-body"><?php echo nl2br(e($topic["body"])); ?></p>

        <?php if ($can_delete): ?>
            <div class="post-actions">
                <?php echo forum_delete_form("delete_topic", $topic["id"], "Delete discussion", "Delete this whole discussion and all its replies?"); ?>
            </div>
        <?php endif; ?>
    </div>
</article>

<h2 class="section-title" id="replies">
    <?php echo count($replies); ?> <?php echo (count($replies) === 1) ? "reply" : "replies"; ?>
</h2>

<?php if (empty($replies)): ?>
    <div class="empty-state" style="margin-bottom: 24px;">
        <p>No replies yet. Be the first to answer!</p>
    </div>
<?php else: ?>
    <div class="reply-list">
        <?php foreach ($replies as $r): ?>
            <article class="post">
                <?php echo avatar_html($r["full_name"], $r["avatar"], "avatar-sm"); ?>

                <div class="post-main">
                    <div class="post-head">
                        <strong><?php echo e($r["full_name"]); ?></strong>
                        <?php echo role_badges($r["member_type"], $r["role"]); ?>
                        <span class="post-time"><?php echo e(time_ago($r["created_at"])); ?></span>
                    </div>
                    <p class="post-body"><?php echo nl2br(e($r["body"])); ?></p>

                    <?php if ((int) $r["user_id"] === $user_id || $is_admin): ?>
                        <div class="post-actions">
                            <?php echo forum_delete_form("delete_reply", $r["id"], "Delete", "Delete this reply?"); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<section class="reply-form">
    <h2>Write a reply</h2>

    <form method="POST" action="topic.php?id=<?php echo (int) $topic_id; ?>#replies">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="reply">

        <div class="form-group">
            <label for="body">Your reply</label>
            <textarea id="body" name="body" maxlength="2000" required><?php echo e($reply_body); ?></textarea>
        </div>

        <button type="submit" class="btn btn-sm">Post reply</button>
    </form>
</section>

<?php require_once "includes/footer.php"; ?>