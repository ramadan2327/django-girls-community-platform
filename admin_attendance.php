<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/admin_functions.php";
start_secure_session();
require_admin($conn);

$event_id = (int) get_text("id", 10);
$found    = fetch_rows($conn, "SELECT id, title, event_date, location FROM events WHERE id = ?", "i", [$event_id]);
$event    = $found[0] ?? null;

$page_title = "Attendance";
$nav_active = "admin.php";

// Unknown event
if (!$event) {
    require_once "includes/header.php";
    ?>
    <div class="empty-state">
        <p>That event could not be found.</p>
        <a class="btn btn-sm" href="admin_events.php">Back to events</a>
    </div>
    <?php
    require_once "includes/footer.php";
    exit;
}

$errors = [];

// Mark one member, or everyone, as attended
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = post_text("action");

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";

    } elseif ($action === "mark") {
        $to = post_text("to");

        if (!in_array($to, ["attended", "registered"], true)) {
            $errors[] = "That request was not valid.";
        } else {
            $result = execute_statement(
                $conn,
                "UPDATE event_registrations SET status = ?
                  WHERE id = ? AND event_id = ? AND status IN ('registered','attended')",
                "sii",
                [$to, (int) post_text("registration_id"), $event_id]
            );
            if ($result["ok"]) {
                header("Location: admin_attendance.php?id=" . $event_id . "&done=marked");
                exit;
            }
            $errors[] = "Something went wrong. Please try again.";
        }

    } elseif ($action === "mark_all") {
        $result = execute_statement(
            $conn,
            "UPDATE event_registrations SET status = 'attended' WHERE event_id = ? AND status = 'registered'",
            "i",
            [$event_id]
        );
        if ($result["ok"]) {
            header("Location: admin_attendance.php?id=" . $event_id . "&done=all");
            exit;
        }
        $errors[] = "Something went wrong. Please try again.";

    } else {
        $errors[] = "That request was not valid.";
    }
}

$people = fetch_rows(
    $conn,
    "SELECT r.id, r.status, r.registered_at, u.full_name, u.email, u.avatar
       FROM event_registrations r
       JOIN users u ON u.id = r.user_id
      WHERE r.event_id = ? AND r.status IN ('registered','attended')
      ORDER BY u.full_name",
    "i",
    [$event_id]
);

$cancelled = fetch_rows(
    $conn,
    "SELECT COUNT(*) AS total FROM event_registrations WHERE event_id = ? AND status = 'cancelled'",
    "i",
    [$event_id]
);

$attended_count = count(array_filter($people, fn($p) => $p["status"] === "attended"));
$waiting_count  = count($people) - $attended_count;

$messages = [
    "marked" => "Attendance has been updated.",
    "all"    => "Everyone who was registered is now marked as attended."
];
$done = get_text("done", 20);

require_once "includes/header.php";
?>

<a class="back-link" href="admin_events.php">&larr; Back to events</a>

<div class="page-head">
    <h1>Attendance: <?php echo e($event["title"]); ?></h1>
    <p><?php echo e(format_event_date($event["event_date"])); ?> at <?php echo e(format_event_time($event["event_date"])); ?>, <?php echo e($event["location"]); ?></p>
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

<div class="toolbar">
    <span class="post-time">
        <?php echo count($people); ?> registered &middot;
        <?php echo $attended_count; ?> attended &middot;
        <?php echo (int) $cancelled[0]["total"]; ?> cancelled
    </span>

    <?php if ($waiting_count > 0): ?>
        <?php echo admin_action_form(
            "admin_attendance.php?id=" . $event_id,
            ["action" => "mark_all"],
            "Mark everyone as attended",
            "btn btn-sm",
            "Mark every registered member as attended?"
        ); ?>
    <?php endif; ?>
</div>

<?php if (empty($people)): ?>
    <div class="empty-state">
        <p>No one is registered for this event yet.</p>
    </div>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Member</th><th>Registered</th><th>Status</th><th>Action</th></tr>
            </thead>
            <tbody>
                <?php foreach ($people as $p): ?>
                    <tr>
                        <td>
                            <div class="member-cell">
                                <?php echo avatar_html($p["full_name"], $p["avatar"], "avatar-sm"); ?>
                                <div>
                                    <strong><?php echo e($p["full_name"]); ?></strong>
                                    <span class="mini-meta"><?php echo e($p["email"]); ?></span>
                                </div>
                            </div>
                        </td>
                        <td><?php echo e(date("j M Y", strtotime($p["registered_at"]))); ?></td>
                        <td>
                            <?php if ($p["status"] === "attended"): ?>
                                <span class="status-chip status-attended">Attended</span>
                            <?php else: ?>
                                <span class="status-chip status-registered">Registered</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="table-actions">
                                <?php if ($p["status"] === "attended"): ?>
                                    <?php echo admin_action_form(
                                        "admin_attendance.php?id=" . $event_id,
                                        ["action" => "mark", "registration_id" => $p["id"], "to" => "registered"],
                                        "Undo",
                                        "btn btn-sm btn-outline-dark"
                                    ); ?>
                                <?php else: ?>
                                    <?php echo admin_action_form(
                                        "admin_attendance.php?id=" . $event_id,
                                        ["action" => "mark", "registration_id" => $p["id"], "to" => "attended"],
                                        "Mark attended",
                                        "btn btn-sm"
                                    ); ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php require_once "includes/footer.php"; ?>