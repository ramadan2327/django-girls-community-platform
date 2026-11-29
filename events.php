<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/event_functions.php";
start_secure_session();
require_login();

// Never let the browser keep a copy of this page
header("Cache-Control: no-store, no-cache, must-revalidate");

$user_id = (int) $_SESSION["user_id"];
$types   = event_types();

// Which type of event is being shown? (all, event, workshop or training)
$filter = $_GET["type"] ?? "all";
if (!array_key_exists($filter, $types)) {
    $filter = "all";
}

$errors = [];

// Register or cancel (the buttons post to this page)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action    = $_POST["action"] ?? "";
    $event_id  = (int) ($_POST["event_id"] ?? 0);
    $return_to = (($_POST["return_to"] ?? "") === "my_events") ? "my_events.php" : "events.php";
    $back      = $_POST["back"] ?? "all";

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";
    } elseif ($event_id < 1 || !in_array($action, ["register", "cancel"], true)) {
        $errors[] = "That request was not valid.";
    } else {
        if ($action === "register") {
            $result = register_for_event($conn, $user_id, $event_id);
        } else {
            $result = cancel_registration($conn, $user_id, $event_id);
        }

        if ($result["ok"]) {
            $url = $return_to . "?done=" . $action;
            if ($return_to === "events.php" && array_key_exists($back, $types)) {
                $url .= "&type=" . urlencode($back);
            }
            header("Location: " . $url);
            exit;
        }
        $errors[] = $result["error"];
    }
}

// Load the upcoming events, with the seats taken and this member's own status
$sql = "SELECT e.id, e.title, e.description, e.event_type, e.topic, e.location, e.event_date, e.capacity,
               (SELECT COUNT(*) FROM event_registrations r
                 WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken,
               (SELECT r2.status FROM event_registrations r2
                 WHERE r2.event_id = e.id AND r2.user_id = ?) AS my_status
        FROM events e
        WHERE e.event_date >= NOW()";

if ($filter !== "all") {
    $sql .= " AND e.event_type = ?";
}
$sql .= " ORDER BY e.event_date ASC";

$stmt = mysqli_prepare($conn, $sql);
if ($filter !== "all") {
    mysqli_stmt_bind_param($stmt, "is", $user_id, $filter);
} else {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
}
mysqli_stmt_execute($stmt);
$events = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

$interests = my_interests($conn, $user_id);

// Messages shown after a successful action
$messages = [
    "register" => "You are registered. See you there!",
    "cancel"   => "Your registration has been cancelled."
];
$done = $_GET["done"] ?? "";

$page_title = "Events";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Events and workshops</h1>
    <p>See what is coming up and register in one click.</p>
</div>

<?php echo events_subnav("events"); ?>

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

<div class="filter-tabs">
    <a href="events.php" class="<?php echo ($filter === "all") ? "active" : ""; ?>">All</a>
    <?php foreach ($types as $value => $label): ?>
        <a href="events.php?type=<?php echo e($value); ?>"
           class="<?php echo ($filter === $value) ? "active" : ""; ?>"><?php echo e($label); ?>s</a>
    <?php endforeach; ?>
</div>

<?php if (empty($events)): ?>
    <div class="empty-state">
        <p>There are no upcoming events in this category right now.</p>
        <a class="btn btn-sm" href="events.php">See all events</a>
    </div>
<?php else: ?>
    <div class="event-grid">
        <?php foreach ($events as $ev): ?>
            <?php
                $timestamp = strtotime($ev["event_date"]);
                $matches   = in_array($ev["topic"], $interests, true);
                $left      = seats_left($ev["capacity"], $ev["taken"]);
                $is_full   = ($left !== null && $left === 0);
            ?>
            <article class="event-card">
                <div class="event-date">
                    <span class="event-month"><?php echo date("M", $timestamp); ?></span>
                    <span class="event-day"><?php echo date("j", $timestamp); ?></span>
                </div>

                <div class="event-body">
                    <div class="event-tags">
                        <span class="badge"><?php echo e($types[$ev["event_type"]] ?? "Event"); ?></span>
                        <span class="tag <?php echo $matches ? "tag-match" : ""; ?>"><?php echo e($ev["topic"]); ?></span>
                        <?php if ($matches): ?>
                            <span class="match-note">Matches your interests</span>
                        <?php endif; ?>
                    </div>

                    <h3><?php echo e($ev["title"]); ?></h3>
                    <p class="event-desc"><?php echo e($ev["description"]); ?></p>

                    <ul class="event-meta">
                        <li><strong>When:</strong> <?php echo e(format_event_date($ev["event_date"])); ?> at <?php echo e(format_event_time($ev["event_date"])); ?></li>
                        <li><strong>Where:</strong> <?php echo e($ev["location"]); ?></li>
                        <li>
                            <strong>Seats:</strong>
                            <?php if ($left === null): ?>
                                Open to everyone
                            <?php elseif ($is_full): ?>
                                None left
                            <?php else: ?>
                                <span class="<?php echo ($left <= 5) ? "seats-low" : ""; ?>"><?php echo $left; ?> of <?php echo (int) $ev["capacity"]; ?> left</span>
                            <?php endif; ?>
                        </li>
                    </ul>

                    <div class="event-action">
                        <?php if ($ev["my_status"] === "attended"): ?>
                            <span class="status-chip status-attended">You attended</span>
                        <?php elseif ($ev["my_status"] === "registered"): ?>
                            <span class="status-chip status-registered">You are registered</span>
                            <?php echo event_action_form("cancel", $ev["id"], "Cancel registration", "btn btn-sm btn-danger-outline", "events", $filter); ?>
                        <?php elseif ($is_full): ?>
                            <span class="status-chip status-full">Event full</span>
                        <?php else: ?>
                            <?php echo event_action_form("register", $ev["id"], "Register", "btn btn-sm", "events", $filter); ?>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once "includes/footer.php"; ?>