<?php
// Helper functions for events and workshops (Chapter 4: user-defined functions)

// The kinds of event: value stored in the database => label shown to members
function event_types() {
    return [
        "event"    => "Event",
        "workshop" => "Workshop",
        "training" => "Training session"
    ];
}

function format_event_date($datetime) {
    return date("l, j F Y", strtotime($datetime));
}

function format_event_time($datetime) {
    return date("g:i A", strtotime($datetime));
}

// The member's chosen interests, as a list like ["Python", "Design"]
function my_interests($conn, $user_id) {
    $stmt = mysqli_prepare($conn, "SELECT interests FROM users WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return interests_to_array($row["interests"] ?? "");
}

// Seats still free, or null when the event has no limit
function seats_left($capacity, $taken) {
    if ($capacity === null) {
        return null;
    }
    return max(0, (int) $capacity - (int) $taken);
}

// Badge text and style for one registration
function registration_label($status, $event_date) {
    if ($status === "attended") {
        return ["Attended", "status-attended"];
    }
    if ($status === "cancelled") {
        return ["Cancelled", "status-cancelled"];
    }
    if (strtotime($event_date) < time()) {
        return ["Past event", "status-past"];
    }
    return ["Registered", "status-registered"];
}

// The two tabs shown at the top of the events pages
function events_subnav($active) {
    $tabs = ["events" => ["All events", "events.php"], "mine" => ["My events", "my_events.php"]];
    $html = '<nav class="subnav">';
    foreach ($tabs as $key => $tab) {
        $class = ($key === $active) ? ' class="active"' : "";
        $html .= '<a href="' . e($tab[1]) . '"' . $class . '>' . e($tab[0]) . '</a>';
    }
    return $html . '</nav>';
}

// A small form with one button (register or cancel). It always posts to events.php.
function event_action_form($action, $event_id, $label, $button_class, $return_to = "events", $filter = "all") {
    return '<form method="POST" action="events.php" class="inline-form">'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="event_id" value="' . (int) $event_id . '">'
        . '<input type="hidden" name="return_to" value="' . e($return_to) . '">'
        . '<input type="hidden" name="back" value="' . e($filter) . '">'
        . '<button type="submit" class="' . e($button_class) . '">' . e($label) . '</button>'
        . '</form>';
}

// Register a member for an event. Returns ["ok" => true] or ["ok" => false, "error" => message]
function register_for_event($conn, $user_id, $event_id) {

    // Load the event and count the seats already taken
    $stmt = mysqli_prepare(
        $conn,
        "SELECT e.capacity, e.event_date,
                (SELECT COUNT(*) FROM event_registrations r
                  WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken
         FROM events e WHERE e.id = ?"
    );
    mysqli_stmt_bind_param($stmt, "i", $event_id);
    mysqli_stmt_execute($stmt);
    $event = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$event) {
        return ["ok" => false, "error" => "That event no longer exists."];
    }
    if (strtotime($event["event_date"]) <= time()) {
        return ["ok" => false, "error" => "Registration is closed because this event has already started."];
    }

    // Has this member registered before?
    $stmt = mysqli_prepare($conn, "SELECT status FROM event_registrations WHERE event_id = ? AND user_id = ?");
    mysqli_stmt_bind_param($stmt, "ii", $event_id, $user_id);
    mysqli_stmt_execute($stmt);
    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($existing && $existing["status"] !== "cancelled") {
        return ["ok" => false, "error" => "You are already registered for this event."];
    }

    // Is there still a free seat?
    if ($event["capacity"] !== null && (int) $event["taken"] >= (int) $event["capacity"]) {
        return ["ok" => false, "error" => "Sorry, this event is full."];
    }

    if ($existing) {
        // They cancelled before, so switch the old registration back on
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE event_registrations SET status = 'registered', registered_at = NOW() WHERE event_id = ? AND user_id = ?"
        );
    } else {
        $stmt = mysqli_prepare($conn, "INSERT INTO event_registrations (event_id, user_id) VALUES (?, ?)");
    }
    mysqli_stmt_bind_param($stmt, "ii", $event_id, $user_id);
    $saved = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$saved) {
        return ["ok" => false, "error" => "Something went wrong. Please try again."];
    }
    return ["ok" => true];
}

// Cancel a registration for an upcoming event
function cancel_registration($conn, $user_id, $event_id) {
    $stmt = mysqli_prepare(
        $conn,
        "UPDATE event_registrations r
           JOIN events e ON e.id = r.event_id
            SET r.status = 'cancelled'
          WHERE r.event_id = ? AND r.user_id = ? AND r.status = 'registered' AND e.event_date > NOW()"
    );
    mysqli_stmt_bind_param($stmt, "ii", $event_id, $user_id);
    mysqli_stmt_execute($stmt);
    $changed = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($changed < 1) {
        return ["ok" => false, "error" => "You can only cancel a registration for an upcoming event."];
    }
    return ["ok" => true];
}
?>