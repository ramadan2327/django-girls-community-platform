<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/admin_functions.php";
start_secure_session();
require_admin($conn);

$admin_id = (int) $_SESSION["user_id"];
$types    = event_types();
$topics   = topic_list();

$errors  = [];
$form    = null;   // when set, the add or edit form is shown
$edit_id = 0;

// Save (add or edit) or delete an event
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = post_text("action");

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";

    } elseif ($action === "save") {
        $edit_id = (int) post_text("id");
        $form    = event_input();
        $taken   = 0;

        if ($edit_id > 0) {
            $found = fetch_rows(
                $conn,
                "SELECT e.id,
                        (SELECT COUNT(*) FROM event_registrations r
                          WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken
                   FROM events e WHERE e.id = ?",
                "i",
                [$edit_id]
            );
            if (empty($found)) {
                $errors[] = "That event no longer exists.";
            } else {
                $taken = (int) $found[0]["taken"];
            }
        }

        if (empty($errors)) {
            $errors = event_problems($form, $taken);
        }

        if (empty($errors)) {
            $date = parse_event_date($form["event_date"]);
            $cap  = ($form["capacity"] === "") ? null : (int) $form["capacity"];

            if ($edit_id > 0) {
                $result = execute_statement(
                    $conn,
                    "UPDATE events SET title = ?, description = ?, event_type = ?, topic = ?, location = ?, event_date = ?, capacity = ? WHERE id = ?",
                    "ssssssii",
                    [$form["title"], $form["description"], $form["event_type"], $form["topic"], $form["location"], $date, $cap, $edit_id]
                );
                $done = "updated";
            } else {
                $result = execute_statement(
                    $conn,
                    "INSERT INTO events (title, description, event_type, topic, location, event_date, capacity, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    "ssssssii",
                    [$form["title"], $form["description"], $form["event_type"], $form["topic"], $form["location"], $date, $cap, $admin_id]
                );
                $done = "created";
            }

            if ($result["ok"]) {
                header("Location: admin_events.php?done=" . $done);
                exit;
            }
            $errors[] = "Something went wrong. Please try again.";
        }

    } elseif ($action === "delete") {
        // The registrations are deleted with the event (ON DELETE CASCADE)
        $result = execute_statement($conn, "DELETE FROM events WHERE id = ?", "i", [(int) post_text("event_id")]);

        if ($result["ok"] && $result["affected"] > 0) {
            header("Location: admin_events.php?done=deleted");
            exit;
        }
        $errors[] = "That event could not be deleted.";

    } else {
        $errors[] = "That request was not valid.";
    }
}

// Opening the form from a link: ?new=1 or ?edit=ID
if ($form === null && $_SERVER["REQUEST_METHOD"] === "GET") {
    if (isset($_GET["new"])) {
        $form = [
            "title" => "", "description" => "", "event_type" => "event", "topic" => $topics[0],
            "location" => "", "event_date" => "", "capacity" => ""
        ];

    } elseif (isset($_GET["edit"])) {
        $edit_id = (int) get_text("edit", 10);
        $found   = fetch_rows($conn, "SELECT * FROM events WHERE id = ?", "i", [$edit_id]);

        if (empty($found)) {
            $errors[] = "That event no longer exists.";
            $edit_id  = 0;
        } else {
            $ev   = $found[0];
            $form = [
                "title"       => $ev["title"],
                "description" => $ev["description"],
                "event_type"  => $ev["event_type"],
                "topic"       => $ev["topic"],
                "location"    => $ev["location"],
                "event_date"  => date("Y-m-d\TH:i", strtotime($ev["event_date"])),
                "capacity"    => ($ev["capacity"] === null) ? "" : (string) $ev["capacity"]
            ];
        }
    }
}

// The list of every event, newest first
$events = fetch_rows(
    $conn,
    "SELECT e.id, e.title, e.event_type, e.topic, e.location, e.event_date, e.capacity,
            (SELECT COUNT(*) FROM event_registrations r
              WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken,
            (SELECT COUNT(*) FROM event_registrations r
              WHERE r.event_id = e.id AND r.status = 'attended') AS attended
       FROM events e
      ORDER BY e.event_date DESC"
);

$messages = [
    "created" => "The event has been added.",
    "updated" => "The event has been updated.",
    "deleted" => "The event has been deleted."
];
$done = get_text("done", 20);

$page_title = "Manage events";
$nav_active = "admin.php";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Events</h1>
    <p>Add events and workshops, and record who attended.</p>
</div>

<?php echo admin_subnav("events"); ?>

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

<?php if ($form !== null): ?>

    <div class="auth-card auth-card-xl">
        <h1><?php echo ($edit_id > 0) ? "Edit event" : "Add an event"; ?></h1>
        <p class="subtitle">Members see this on the events page and on their dashboards.</p>

        <form method="POST" action="admin_events.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?php echo (int) $edit_id; ?>">

            <div class="form-group">
                <label for="title">Title</label>
                <input type="text" id="title" name="title" maxlength="150" value="<?php echo e($form["title"]); ?>" required>
            </div>

            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" maxlength="1000" required><?php echo e($form["description"]); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="event_type">Type</label>
                    <select id="event_type" name="event_type">
                        <?php foreach ($types as $value => $label): ?>
                            <option value="<?php echo e($value); ?>" <?php echo ($form["event_type"] === $value) ? "selected" : ""; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="topic">Topic</label>
                    <select id="topic" name="topic">
                        <?php foreach ($topics as $topic): ?>
                            <option value="<?php echo e($topic); ?>" <?php echo ($form["topic"] === $topic) ? "selected" : ""; ?>><?php echo e($topic); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="location">Location</label>
                    <input type="text" id="location" name="location" maxlength="150" value="<?php echo e($form["location"]); ?>" required>
                </div>

                <div class="form-group">
                    <label for="event_date">Date and time</label>
                    <input type="datetime-local" id="event_date" name="event_date" value="<?php echo e($form["event_date"]); ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label for="capacity">Seats available</label>
                <input type="number" id="capacity" name="capacity" min="1" max="1000" value="<?php echo e($form["capacity"]); ?>">
                <small>Leave empty if there is no limit.</small>
            </div>

            <div class="form-buttons">
                <button type="submit" class="btn btn-sm"><?php echo ($edit_id > 0) ? "Save changes" : "Add event"; ?></button>
                <a class="cancel-link" href="admin_events.php">Cancel</a>
            </div>
        </form>
    </div>

<?php else: ?>

    <div class="toolbar">
        <span class="post-time"><?php echo count($events); ?> <?php echo (count($events) === 1) ? "event" : "events"; ?> in total</span>
        <a class="btn btn-sm" href="admin_events.php?new=1">Add an event</a>
    </div>

    <?php if (empty($events)): ?>
        <div class="empty-state">
            <p>No events yet. Add the first one.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>When</th>
                        <th>Seats</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($events as $ev): ?>
                        <?php $is_past = (strtotime($ev["event_date"]) < time()); ?>
                        <tr>
                            <td>
                                <span class="table-title"><?php echo e($ev["title"]); ?></span>
                                <div class="mini-tags">
                                    <span class="badge"><?php echo e($types[$ev["event_type"]] ?? "Event"); ?></span>
                                    <span class="tag"><?php echo e($ev["topic"]); ?></span>
                                </div>
                            </td>
                            <td>
                                <?php echo e(format_event_date($ev["event_date"])); ?><br>
                                <span class="mini-meta"><?php echo e(format_event_time($ev["event_date"])); ?>, <?php echo e($ev["location"]); ?></span>
                                <?php if ($is_past): ?>
                                    <span class="status-chip status-past">Past</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($ev["capacity"] === null): ?>
                                    <?php echo (int) $ev["taken"]; ?> registered
                                <?php else: ?>
                                    <?php echo (int) $ev["taken"]; ?> / <?php echo (int) $ev["capacity"]; ?>
                                <?php endif; ?>
                                <br><span class="mini-meta"><?php echo (int) $ev["attended"]; ?> attended</span>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a class="btn btn-sm" href="admin_attendance.php?id=<?php echo (int) $ev["id"]; ?>">Attendance</a>
                                    <a class="btn btn-sm btn-outline-dark" href="admin_events.php?edit=<?php echo (int) $ev["id"]; ?>">Edit</a>
                                    <?php echo admin_action_form(
                                        "admin_events.php",
                                        ["action" => "delete", "event_id" => $ev["id"]],
                                        "Delete",
                                        "btn btn-sm btn-danger-outline",
                                        "Delete this event and all its registrations? This cannot be undone."
                                    ); ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require_once "includes/footer.php"; ?>