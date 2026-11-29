<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/event_functions.php";
require_once "includes/resource_functions.php";
require_once "includes/community_functions.php";
require_once "includes/dashboard_functions.php";
start_secure_session();
require_login();

// Never let the browser keep a copy of this private page
header("Cache-Control: no-store, no-cache, must-revalidate");

$user_id = (int) $_SESSION["user_id"];

// Load the member's profile
$rows = fetch_rows(
    $conn,
    "SELECT full_name, email, role, member_type, interests, bio, avatar, created_at FROM users WHERE id = ?",
    "i",
    [$user_id]
);
$user = $rows[0] ?? null;

// If the account no longer exists, end the session
if (!$user) {
    $_SESSION = [];
    session_destroy();
    header("Location: login.php");
    exit;
}

$interests = interests_to_array($user["interests"]);
$is_mentor = ($user["member_type"] === "mentor");
$types     = event_types();
$res_types = resource_types();

// Everything the dashboard shows, each from its own helper function
$counts      = dashboard_counts($conn, $user_id);
$summary     = progress_summary($conn, $user_id);
$my_events   = dashboard_my_events($conn, $user_id, 3);
$suggested   = dashboard_suggested_events($conn, $user_id, $interests, 3);
$learning    = dashboard_resources($conn, $user_id, $interests);
$discussions = dashboard_discussions($conn, 4);
$checklist   = dashboard_checklist($user, $counts, $summary);

$check_done    = count(array_filter($checklist, fn($item) => $item[1]));
$check_total   = count($checklist);
$check_percent = (int) round($check_done / $check_total * 100);

// Personalized values
$first_name = first_name($user["full_name"]);
$greeting   = get_greeting((int) date("G"));

// The four stat cards: label, value, note, link (Chapter 3: arrays)
$stats = [
    [
        "Upcoming events",
        $counts["upcoming_events"],
        ($counts["upcoming_events"] === 1) ? "event you registered for" : "events you registered for",
        "my_events.php"
    ],
    [
        "Training progress",
        $summary["percent"] . "%",
        $summary["completed"] . " of " . $summary["total"] . " resources done",
        "resources.php"
    ],
    [
        "Community posts",
        $counts["topics"] + $counts["replies"],
        $counts["topics"] . " discussions, " . $counts["replies"] . " replies",
        "forum.php"
    ],
    [
        $is_mentor ? "Your mentees" : "Your mentors",
        $is_mentor ? $counts["my_mentees"] : $counts["my_mentors"],
        $is_mentor ? "members you guide" : "people guiding you",
        "mentorship.php"
    ]
];

$page_title = "Dashboard";
require_once "includes/header.php";
?>

<section class="dash-welcome dash-hero">
    <?php echo avatar_html($user["full_name"], $user["avatar"]); ?>

    <div class="dash-hero-text">
        <p class="dash-date"><?php echo date("l, j F Y"); ?></p>
        <h1><?php echo e($greeting); ?>, <?php echo e($first_name); ?>!</h1>
        <p>
            <?php if ($is_mentor): ?>
                You are a mentor in the <?php echo SITE_NAME; ?> community. Thank you for guiding others.
            <?php else: ?>
                You are learning with <?php echo SITE_NAME; ?>. Here is what is happening for you today.
            <?php endif; ?>
        </p>

        <div class="dash-actions">
            <a class="btn" href="events.php">Browse events</a>
            <a class="btn btn-outline" href="resources.php">Learning resources</a>
            <a class="btn btn-outline" href="forum.php">Join the discussion</a>
        </div>
    </div>
</section>

<?php if ($counts["pending_requests"] > 0): ?>
    <div class="alert alert-info dash-alert">
        You have <strong><?php echo (int) $counts["pending_requests"]; ?></strong>
        mentorship <?php echo ($counts["pending_requests"] === 1) ? "request" : "requests"; ?> waiting for your answer.
        <a href="mentorship.php">Review now</a>
    </div>
<?php endif; ?>

<section class="dash-stats dash-stats-4">
    <?php foreach ($stats as $stat): ?>
        <a class="stat-card stat-link" href="<?php echo e($stat[3]); ?>">
            <span class="stat-label"><?php echo e($stat[0]); ?></span>
            <span class="stat-value"><?php echo e($stat[1]); ?></span>
            <span class="stat-note"><?php echo e($stat[2]); ?></span>
        </a>
    <?php endforeach; ?>
</section>

<section class="dash-grid">
    <div class="panel">
        <h2>Your training progress</h2>

        <div class="dash-progress-top">
            <strong><?php echo (int) $summary["percent"]; ?>%</strong>
            <span><?php echo (int) $summary["completed"]; ?> of <?php echo (int) $summary["total"]; ?> resources completed</span>
        </div>
        <div class="progress-bar" role="progressbar" aria-valuenow="<?php echo (int) $summary["percent"]; ?>" aria-valuemin="0" aria-valuemax="100">
            <span style="width: <?php echo (int) $summary["percent"]; ?>%"></span>
        </div>

        <h3 class="mini-heading">Continue learning</h3>

        <?php if (empty($learning["continue"])): ?>
            <p class="muted-text">Nothing in progress. Start a resource and it will appear here.</p>
        <?php else: ?>
            <ul class="mini-list">
                <?php foreach ($learning["continue"] as $res): ?>
                    <li class="mini-item">
                        <div class="mini-body">
                            <a class="mini-title" href="<?php echo e(safe_url($res["url"])); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($res["title"]); ?></a>
                            <div class="mini-tags">
                                <span class="badge"><?php echo e($res_types[$res["resource_type"]] ?? "Resource"); ?></span>
                                <span class="tag"><?php echo e($res["topic"]); ?></span>
                                <span class="status-chip status-progress">In progress</span>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <a class="panel-link" href="resources.php">Open the resource library &rarr;</a>
    </div>

    <div class="panel">
        <h2>Getting started</h2>

        <div class="dash-progress-top">
            <strong><?php echo $check_percent; ?>%</strong>
            <span><?php echo $check_done; ?> of <?php echo $check_total; ?> steps done</span>
        </div>
        <div class="progress-bar" role="progressbar" aria-valuenow="<?php echo $check_percent; ?>" aria-valuemin="0" aria-valuemax="100">
            <span style="width: <?php echo $check_percent; ?>%"></span>
        </div>

        <ul class="checklist">
            <?php foreach ($checklist as $item): ?>
                <li class="<?php echo $item[1] ? "done" : ""; ?>">
                    <span class="check-icon"><?php echo $item[1] ? "&#10003;" : ""; ?></span>
                    <?php if ($item[1]): ?>
                        <span><?php echo e($item[0]); ?></span>
                    <?php else: ?>
                        <a href="<?php echo e($item[2]); ?>"><?php echo e($item[0]); ?></a>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if ($check_done === $check_total): ?>
            <p class="all-done">Brilliant! You are a fully active member.</p>
        <?php endif; ?>
    </div>
</section>

<section class="dash-grid dash-grid-even">
    <div class="panel">
        <h2>My upcoming events</h2>

        <?php if (empty($my_events)): ?>
            <p class="muted-text">You have not registered for any upcoming events yet.</p>
            <a class="btn btn-sm" href="events.php">Browse events</a>
        <?php else: ?>
            <ul class="mini-list">
                <?php foreach ($my_events as $ev): ?>
                    <?php $stamp = strtotime($ev["event_date"]); ?>
                    <li class="mini-item">
                        <div class="mini-date">
                            <span class="event-month"><?php echo date("M", $stamp); ?></span>
                            <span class="mini-day"><?php echo date("j", $stamp); ?></span>
                        </div>
                        <div class="mini-body">
                            <a class="mini-title" href="my_events.php"><?php echo e($ev["title"]); ?></a>
                            <span class="mini-meta"><?php echo e(format_event_date($ev["event_date"])); ?> at <?php echo e(format_event_time($ev["event_date"])); ?></span>
                            <span class="mini-meta"><?php echo e($ev["location"]); ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="panel-link" href="my_events.php">See all my events &rarr;</a>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2>Events you may like</h2>

        <?php if (empty($suggested)): ?>
            <p class="muted-text">There are no other upcoming events with free seats right now. Check back soon.</p>
        <?php else: ?>
            <ul class="mini-list">
                <?php foreach ($suggested as $ev): ?>
                    <?php $stamp = strtotime($ev["event_date"]); ?>
                    <li class="mini-item">
                        <div class="mini-date">
                            <span class="event-month"><?php echo date("M", $stamp); ?></span>
                            <span class="mini-day"><?php echo date("j", $stamp); ?></span>
                        </div>
                        <div class="mini-body">
                            <a class="mini-title" href="events.php"><?php echo e($ev["title"]); ?></a>
                            <span class="mini-meta"><?php echo e(format_event_date($ev["event_date"])); ?> at <?php echo e(format_event_time($ev["event_date"])); ?></span>
                            <div class="mini-tags">
                                <span class="badge"><?php echo e($types[$ev["event_type"]] ?? "Event"); ?></span>
                                <span class="tag <?php echo $ev["matches"] ? "tag-match" : ""; ?>"><?php echo e($ev["topic"]); ?></span>
                                <?php if ($ev["matches"]): ?>
                                    <span class="match-note">Matches your interests</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="panel-link" href="events.php">See all events &rarr;</a>
        <?php endif; ?>
    </div>
</section>

<section class="dash-grid dash-grid-even">
    <div class="panel">
        <h2>Recommended for you</h2>

        <?php if (empty($learning["recommended"])): ?>
            <p class="muted-text">You have started or finished every resource. Well done!</p>
        <?php else: ?>
            <ul class="mini-list">
                <?php foreach ($learning["recommended"] as $res): ?>
                    <li class="mini-item">
                        <div class="mini-body">
                            <a class="mini-title" href="<?php echo e(safe_url($res["url"])); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($res["title"]); ?></a>
                            <div class="mini-tags">
                                <span class="badge"><?php echo e($res_types[$res["resource_type"]] ?? "Resource"); ?></span>
                                <span class="tag <?php echo $res["matches"] ? "tag-match" : ""; ?>"><?php echo e($res["topic"]); ?></span>
                                <?php if ($res["matches"]): ?>
                                    <span class="match-note">Matches your interests</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if (empty($interests)): ?>
            <p class="muted-text" style="margin-top: 14px;">Choose your interests on your profile to get better suggestions.</p>
        <?php endif; ?>

        <a class="panel-link" href="resources.php">See all resources &rarr;</a>
    </div>

    <div class="panel">
        <h2>Latest in the community</h2>

        <?php if (empty($discussions)): ?>
            <p class="muted-text">No discussions yet. Start the first one!</p>
            <a class="btn btn-sm" href="forum.php">Go to the community</a>
        <?php else: ?>
            <ul class="mini-list">
                <?php foreach ($discussions as $d): ?>
                    <li class="mini-item">
                        <div class="mini-body">
                            <a class="mini-title" href="topic.php?id=<?php echo (int) $d["id"]; ?>"><?php echo e($d["title"]); ?></a>
                            <span class="mini-meta">
                                by <?php echo e($d["full_name"]); ?> &middot;
                                <?php echo (int) $d["replies"]; ?> <?php echo ((int) $d["replies"] === 1) ? "reply" : "replies"; ?> &middot;
                                <?php echo e(time_ago($d["last_activity"])); ?>
                            </span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a class="panel-link" href="forum.php">Visit the community &rarr;</a>
        <?php endif; ?>
    </div>
</section>

<?php require_once "includes/footer.php"; ?>