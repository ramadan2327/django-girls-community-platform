<?php
// Helper functions for the resources library and training progress
// (Chapter 4: user-defined functions)

// The kinds of resource: value stored in the database => label shown to members
function resource_types() {
    return [
        "tutorial" => "Tutorial",
        "article"  => "Article",
        "video"    => "Video",
        "document" => "Document"
    ];
}

// Only allow web addresses that start with http:// or https://
function safe_url($url) {
    return preg_match('#^https?://#i', (string) $url) ? $url : "#";
}

// Read and clean the topic, type and search words from the address bar or a form
function resource_filters_from($source) {
    $topic = $source["topic"] ?? "all";
    $type  = $source["type"] ?? "all";
    $q     = $source["q"] ?? "";

    if (!is_string($topic) || ($topic !== "all" && !in_array($topic, topic_list(), true))) {
        $topic = "all";
    }
    if (!is_string($type) || ($type !== "all" && !array_key_exists($type, resource_types()))) {
        $type = "all";
    }
    $q = is_string($q) ? mb_substr(trim($q), 0, 60, "UTF-8") : "";

    return ["topic" => $topic, "type" => $type, "q" => $q];
}

// Build the link to the resources page with the chosen filters
function resource_url($filters, $extra = []) {
    $params = [];

    if ($filters["topic"] !== "all") {
        $params["topic"] = $filters["topic"];
    }
    if ($filters["type"] !== "all") {
        $params["type"] = $filters["type"];
    }
    if ($filters["q"] !== "") {
        $params["q"] = $filters["q"];
    }

    $params = array_merge($params, $extra);
    $query  = http_build_query($params);

    return "resources.php" . ($query !== "" ? "?" . $query : "");
}

// Label and style for a member's progress on one resource
function resource_status_label($status) {
    if ($status === "completed") {
        return ["Completed", "status-done"];
    }
    if ($status === "in_progress") {
        return ["In progress", "status-progress"];
    }
    return ["Not started", "status-todo"];
}

// A small form with one button (start, complete or reset). It remembers the filters.
function resource_action_form($action, $resource_id, $label, $button_class, $filters) {
    return '<form method="POST" action="resources.php" class="inline-form">'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="resource_id" value="' . (int) $resource_id . '">'
        . '<input type="hidden" name="topic" value="' . e($filters["topic"]) . '">'
        . '<input type="hidden" name="type" value="' . e($filters["type"]) . '">'
        . '<input type="hidden" name="q" value="' . e($filters["q"]) . '">'
        . '<button type="submit" class="' . e($button_class) . '">' . e($label) . '</button>'
        . '</form>';
}

// Save a member's progress. $action is "start", "complete" or "reset".
// Returns ["ok" => true] or ["ok" => false, "error" => message]
function set_resource_progress($conn, $user_id, $resource_id, $action) {

    // Does this resource exist?
    $stmt = mysqli_prepare($conn, "SELECT id FROM resources WHERE id = ?");
    mysqli_stmt_bind_param($stmt, "i", $resource_id);
    mysqli_stmt_execute($stmt);
    $found = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$found) {
        return ["ok" => false, "error" => "That resource no longer exists."];
    }

    if ($action === "reset") {
        $stmt = mysqli_prepare($conn, "DELETE FROM resource_progress WHERE user_id = ? AND resource_id = ?");
        mysqli_stmt_bind_param($stmt, "ii", $user_id, $resource_id);
    } else {
        $status = ($action === "complete") ? "completed" : "in_progress";

        // One row per member and resource: add it, or update it if it exists
        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO resource_progress (user_id, resource_id, status) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE status = ?"
        );
        mysqli_stmt_bind_param($stmt, "iiss", $user_id, $resource_id, $status, $status);
    }

    $saved = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    if (!$saved) {
        return ["ok" => false, "error" => "Something went wrong. Please try again."];
    }
    return ["ok" => true];
}

// Totals for the training progress bar (the dashboard uses this too)
function progress_summary($conn, $user_id) {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            (SELECT COUNT(*) FROM resources) AS total,
            (SELECT COUNT(*) FROM resource_progress WHERE user_id = ? AND status = 'completed') AS completed,
            (SELECT COUNT(*) FROM resource_progress WHERE user_id = ? AND status = 'in_progress') AS started"
    );
    mysqli_stmt_bind_param($stmt, "ii", $user_id, $user_id);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    $total     = (int) $row["total"];
    $completed = (int) $row["completed"];
    $started   = (int) $row["started"];
    $percent   = ($total > 0) ? (int) round($completed / $total * 100) : 0;

    return ["total" => $total, "completed" => $completed, "started" => $started, "percent" => $percent];
}
?>