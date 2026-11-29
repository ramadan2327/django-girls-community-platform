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

// Every event this member has registered for, soonest first
$stmt = mysqli_prepare(
    $conn,
    "SELECT e.id, e.title, e.event_type, e.topic, e.location, e.event_date, r.status, r.registered_at
       FROM event_registrations r
       JOIN events e ON e.id = r.event_id
      WHERE r.user_id = ?
      ORDER BY e.event_date ASC"
);
mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);
$rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
mysqli_stmt_close($stmt);

// Split into upcoming registrations and history (Chapter 4: loops)
$upcoming = [];
$history  = [];
$attended = 0;

foreach ($rows as $row) {
    if ($row["status"] === "attended") {
        $attended++;
    }
    if ($row["status"] === "registered" && strtotime($row["event_date"]) >= time()) {
        $upcoming[] = $row;
    } else {
        $history[] = $row;
    }
}
$history = array_reverse($history); // most recent first

// Participation summary stored in an associative array (Chapter 3)
$stats = [
    "Upcoming events"    => count($upcoming),
    "Events attended"    => $attended,
    "Total registered"   => count($rows) - count(array_filter($rows, fn($r) => $r["status"] === "cancelled"))
];

$messages = [
    "register" => "You are registered. See you there!",
    "cancel"   => "Your registration has been cancelled."
];
$done = $_GET["done"] ?? "";

$page_title = "My Events";
$nav_active = "events.php";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>My events</h1>
    <p>Track the events you have registered for and the ones you have attended.</p>
</div>

<?php echo events_subnav("mine"); ?>

<?php if (isset($messages[$done])): ?>
    <div class="alert alert-success"><?php echo e($messages[$done]); ?></div>
<?php endif; ?>

<section class="dash-stats">
    <?php foreach ($stats as $label => $value): ?>
        <div class="stat-card">
            <span class="stat-label"><?php echo e($label); ?></span>
            <span class="stat-value"><?php echo (int) $value; ?></span>
        </div>
    <?php endforeach; ?>
</section>

<h2 class="section-title" style="margin-top: 8px;">Upcoming</h2>

<?php if (empty($upcoming)): ?>
    <div class="empty-state">
        <p>You have not registered for any upcoming events yet.</p>
        <a class="btn btn-sm" href="events.php">Browse events</a>
    </div>
<?php else: ?>
    <div class="event-grid">
        <?php foreach ($upcoming as $ev): ?>
            <?php $timestamp = strtotime($ev["event_date"]); ?>
            <article class="event-card">
                <div class="event-date">
                    <span class="event-month"><?php echo date("M", $timestamp); ?></span>
                    <span class="event-day"><?php echo date("j", $timestamp); ?></span>
                </div>
                <div class="event-body">
                    <div class="event-tags">
                        <span class="badge"><?php echo e($types[$ev["event_type"]] ?? "Event"); ?></span>
                        <span class="tag"><?php echo e($ev["topic"]); ?></span>
                    </div>
                    <h3><?php echo e($ev["title"]); ?></h3>
                    <ul class="event-meta">
                        <li><strong>When:</strong> <?php echo e(format_event_date($ev["event_date"])); ?> at <?php echo e(format_event_time($ev["event_date"])); ?></li>
                        <li><strong>Where:</strong> <?php echo e($ev["location"]); ?></li>
                    </ul>
                    <div class="event-action">
                        <span class="status-chip status-registered">Registered</span>
                        <?php echo event_action_form("cancel", $ev["id"], "Cancel registration", "btn btn-sm btn-danger-outline", "my_events"); ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<h2 class="section-title">History</h2>

<?php if (empty($history)): ?>
    <div class="empty-state">
        <p>Events you have attended or cancelled will appear here.</p>
    </div>
<?php else: ?>
    <div class="event-grid">
        <?php foreach ($history as $ev): ?>
            <?php
                $timestamp = strtotime($ev["event_date"]);
                $label     = registration_label($ev["status"], $ev["event_date"]);
            ?>
            <article class="event-card">
                <div class="event-date">
                    <span class="event-month"><?php echo date("M", $timestamp); ?></span>
                    <span class="event-day"><?php echo date("j", $timestamp); ?></span>
                </div>
                <div class="event-body">
                    <div class="event-tags">
                        <span class="badge"><?php echo e($types[$ev["event_type"]] ?? "Event"); ?></span>
                        <span class="tag"><?php echo e($ev["topic"]); ?></span>
                    </div>
                    <h3><?php echo e($ev["title"]); ?></h3>
                    <ul class="event-meta">
                        <li><strong>When:</strong> <?php echo e(format_event_date($ev["event_date"])); ?></li>
                        <li><strong>Where:</strong> <?php echo e($ev["location"]); ?></li>
                    </ul>
                    <div class="event-action">
                        <span class="status-chip <?php echo e($label[1]); ?>"><?php echo e($label[0]); ?></span>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once "includes/footer.php"; ?>