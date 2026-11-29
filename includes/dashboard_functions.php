<?php
// Helper functions for the dashboard (Chapter 4: user-defined functions)

// One query that counts everything the stat cards and checklist need
function dashboard_counts($conn, $user_id) {
    $rows = fetch_rows(
        $conn,
        "SELECT
            (SELECT COUNT(*) FROM event_registrations r
               JOIN events e ON e.id = r.event_id
              WHERE r.user_id = ? AND r.status = 'registered' AND e.event_date >= NOW()) AS upcoming_events,
            (SELECT COUNT(*) FROM event_registrations
              WHERE user_id = ? AND status IN ('registered','attended')) AS joined_events,
            (SELECT COUNT(*) FROM forum_topics WHERE user_id = ?) AS topics,
            (SELECT COUNT(*) FROM forum_posts WHERE user_id = ?) AS replies,
            (SELECT COUNT(*) FROM mentorships WHERE mentee_id = ? AND status = 'accepted') AS my_mentors,
            (SELECT COUNT(*) FROM mentorships WHERE mentor_id = ? AND status = 'accepted') AS my_mentees,
            (SELECT COUNT(*) FROM mentorships WHERE mentor_id = ? AND status = 'pending') AS pending_requests",
        "iiiiiii",
        array_fill(0, 7, $user_id)
    );

    return array_map("intval", $rows[0]);
}

// The events this member has registered for, soonest first
function dashboard_my_events($conn, $user_id, $limit = 3) {
    return fetch_rows(
        $conn,
        "SELECT e.id, e.title, e.event_type, e.topic, e.location, e.event_date
           FROM event_registrations r
           JOIN events e ON e.id = r.event_id
          WHERE r.user_id = ? AND r.status = 'registered' AND e.event_date >= NOW()
          ORDER BY e.event_date ASC
          LIMIT ?",
        "ii",
        [$user_id, $limit]
    );
}

// Upcoming events the member has not joined yet, with their interests first
function dashboard_suggested_events($conn, $user_id, $interests, $limit = 3) {
    $rows = fetch_rows(
        $conn,
        "SELECT e.id, e.title, e.event_type, e.topic, e.location, e.event_date, e.capacity,
                (SELECT COUNT(*) FROM event_registrations r
                  WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken
           FROM events e
          WHERE e.event_date >= NOW()
            AND NOT EXISTS (SELECT 1 FROM event_registrations r2
                             WHERE r2.event_id = e.id AND r2.user_id = ? AND r2.status IN ('registered','attended'))
          ORDER BY e.event_date ASC
          LIMIT 20",
        "i",
        [$user_id]
    );

    // Keep only events that still have a free seat, and note which ones match
    $open = [];
    foreach ($rows as $row) {
        $full = ($row["capacity"] !== null && (int) $row["taken"] >= (int) $row["capacity"]);
        if (!$full) {
            $row["matches"] = in_array($row["topic"], $interests, true);
            $open[] = $row;
        }
    }

    // Matching events first, then the soonest
    usort($open, function ($a, $b) {
        return [(int) $b["matches"], strtotime($a["event_date"])] <=> [(int) $a["matches"], strtotime($b["event_date"])];
    });

    return array_slice($open, 0, $limit);
}

// Resources to continue (started) and resources to try (not started yet)
function dashboard_resources($conn, $user_id, $interests) {
    $rows = fetch_rows(
        $conn,
        "SELECT r.id, r.title, r.resource_type, r.topic, r.url, p.status AS my_status
           FROM resources r
           LEFT JOIN resource_progress p ON p.resource_id = r.id AND p.user_id = ?
          WHERE p.status IS NULL OR p.status = 'in_progress'
          ORDER BY r.created_at DESC, r.id DESC",
        "i",
        [$user_id]
    );

    $continue    = [];
    $recommended = [];

    foreach ($rows as $row) {
        if ($row["my_status"] === "in_progress") {
            $continue[] = $row;
        } else {
            $row["matches"] = in_array($row["topic"], $interests, true);
            $recommended[]  = $row;
        }
    }

    usort($recommended, function ($a, $b) {
        return (int) $b["matches"] <=> (int) $a["matches"];
    });

    return [
        "continue"    => array_slice($continue, 0, 3),
        "recommended" => array_slice($recommended, 0, 4)
    ];
}

// The most recently active discussions
function dashboard_discussions($conn, $limit = 4) {
    return fetch_rows(
        $conn,
        "SELECT t.id, t.title, t.created_at, u.full_name,
                (SELECT COUNT(*) FROM forum_posts p WHERE p.topic_id = t.id) AS replies,
                GREATEST(t.created_at, COALESCE((SELECT MAX(p2.created_at) FROM forum_posts p2 WHERE p2.topic_id = t.id), t.created_at)) AS last_activity
           FROM forum_topics t
           JOIN users u ON u.id = t.user_id
          ORDER BY last_activity DESC
          LIMIT ?",
        "i",
        [$limit]
    );
}

// The "getting started" checklist: [label, done, link]
function dashboard_checklist($user, $counts, $summary) {
    return [
        ["Add a profile picture",         !empty($user["avatar"]),                                 "profile.php"],
        ["Write a short bio",             trim((string) ($user["bio"] ?? "")) !== "",              "profile.php"],
        ["Choose your interests",         !empty(interests_to_array($user["interests"] ?? "")),    "profile.php"],
        ["Register for an event",         $counts["joined_events"] > 0,                            "events.php"],
        ["Complete a learning resource",  $summary["completed"] > 0,                               "resources.php"],
        ["Join the discussion",           ($counts["topics"] + $counts["replies"]) > 0,            "forum.php"]
    ];
}
?>