<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/admin_functions.php";
start_secure_session();
require_admin($conn);

$report = get_text("report", 20);

if ($report === "members") {
    $filename = "members";
    $heading  = ["ID", "Full name", "Email", "Role", "Member type", "Interests", "Joined", "Events joined", "Resources completed", "Forum posts"];

    $rows = fetch_rows(
        $conn,
        "SELECT u.id, u.full_name, u.email, u.role, u.member_type, u.interests, u.created_at,
                (SELECT COUNT(*) FROM event_registrations r WHERE r.user_id = u.id AND r.status IN ('registered','attended')) AS events_joined,
                (SELECT COUNT(*) FROM resource_progress p WHERE p.user_id = u.id AND p.status = 'completed') AS completed,
                (SELECT COUNT(*) FROM forum_topics t WHERE t.user_id = u.id) + (SELECT COUNT(*) FROM forum_posts f WHERE f.user_id = u.id) AS posts
           FROM users u ORDER BY u.id"
    );

    $lines = [];
    foreach ($rows as $r) {
        $lines[] = [$r["id"], $r["full_name"], $r["email"], $r["role"], $r["member_type"], $r["interests"],
                    $r["created_at"], $r["events_joined"], $r["completed"], $r["posts"]];
    }

} elseif ($report === "events") {
    $filename = "event-participation";
    $heading  = ["ID", "Title", "Type", "Topic", "Location", "Date and time", "Capacity", "Registered", "Attended", "Attendance rate (%)"];

    $rows = fetch_rows(
        $conn,
        "SELECT e.id, e.title, e.event_type, e.topic, e.location, e.event_date, e.capacity,
                (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken,
                (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id AND r.status = 'attended') AS attended
           FROM events e ORDER BY e.event_date DESC"
    );

    $lines = [];
    foreach ($rows as $r) {
        $lines[] = [$r["id"], $r["title"], $r["event_type"], $r["topic"], $r["location"], $r["event_date"],
                    ($r["capacity"] === null) ? "No limit" : $r["capacity"],
                    $r["taken"], $r["attended"], pct($r["attended"], $r["taken"])];
    }

} elseif ($report === "resources") {
    $filename = "resources";
    $heading  = ["ID", "Title", "Type", "Topic", "Web address", "Members started", "Members completed"];

    $rows = fetch_rows(
        $conn,
        "SELECT r.id, r.title, r.resource_type, r.topic, r.url,
                (SELECT COUNT(*) FROM resource_progress p WHERE p.resource_id = r.id) AS started,
                (SELECT COUNT(*) FROM resource_progress p WHERE p.resource_id = r.id AND p.status = 'completed') AS completed
           FROM resources r ORDER BY r.id"
    );

    $lines = [];
    foreach ($rows as $r) {
        $lines[] = [$r["id"], $r["title"], $r["resource_type"], $r["topic"], $r["url"], $r["started"], $r["completed"]];
    }

} else {
    http_response_code(404);
    echo "Unknown report.";
    exit;
}

// Send the file to the browser as a download
header("Content-Type: text/csv; charset=utf-8");
header('Content-Disposition: attachment; filename="' . $filename . "-" . date("Y-m-d") . '.csv"');

$out = fopen("php://output", "w");
fwrite($out, "\xEF\xBB\xBF");   // lets Excel read accents and symbols correctly
fputcsv($out, $heading);

foreach ($lines as $line) {
    fputcsv($out, array_map("csv_safe", $line));
}

fclose($out);
exit;