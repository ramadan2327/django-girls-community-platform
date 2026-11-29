<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/event_functions.php";
require_once "includes/resource_functions.php";
start_secure_session();
require_login();

// Never let the browser keep a copy of this page
header("Cache-Control: no-store, no-cache, must-revalidate");

$user_id = (int) $_SESSION["user_id"];
$topics  = topic_list();
$types   = resource_types();

$filters = resource_filters_from($_GET);
$errors  = [];

// Start, complete or reset a resource (the buttons post to this page)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action      = $_POST["action"] ?? "";
    $resource_id = (int) ($_POST["resource_id"] ?? 0);
    $filters     = resource_filters_from($_POST);

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";
    } elseif ($resource_id < 1 || !in_array($action, ["start", "complete", "reset"], true)) {
        $errors[] = "That request was not valid.";
    } else {
        $result = set_resource_progress($conn, $user_id, $resource_id, $action);

        if ($result["ok"]) {
            header("Location: " . resource_url($filters, ["done" => $action]));
            exit;
        }
        $errors[] = $result["error"];
    }
}

// Build the query step by step, adding only the filters the member chose
$sql = "SELECT r.id, r.title, r.description, r.resource_type, r.topic, r.url, p.status AS my_status
          FROM resources r
          LEFT JOIN resource_progress p ON p.resource_id = r.id AND p.user_id = ?
         WHERE 1 = 1";
$bind_types  = "i";
$bind_values = [$user_id];

if ($filters["topic"] !== "all") {
    $sql         .= " AND r.topic = ?";
    $bind_types  .= "s";
    $bind_values[] = $filters["topic"];
}
if ($filters["type"] !== "all") {
    $sql         .= " AND r.resource_type = ?";
    $bind_types  .= "s";
    $bind_values[] = $filters["type"];
}
if ($filters["q"] !== "") {
    $like         = "%" . addcslashes($filters["q"], "%_\\") . "%";
    $sql         .= " AND (r.title LIKE ? OR r.description LIKE ?)";
    $bind_types  .= "ss";
    $bind_values[] = $like;
    $bind_values[] = $like;
}
$sql .= " ORDER BY r.created_at DESC, r.id DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, $bind_types, ...$bind_values);
mysqli_stmt_execute($stmt);
$resources = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

// Show resources that match the member's interests first
$interests = my_interests($conn, $user_id);
usort($resources, function ($a, $b) use ($interests) {
    $first  = in_array($a["topic"], $interests, true) ? 0 : 1;
    $second = in_array($b["topic"], $interests, true) ? 0 : 1;
    return $first <=> $second;
});

// Progress totals for the bar and the stat cards
$summary = progress_summary($conn, $user_id);

$stats = [
    "Resources available" => $summary["total"],
    "Completed"           => $summary["completed"],
    "In progress"         => $summary["started"]
];

$messages = [
    "start"    => "Great, it's marked as in progress.",
    "complete" => "Well done! That resource is now marked as completed.",
    "reset"    => "Your progress on that resource has been cleared."
];
$done = $_GET["done"] ?? "";
if (!is_string($done)) {
    $done = "";
}

$filtering = ($filters["type"] !== "all" || $filters["q"] !== "");

$page_title = "Resources";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Learning resources</h1>
    <p>Tutorials, articles and guides to help you grow. Track what you have finished.</p>
</div>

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

<section class="progress-card">
    <div class="progress-head">
        <div>
            <h2>Your training progress</h2>
            <p>You have completed <?php echo $summary["completed"]; ?> of <?php echo $summary["total"]; ?> resources.</p>
        </div>
        <span class="progress-percent"><?php echo $summary["percent"]; ?>%</span>
    </div>
    <div class="progress-bar" role="progressbar" aria-valuenow="<?php echo $summary["percent"]; ?>" aria-valuemin="0" aria-valuemax="100">
        <span style="width: <?php echo $summary["percent"]; ?>%"></span>
    </div>
</section>

<section class="dash-stats">
    <?php foreach ($stats as $label => $value): ?>
        <div class="stat-card">
            <span class="stat-label"><?php echo e($label); ?></span>
            <span class="stat-value"><?php echo (int) $value; ?></span>
        </div>
    <?php endforeach; ?>
</section>

<form method="GET" action="resources.php" class="search-bar">
    <input type="search" name="q" value="<?php echo e($filters["q"]); ?>" placeholder="Search resources..." maxlength="60">

    <select name="type" aria-label="Resource type">
        <option value="all">All types</option>
        <?php foreach ($types as $value => $label): ?>
            <option value="<?php echo e($value); ?>" <?php echo ($filters["type"] === $value) ? "selected" : ""; ?>><?php echo e($label); ?></option>
        <?php endforeach; ?>
    </select>

    <?php if ($filters["topic"] !== "all"): ?>
        <input type="hidden" name="topic" value="<?php echo e($filters["topic"]); ?>">
    <?php endif; ?>

    <button type="submit" class="btn btn-sm">Search</button>

    <?php if ($filtering): ?>
        <a class="search-clear" href="<?php echo e(resource_url(["topic" => $filters["topic"], "type" => "all", "q" => ""])); ?>">Clear search</a>
    <?php endif; ?>
</form>

<div class="filter-tabs">
    <a href="<?php echo e(resource_url(array_merge($filters, ["topic" => "all"]))); ?>"
       class="<?php echo ($filters["topic"] === "all") ? "active" : ""; ?>">All topics</a>
    <?php foreach ($topics as $topic): ?>
        <a href="<?php echo e(resource_url(array_merge($filters, ["topic" => $topic]))); ?>"
           class="<?php echo ($filters["topic"] === $topic) ? "active" : ""; ?>"><?php echo e($topic); ?></a>
    <?php endforeach; ?>
</div>

<?php if (empty($resources)): ?>
    <div class="empty-state">
        <p>No resources match your search.</p>
        <a class="btn btn-sm" href="resources.php">Show all resources</a>
    </div>
<?php else: ?>
    <div class="resource-grid">
        <?php foreach ($resources as $res): ?>
            <?php
                $matches = in_array($res["topic"], $interests, true);
                $label   = resource_status_label($res["my_status"]);
            ?>
            <article class="resource-card">
                <div class="event-tags">
                    <span class="badge"><?php echo e($types[$res["resource_type"]] ?? "Resource"); ?></span>
                    <span class="tag <?php echo $matches ? "tag-match" : ""; ?>"><?php echo e($res["topic"]); ?></span>
                    <?php if ($matches): ?>
                        <span class="match-note">Matches your interests</span>
                    <?php endif; ?>
                </div>

                <h3><?php echo e($res["title"]); ?></h3>
                <p class="event-desc"><?php echo e($res["description"]); ?></p>

                <div class="resource-footer">
                    <span class="status-chip <?php echo e($label[1]); ?>"><?php echo e($label[0]); ?></span>

                    <a class="btn btn-sm btn-outline-dark" href="<?php echo e(safe_url($res["url"])); ?>"
                       target="_blank" rel="noopener noreferrer">Open resource</a>

                    <?php if ($res["my_status"] === "completed"): ?>
                        <?php echo resource_action_form("reset", $res["id"], "Mark as not done", "btn btn-sm btn-outline-dark", $filters); ?>
                    <?php elseif ($res["my_status"] === "in_progress"): ?>
                        <?php echo resource_action_form("complete", $res["id"], "Mark complete", "btn btn-sm", $filters); ?>
                        <?php echo resource_action_form("reset", $res["id"], "Reset", "btn btn-sm btn-outline-dark", $filters); ?>
                    <?php else: ?>
                        <?php echo resource_action_form("start", $res["id"], "Start learning", "btn btn-sm", $filters); ?>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once "includes/footer.php"; ?>