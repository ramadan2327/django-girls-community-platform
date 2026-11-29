<?php
// Helper functions for the admin panel (Chapter 4: user-defined functions)
require_once __DIR__ . "/functions.php";
require_once __DIR__ . "/community_functions.php";
require_once __DIR__ . "/event_functions.php";
require_once __DIR__ . "/resource_functions.php";

// Only admins may stay on an admin page. Everyone else goes back to the dashboard.
// The role is read from the database every time, so removing someone's admin rights works at once.
function require_admin($conn) {
    require_login();

    if (!user_is_admin($conn, (int) $_SESSION["user_id"])) {
        header("Location: dashboard.php");
        exit;
    }

    // Admin pages show private data, so the browser must not keep a copy
    header("Cache-Control: no-store, no-cache, must-revalidate");
}

// The tabs shown at the top of every admin page
function admin_subnav($active) {
    $tabs = [
        "overview"  => ["Overview", "admin.php"],
        "users"     => ["Members", "admin_users.php"],
        "events"    => ["Events", "admin_events.php"],
        "resources" => ["Resources", "admin_resources.php"],
        "reports"   => ["Reports", "admin_reports.php"]
    ];

    $html = '<nav class="subnav no-print">';
    foreach ($tabs as $key => $tab) {
        $class = ($key === $active) ? ' class="active"' : "";
        $html .= '<a href="' . e($tab[1]) . '"' . $class . '>' . e($tab[0]) . '</a>';
    }
    return $html . '</nav>';
}

// A small form with one button. Sends hidden fields, and can ask "are you sure?" first.
// Keep the confirm text free of apostrophes.
function admin_action_form($url, $fields, $label, $button_class, $confirm = "") {
    $html = '<form method="POST" action="' . e($url) . '" class="inline-form"';
    if ($confirm !== "") {
        $html .= ' onsubmit="return confirm(\'' . e($confirm) . '\');"';
    }
    $html .= '>' . csrf_field();

    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
    return $html . '<button type="submit" class="' . e($button_class) . '">' . e($label) . '</button></form>';
}

// Totals for the overview page and the reports
function admin_counts($conn) {
    $rows = fetch_rows(
        $conn,
        "SELECT
            (SELECT COUNT(*) FROM users) AS members,
            (SELECT COUNT(*) FROM users WHERE member_type = 'mentor') AS mentors,
            (SELECT COUNT(*) FROM users WHERE role = 'admin') AS admins,
            (SELECT COUNT(*) FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS new_members,
            (SELECT COUNT(*) FROM events) AS events,
            (SELECT COUNT(*) FROM events WHERE event_date >= NOW()) AS upcoming_events,
            (SELECT COUNT(*) FROM event_registrations WHERE status IN ('registered','attended')) AS registrations,
            (SELECT COUNT(*) FROM event_registrations WHERE status = 'attended') AS attended,
            (SELECT COUNT(*) FROM resources) AS resources,
            (SELECT COUNT(*) FROM resource_progress WHERE status = 'completed') AS completions,
            (SELECT COUNT(*) FROM forum_topics) AS topics,
            (SELECT COUNT(*) FROM forum_posts) AS replies,
            (SELECT COUNT(*) FROM mentorships) AS mentorship_requests,
            (SELECT COUNT(*) FROM mentorships WHERE status = 'accepted') AS mentorships_accepted"
    );

    return array_map("intval", $rows[0]);
}

// The last $n months as ["2026-07" => "Jul 2026", ...], oldest first
function recent_months($n) {
    $months = [];
    for ($i = $n - 1; $i >= 0; $i--) {
        $d = new DateTime("first day of this month");
        $d->modify("-" . $i . " month");
        $months[$d->format("Y-m")] = $d->format("M Y");
    }
    return $months;
}

// How many members joined in each of the last $n months: ["Jul 2026" => 3, ...]
function members_per_month($conn, $n = 6) {
    $months = recent_months($n);
    $start  = array_key_first($months) . "-01 00:00:00";

    $rows = fetch_rows(
        $conn,
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS total
           FROM users WHERE created_at >= ? GROUP BY ym",
        "s",
        [$start]
    );

    $found = [];
    foreach ($rows as $row) {
        $found[$row["ym"]] = (int) $row["total"];
    }

    $result = [];
    foreach ($months as $key => $label) {
        $result[$label] = $found[$key] ?? 0;
    }
    return $result;
}

// Percentage of $part out of $whole, as a whole number
function pct($part, $whole) {
    return ($whole > 0) ? (int) round($part / $whole * 100) : 0;
}

// A horizontal bar for the charts
function bar_html($value, $max) {
    $width = ($max > 0) ? min(100, (int) round($value / $max * 100)) : 0;
    return '<div class="bar-track"><span style="width: ' . $width . '%"></span></div>';
}

// Stops a spreadsheet from running a "formula" typed by a member (CSV injection)
function csv_safe($value) {
    $value = (string) $value;
    if ($value !== "" && in_array($value[0], ["=", "+", "-", "@", "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

// ---------------------------------------------------------------
// Events: reading and checking the admin form
// ---------------------------------------------------------------

// The form sends dates like 2026-12-12T10:00. Returns "2026-12-12 10:00:00" or null.
function parse_event_date($text) {
    $dt = DateTime::createFromFormat("Y-m-d\TH:i", $text);
    if (!$dt) {
        return null;
    }

    $problems = DateTime::getLastErrors();
    if (is_array($problems) && ($problems["warning_count"] > 0 || $problems["error_count"] > 0)) {
        return null;
    }
    return $dt->format("Y-m-d H:i:s");
}

function event_input() {
    return [
        "title"       => post_text("title"),
        "description" => post_text("description"),
        "event_type"  => post_text("event_type"),
        "topic"       => post_text("topic"),
        "location"    => post_text("location"),
        "event_date"  => post_text("event_date"),
        "capacity"    => post_text("capacity")
    ];
}

// $taken is how many members have already registered
function event_problems($f, $taken = 0) {
    $errors = [];

    $title_length = mb_strlen($f["title"], "UTF-8");
    $desc_length  = mb_strlen($f["description"], "UTF-8");
    $place_length = mb_strlen($f["location"], "UTF-8");

    if ($title_length < 3 || $title_length > 150) {
        $errors[] = "The title must be between 3 and 150 characters.";
    }
    if ($desc_length < 10 || $desc_length > 1000) {
        $errors[] = "The description must be between 10 and 1000 characters.";
    }
    if (!array_key_exists($f["event_type"], event_types())) {
        $errors[] = "Please choose a valid event type.";
    }
    if (!in_array($f["topic"], topic_list(), true)) {
        $errors[] = "Please choose a valid topic.";
    }
    if ($place_length < 2 || $place_length > 150) {
        $errors[] = "The location must be between 2 and 150 characters.";
    }
    if (parse_event_date($f["event_date"]) === null) {
        $errors[] = "Please choose a valid date and time.";
    }

    if ($f["capacity"] !== "") {
        if (!ctype_digit($f["capacity"]) || (int) $f["capacity"] < 1 || (int) $f["capacity"] > 1000) {
            $errors[] = "Capacity must be a whole number from 1 to 1000, or left empty for no limit.";
        } elseif ((int) $f["capacity"] < $taken) {
            $errors[] = "Capacity cannot be lower than the " . $taken . " members already registered.";
        }
    }
    return $errors;
}

// ---------------------------------------------------------------
// Resources: reading and checking the admin form
// ---------------------------------------------------------------

function resource_input() {
    return [
        "title"         => post_text("title"),
        "description"   => post_text("description"),
        "resource_type" => post_text("resource_type"),
        "topic"         => post_text("topic"),
        "url"           => post_text("url")
    ];
}

function resource_problems($f) {
    $errors = [];

    $title_length = mb_strlen($f["title"], "UTF-8");
    $desc_length  = mb_strlen($f["description"], "UTF-8");

    if ($title_length < 3 || $title_length > 150) {
        $errors[] = "The title must be between 3 and 150 characters.";
    }
    if ($desc_length < 10 || $desc_length > 500) {
        $errors[] = "The description must be between 10 and 500 characters.";
    }
    if (!array_key_exists($f["resource_type"], resource_types())) {
        $errors[] = "Please choose a valid resource type.";
    }
    if (!in_array($f["topic"], topic_list(), true)) {
        $errors[] = "Please choose a valid topic.";
    }
    if (strlen($f["url"]) > 255 || !preg_match('#^https?://#i', $f["url"]) || !filter_var($f["url"], FILTER_VALIDATE_URL)) {
        $errors[] = "Please enter a valid web address starting with http:// or https://.";
    }
    return $errors;
}
?>