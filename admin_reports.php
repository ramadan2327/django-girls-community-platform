<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/admin_functions.php";
start_secure_session();
require_admin($conn);

$c         = admin_counts($conn);
$monthly   = members_per_month($conn, 6);
$max_month = max(1, max($monthly));

// How many members are engaged in each way
$engaged = fetch_rows(
    $conn,
    "SELECT
        (SELECT COUNT(DISTINCT user_id) FROM event_registrations WHERE status IN ('registered','attended')) AS joined_events,
        (SELECT COUNT(DISTINCT user_id) FROM resource_progress WHERE status = 'completed') AS learners,
        (SELECT COUNT(DISTINCT user_id) FROM (SELECT user_id FROM forum_topics UNION SELECT user_id FROM forum_posts) x) AS posters"
);
$engaged = array_map("intval", $engaged[0]);

$rates = [
    ["Joined an event",         $engaged["joined_events"]],
    ["Completed a resource",    $engaged["learners"]],
    ["Posted in the community", $engaged["posters"]]
];

// Which topics members are interested in
$topic_counts = [];
foreach (topic_list() as $topic) {
    $row = fetch_rows($conn, "SELECT COUNT(*) AS total FROM users WHERE FIND_IN_SET(?, interests) > 0", "s", [$topic]);
    $topic_counts[$topic] = (int) $row[0]["total"];
}
$max_topic = max(1, max($topic_counts));

// Participation in the most recent events
$events = fetch_rows(
    $conn,
    "SELECT e.id, e.title, e.event_date, e.capacity,
            (SELECT COUNT(*) FROM event_registrations r
              WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken,
            (SELECT COUNT(*) FROM event_registrations r
              WHERE r.event_id = e.id AND r.status = 'attended') AS attended
       FROM events e
      ORDER BY e.event_date DESC
      LIMIT 15"
);

// The resources members finish most
$top_resources = fetch_rows(
    $conn,
    "SELECT r.title, r.topic,
            COUNT(p.id) AS started,
            COALESCE(SUM(p.status = 'completed'), 0) AS completed
       FROM resources r
       LEFT JOIN resource_progress p ON p.resource_id = r.id
      GROUP BY r.id, r.title, r.topic
      ORDER BY completed DESC, started DESC, r.title
      LIMIT 5"
);

// The five most active members
$active = fetch_rows(
    $conn,
    "SELECT * FROM (
        SELECT u.full_name, u.email,
               (SELECT COUNT(*) FROM event_registrations r WHERE r.user_id = u.id AND r.status IN ('registered','attended')) AS events_joined,
               (SELECT COUNT(*) FROM resource_progress p WHERE p.user_id = u.id AND p.status = 'completed') AS completed,
               (SELECT COUNT(*) FROM forum_topics t WHERE t.user_id = u.id) + (SELECT COUNT(*) FROM forum_posts f WHERE f.user_id = u.id) AS posts
          FROM users u
     ) activity
     ORDER BY (events_joined + completed + posts) DESC, full_name
     LIMIT 5"
);

// Mentorship requests by status
$mentor_rows = fetch_rows($conn, "SELECT status, COUNT(*) AS total FROM mentorships GROUP BY status");
$mentor      = ["pending" => 0, "accepted" => 0, "declined" => 0];
foreach ($mentor_rows as $row) {
    $mentor[$row["status"]] = (int) $row["total"];
}

$exports = [
    "members"   => "Members",
    "events"    => "Event participation",
    "resources" => "Resources"
];

$page_title = "Reports";
$nav_active = "admin.php";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Reports and analytics</h1>
    <p>How members are engaging with events, learning and the community.</p>
</div>

<?php echo admin_subnav("reports"); ?>

<div class="toolbar no-print">
    <div class="toolbar-actions">
        <?php foreach ($exports as $key => $label): ?>
            <a class="btn btn-sm btn-outline-dark" href="admin_export.php?report=<?php echo e($key); ?>">Download <?php echo e(strtolower($label)); ?> (CSV)</a>
        <?php endforeach; ?>
    </div>
    <button type="button" class="btn btn-sm" onclick="window.print();">Print this report</button>
</div>

<section class="dash-stats dash-stats-4">
    <div class="stat-card">
        <span class="stat-label">Members</span>
        <span class="stat-value"><?php echo (int) $c["members"]; ?></span>
        <span class="stat-note"><?php echo (int) $c["new_members"]; ?> in the last 30 days</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Event sign-ups</span>
        <span class="stat-value"><?php echo (int) $c["registrations"]; ?></span>
        <span class="stat-note"><?php echo pct($c["attended"], $c["registrations"]); ?>% attended</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Resources completed</span>
        <span class="stat-value"><?php echo (int) $c["completions"]; ?></span>
        <span class="stat-note">across <?php echo (int) $c["resources"]; ?> resources</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Community posts</span>
        <span class="stat-value"><?php echo (int) ($c["topics"] + $c["replies"]); ?></span>
        <span class="stat-note"><?php echo (int) $c["topics"]; ?> discussions</span>
    </div>
</section>

<section class="dash-grid dash-grid-even">
    <div class="panel">
        <h2>Member engagement</h2>
        <p class="muted-text">Share of all <?php echo (int) $c["members"]; ?> members who have taken part.</p>
        <?php foreach ($rates as $rate): ?>
            <?php $percent = pct($rate[1], $c["members"]); ?>
            <div class="bar-row">
                <span><?php echo e($rate[0]); ?></span>
                <?php echo bar_html($percent, 100); ?>
                <span class="bar-value"><?php echo $percent; ?>%</span>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="panel">
        <h2>New members per month</h2>
        <?php foreach ($monthly as $label => $total): ?>
            <div class="bar-row">
                <span><?php echo e($label); ?></span>
                <?php echo bar_html($total, $max_month); ?>
                <span class="bar-value"><?php echo (int) $total; ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="dash-grid dash-grid-even">
    <div class="panel">
        <h2>Most popular interests</h2>
        <?php foreach ($topic_counts as $topic => $total): ?>
            <div class="bar-row">
                <span><?php echo e($topic); ?></span>
                <?php echo bar_html($total, $max_topic); ?>
                <span class="bar-value"><?php echo (int) $total; ?></span>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="panel">
        <h2>Mentorship</h2>
        <p class="muted-text"><?php echo (int) $c["mentors"]; ?> mentors and <?php echo (int) $c["mentorship_requests"]; ?> requests so far.</p>
        <?php foreach ($mentor as $status => $total): ?>
            <div class="bar-row">
                <span><?php echo e(ucfirst($status)); ?></span>
                <?php echo bar_html($total, max(1, $c["mentorship_requests"])); ?>
                <span class="bar-value"><?php echo (int) $total; ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="panel">
    <h2>Event participation</h2>

    <?php if (empty($events)): ?>
        <p class="muted-text">No events yet.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Date</th>
                        <th class="num">Registered</th>
                        <th class="num">Attended</th>
                        <th class="num">Seats filled</th>
                        <th class="num">Attendance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($events as $ev): ?>
                        <tr>
                            <td><?php echo e($ev["title"]); ?></td>
                            <td><?php echo e(date("j M Y", strtotime($ev["event_date"]))); ?></td>
                            <td class="num"><?php echo (int) $ev["taken"]; ?></td>
                            <td class="num"><?php echo (int) $ev["attended"]; ?></td>
                            <td class="num">
                                <?php echo ($ev["capacity"] === null) ? "No limit" : pct($ev["taken"], $ev["capacity"]) . "%"; ?>
                            </td>
                            <td class="num"><?php echo ((int) $ev["taken"] > 0) ? pct($ev["attended"], $ev["taken"]) . "%" : "-"; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="dash-grid dash-grid-even" style="margin-top: 20px;">
    <div class="panel">
        <h2>Top resources</h2>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Resource</th><th class="num">Started</th><th class="num">Completed</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($top_resources as $res): ?>
                        <tr>
                            <td><?php echo e($res["title"]); ?></td>
                            <td class="num"><?php echo (int) $res["started"]; ?></td>
                            <td class="num"><?php echo (int) $res["completed"]; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <h2>Most active members</h2>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>Member</th><th class="num">Events</th><th class="num">Resources</th><th class="num">Posts</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($active as $m): ?>
                        <tr>
                            <td><?php echo e($m["full_name"]); ?></td>
                            <td class="num"><?php echo (int) $m["events_joined"]; ?></td>
                            <td class="num"><?php echo (int) $m["completed"]; ?></td>
                            <td class="num"><?php echo (int) $m["posts"]; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<p class="report-note">Report generated on <?php echo date("j F Y, g:i A"); ?>.</p>

<?php require_once "includes/footer.php"; ?>