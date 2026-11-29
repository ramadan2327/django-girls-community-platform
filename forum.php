<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/community_functions.php";
start_secure_session();
require_login();

// Never let the browser keep a copy of this page
header("Cache-Control: no-store, no-cache, must-revalidate");

$user_id = (int) $_SESSION["user_id"];

$errors    = [];
$title     = "";
$body      = "";
$open_form = false;

// Start a new discussion
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $title     = post_text("title");
    $body      = post_text("body");
    $open_form = true;

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";
    } elseif (post_too_fast()) {
        $errors[] = "Please wait a few seconds before posting again.";
    } else {
        $errors = topic_problems($title, $body);

        if (empty($errors)) {
            $new_id = create_topic($conn, $user_id, $title, $body);

            if ($new_id > 0) {
                mark_posted();
                header("Location: topic.php?id=" . $new_id . "&done=topic");
                exit;
            }
            $errors[] = "Something went wrong. Please try again.";
        }
    }
}

// Search words and page number
$q        = get_text("q");
$page     = max(1, (int) ($_GET["page"] ?? 1));
$per_page = 10;

$where  = "";
$types  = "";
$values = [];
if ($q !== "") {
    $like   = "%" . addcslashes($q, "%_\\") . "%";
    $where  = " WHERE (t.title LIKE ? OR t.body LIKE ?)";
    $types  = "ss";
    $values = [$like, $like];
}

// How many discussions are there?
$count = fetch_rows($conn, "SELECT COUNT(*) AS total FROM forum_topics t" . $where, $types, $values);
$total = (int) $count[0]["total"];
$pages = max(1, (int) ceil($total / $per_page));
$page  = min($page, $pages);
$offset = ($page - 1) * $per_page;

// Load this page of discussions, the most recently active first
$topics = fetch_rows(
    $conn,
    "SELECT t.id, t.title, t.body, t.created_at, u.full_name, u.avatar, u.member_type, u.role,
            (SELECT COUNT(*) FROM forum_posts p WHERE p.topic_id = t.id) AS replies,
            GREATEST(t.created_at, COALESCE((SELECT MAX(p2.created_at) FROM forum_posts p2 WHERE p2.topic_id = t.id), t.created_at)) AS last_activity
       FROM forum_topics t
       JOIN users u ON u.id = t.user_id" . $where . "
      ORDER BY last_activity DESC
      LIMIT ? OFFSET ?",
    $types . "ii",
    array_merge($values, [$per_page, $offset])
);

$messages = ["deleted" => "The discussion has been deleted."];
$done     = get_text("done", 20);

$page_title = "Community";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Community</h1>
    <p>Ask questions, share ideas and learn together.</p>
</div>

<?php echo community_subnav("forum"); ?>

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

<details class="new-topic" <?php echo $open_form ? "open" : ""; ?>>
    <summary>Start a discussion</summary>

    <form method="POST" action="forum.php" class="new-topic-form">
        <?php echo csrf_field(); ?>

        <div class="form-group">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" maxlength="150" value="<?php echo e($title); ?>" required>
        </div>

        <div class="form-group">
            <label for="body">Your message</label>
            <textarea id="body" name="body" maxlength="2000" required><?php echo e($body); ?></textarea>
            <small>Up to 2000 characters. Please be kind and respectful.</small>
        </div>

        <button type="submit" class="btn btn-sm">Post discussion</button>
    </form>
</details>

<form method="GET" action="forum.php" class="search-bar">
    <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search discussions..." maxlength="60">
    <button type="submit" class="btn btn-sm">Search</button>
    <?php if ($q !== ""): ?>
        <a class="search-clear" href="forum.php">Clear search</a>
    <?php endif; ?>
</form>

<?php if (empty($topics)): ?>
    <div class="empty-state">
        <?php if ($q !== ""): ?>
            <p>No discussions match your search.</p>
        <?php else: ?>
            <p>No discussions yet. Be the first to start one!</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="topic-list">
        <?php foreach ($topics as $t): ?>
            <article class="topic-row">
                <?php echo avatar_html($t["full_name"], $t["avatar"], "avatar-sm"); ?>

                <div class="topic-main">
                    <a class="topic-title" href="topic.php?id=<?php echo (int) $t["id"]; ?>"><?php echo e($t["title"]); ?></a>
                    <p class="topic-excerpt"><?php echo e(mb_strimwidth($t["body"], 0, 140, "...", "UTF-8")); ?></p>
                    <div class="topic-meta">
                        <strong><?php echo e($t["full_name"]); ?></strong>
                        <?php echo role_badges($t["member_type"], $t["role"]); ?>
                        <span>started <?php echo e(time_ago($t["created_at"])); ?></span>
                        <?php if ((int) $t["replies"] > 0): ?>
                            <span>last reply <?php echo e(time_ago($t["last_activity"])); ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="topic-count">
                    <span><?php echo (int) $t["replies"]; ?></span>
                    <small><?php echo ((int) $t["replies"] === 1) ? "reply" : "replies"; ?></small>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <?php echo pagination_html($page, $pages, "forum.php", ($q !== "") ? ["q" => $q] : []); ?>
<?php endif; ?>

<?php require_once "includes/footer.php"; ?>