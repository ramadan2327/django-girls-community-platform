<?php
// Helper functions for the discussion board and mentorship
// (Chapter 4: user-defined functions)

// ---------------------------------------------------------------
// Small database helpers
// ---------------------------------------------------------------

// Run a SELECT and return every row as an associative array
function fetch_rows($conn, $sql, $types = "", $values = []) {
    $stmt = mysqli_prepare($conn, $sql);
    if ($types !== "") {
        mysqli_stmt_bind_param($stmt, $types, ...$values);
    }
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    return $rows;
}

// Run an INSERT, UPDATE or DELETE
function execute_statement($conn, $sql, $types, $values) {
    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, $types, ...$values);
    $ok     = mysqli_stmt_execute($stmt);
    $result = [
        "ok"        => $ok,
        "affected"  => mysqli_stmt_affected_rows($stmt),
        "insert_id" => mysqli_stmt_insert_id($stmt)
    ];
    mysqli_stmt_close($stmt);
    return $result;
}

// ---------------------------------------------------------------
// General helpers
// ---------------------------------------------------------------

// Read a text value from the address bar (always returns a string)
function get_text($key, $max = 60) {
    $value = $_GET[$key] ?? "";
    return is_string($value) ? mb_substr(trim($value), 0, $max, "UTF-8") : "";
}

// Read a text value from a submitted form (always returns a string)
function post_text($key) {
    $value = $_POST[$key] ?? "";
    return is_string($value) ? trim($value) : "";
}

function user_is_admin($conn, $user_id) {
    $rows = fetch_rows($conn, "SELECT role FROM users WHERE id = ?", "i", [$user_id]);
    return !empty($rows) && $rows[0]["role"] === "admin";
}

// Small badges shown next to a name
function role_badges($member_type, $role) {
    $html = "";
    if ($role === "admin") {
        $html .= '<span class="badge badge-admin">Admin</span>';
    }
    if ($member_type === "mentor") {
        $html .= '<span class="badge">Mentor</span>';
    }
    return $html;
}

// "5 minutes ago", "2 days ago"
function time_ago($datetime) {
    $seconds = time() - strtotime($datetime);
    if ($seconds < 60) {
        return "just now";
    }

    $units = [
        [31536000, "year"],
        [2592000, "month"],
        [604800, "week"],
        [86400, "day"],
        [3600, "hour"],
        [60, "minute"]
    ];

    foreach ($units as $unit) {
        if ($seconds >= $unit[0]) {
            $count = (int) floor($seconds / $unit[0]);
            return $count . " " . $unit[1] . ($count > 1 ? "s" : "") . " ago";
        }
    }
    return "just now";
}

// Page number links under a list
function pagination_html($page, $pages, $file, $params = []) {
    if ($pages <= 1) {
        return "";
    }

    $html = '<nav class="pagination" aria-label="Pages">';
    for ($i = 1; $i <= $pages; $i++) {
        $query = http_build_query(array_merge($params, ($i > 1) ? ["page" => $i] : []));
        $url   = $file . ($query !== "" ? "?" . $query : "");
        $class = ($i === $page) ? ' class="active"' : "";
        $html .= '<a href="' . e($url) . '"' . $class . '>' . $i . '</a>';
    }
    return $html . '</nav>';
}

// Stop people posting more than once every 10 seconds (spam protection)
function post_too_fast() {
    return isset($_SESSION["last_post"]) && (time() - $_SESSION["last_post"]) < 10;
}

function mark_posted() {
    $_SESSION["last_post"] = time();
}

// The two tabs shown at the top of the community pages
function community_subnav($active) {
    $tabs = [
        "forum"      => ["Discussion board", "forum.php"],
        "mentorship" => ["Mentorship", "mentorship.php"]
    ];

    $html = '<nav class="subnav">';
    foreach ($tabs as $key => $tab) {
        $class = ($key === $active) ? ' class="active"' : "";
        $html .= '<a href="' . e($tab[1]) . '"' . $class . '>' . e($tab[0]) . '</a>';
    }
    return $html . '</nav>';
}

// ---------------------------------------------------------------
// Discussion board
// ---------------------------------------------------------------

function topic_problems($title, $body) {
    $problems = [];
    $title_length = mb_strlen($title, "UTF-8");
    $body_length  = mb_strlen($body, "UTF-8");

    if ($title_length < 3 || $title_length > 150) {
        $problems[] = "The title must be between 3 and 150 characters.";
    }
    if ($body_length < 5 || $body_length > 2000) {
        $problems[] = "Your message must be between 5 and 2000 characters.";
    }
    return $problems;
}

function reply_problems($body) {
    $problems = [];
    $length   = mb_strlen($body, "UTF-8");

    if ($length < 2 || $length > 2000) {
        $problems[] = "Your reply must be between 2 and 2000 characters.";
    }
    return $problems;
}

// Returns the new topic's id, or 0 if saving failed
function create_topic($conn, $user_id, $title, $body) {
    $result = execute_statement(
        $conn,
        "INSERT INTO forum_topics (user_id, title, body) VALUES (?, ?, ?)",
        "iss",
        [$user_id, $title, $body]
    );
    return $result["ok"] ? (int) $result["insert_id"] : 0;
}

function add_reply($conn, $topic_id, $user_id, $body) {
    $result = execute_statement(
        $conn,
        "INSERT INTO forum_posts (topic_id, user_id, body) VALUES (?, ?, ?)",
        "iis",
        [$topic_id, $user_id, $body]
    );
    return $result["ok"];
}

// A small "Delete" button that asks "are you sure?" first. It posts back to the same page.
function forum_delete_form($action, $item_id, $label, $confirm) {
    return '<form method="POST" class="inline-form" onsubmit="return confirm(\'' . e($confirm) . '\');">'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="item_id" value="' . (int) $item_id . '">'
        . '<button type="submit" class="link-danger">' . e($label) . '</button>'
        . '</form>';
}

// ---------------------------------------------------------------
// Mentorship
// ---------------------------------------------------------------

// Text and style for a request status
function mentorship_label($status) {
    if ($status === "accepted") {
        return ["Accepted", "status-done"];
    }
    if ($status === "declined") {
        return ["Declined", "status-cancelled"];
    }
    return ["Pending", "status-progress"];
}

// A small form with one button (cancel, accept or decline)
function mentorship_action_form($action, $request_id, $label, $button_class) {
    return '<form method="POST" action="mentorship.php" class="inline-form">'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="request_id" value="' . (int) $request_id . '">'
        . '<button type="submit" class="' . e($button_class) . '">' . e($label) . '</button>'
        . '</form>';
}

// A learner asks a mentor for help. Returns ["ok" => true] or ["ok" => false, "error" => message]
function request_mentorship($conn, $mentee_id, $mentor_id, $message) {
    $max_pending = 3;
    $length      = mb_strlen($message, "UTF-8");

    if ($mentee_id === $mentor_id) {
        return ["ok" => false, "error" => "You cannot request yourself as a mentor."];
    }
    if ($length < 10 || $length > 300) {
        return ["ok" => false, "error" => "Your message must be between 10 and 300 characters."];
    }

    // The person must really be a mentor
    $mentor = fetch_rows($conn, "SELECT id FROM users WHERE id = ? AND member_type = 'mentor'", "i", [$mentor_id]);
    if (empty($mentor)) {
        return ["ok" => false, "error" => "That member is not a mentor."];
    }

    // Have they asked this mentor before?
    $existing = fetch_rows(
        $conn,
        "SELECT id, status FROM mentorships WHERE mentee_id = ? AND mentor_id = ?",
        "ii",
        [$mentee_id, $mentor_id]
    );
    $existing = $existing[0] ?? null;

    if ($existing && in_array($existing["status"], ["pending", "accepted"], true)) {
        return ["ok" => false, "error" => "You already have a request with this mentor."];
    }

    // Limit open requests so nobody can flood the mentors
    $pending = fetch_rows(
        $conn,
        "SELECT COUNT(*) AS total FROM mentorships WHERE mentee_id = ? AND status = 'pending'",
        "i",
        [$mentee_id]
    );
    if ((int) $pending[0]["total"] >= $max_pending) {
        return ["ok" => false, "error" => "You can have at most " . $max_pending . " pending requests at a time."];
    }

    if ($existing) {
        // The mentor declined before, so reopen the old request with the new message
        $result = execute_statement(
            $conn,
            "UPDATE mentorships SET message = ?, status = 'pending', created_at = NOW() WHERE id = ?",
            "si",
            [$message, $existing["id"]]
        );
    } else {
        $result = execute_statement(
            $conn,
            "INSERT INTO mentorships (mentee_id, mentor_id, message) VALUES (?, ?, ?)",
            "iis",
            [$mentee_id, $mentor_id, $message]
        );
    }

    if (!$result["ok"]) {
        return ["ok" => false, "error" => "Something went wrong. Please try again."];
    }
    return ["ok" => true];
}

// A mentor accepts or declines a request made to them
function respond_to_request($conn, $mentor_id, $request_id, $decision) {
    $status = ($decision === "accept") ? "accepted" : "declined";

    $result = execute_statement(
        $conn,
        "UPDATE mentorships SET status = ? WHERE id = ? AND mentor_id = ? AND status = 'pending'",
        "sii",
        [$status, $request_id, $mentor_id]
    );

    if (!$result["ok"] || $result["affected"] < 1) {
        return ["ok" => false, "error" => "That request is no longer waiting for an answer."];
    }
    return ["ok" => true];
}

// A learner takes back a request that has not been answered yet
function cancel_request($conn, $mentee_id, $request_id) {
    $result = execute_statement(
        $conn,
        "DELETE FROM mentorships WHERE id = ? AND mentee_id = ? AND status = 'pending'",
        "ii",
        [$request_id, $mentee_id]
    );

    if (!$result["ok"] || $result["affected"] < 1) {
        return ["ok" => false, "error" => "You can only cancel a request that is still pending."];
    }
    return ["ok" => true];
}
?>