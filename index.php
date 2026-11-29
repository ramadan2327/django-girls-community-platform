<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/community_functions.php";
require_once "includes/event_functions.php";
start_secure_session();

$logged_in = is_logged_in();

// Community numbers shown to everyone
$counts = fetch_rows(
    $conn,
    "SELECT
        (SELECT COUNT(*) FROM users) AS members,
        (SELECT COUNT(*) FROM events WHERE event_date >= NOW()) AS events,
        (SELECT COUNT(*) FROM resources) AS resources,
        (SELECT COUNT(*) FROM forum_topics) AS topics"
);
$counts = array_map("intval", $counts[0]);

$stats = [
    "Members"            => $counts["members"],
    "Upcoming events"    => $counts["events"],
    "Learning resources" => $counts["resources"],
    "Discussions"        => $counts["topics"]
];

// What members can do, stored in an associative array: title => text (Chapter 3)
$features = [
    "Events and workshops" => "Register for workshops, training sessions and meetups, and keep track of the ones you attend.",
    "Learning resources"   => "A library of tutorials and guides, with a progress bar that shows how far you have come.",
    "Community"            => "Ask questions, share ideas and learn alongside other members on the discussion board.",
    "Mentorship"           => "Connect with experienced developers who can guide you, or become a mentor yourself."
];

// The next three events, visible to everyone
$upcoming = fetch_rows(
    $conn,
    "SELECT id, title, event_type, topic, location, event_date
       FROM events WHERE event_date >= NOW() ORDER BY event_date ASC LIMIT 3"
);
$types       = event_types();
$events_link = $logged_in ? "events.php" : "login.php";

$page_title = "Home";
require_once "includes/header.php";
?>

<section class="hero">
    <h1>Welcome to <?php echo SITE_NAME; ?></h1>
    <p>A community that helps women learn to code and build their first web applications.</p>

    <?php if ($logged_in): ?>
        <p>Welcome back, <strong><?php echo e(first_name($_SESSION["full_name"] ?? "")); ?></strong>.</p>
        <a class="btn" href="dashboard.php">Go to your dashboard</a>
    <?php else: ?>
        <a class="btn" href="signup.php">Create an account</a>
        <a class="btn btn-outline" href="login.php">Log in</a>
    <?php endif; ?>
</section>

<section class="dash-stats dash-stats-4 home-stats">
    <?php foreach ($stats as $label => $value): ?>
        <div class="stat-card">
            <span class="stat-label"><?php echo e($label); ?></span>
            <span class="stat-value"><?php echo (int) $value; ?></span>
        </div>
    <?php endforeach; ?>
</section>

<h2 class="section-title">Everything you need to grow</h2>

<section class="features features-4">
    <?php foreach ($features as $title => $text): ?>
        <div class="feature-card">
            <h3><?php echo e($title); ?></h3>
            <p><?php echo e($text); ?></p>
        </div>
    <?php endforeach; ?>
</section>

<?php if (!empty($upcoming)): ?>
    <h2 class="section-title">Coming up</h2>

    <section class="panel">
        <ul class="mini-list">
            <?php foreach ($upcoming as $ev): ?>
                <?php $stamp = strtotime($ev["event_date"]); ?>
                <li class="mini-item">
                    <div class="mini-date">
                        <span class="event-month"><?php echo date("M", $stamp); ?></span>
                        <span class="mini-day"><?php echo date("j", $stamp); ?></span>
                    </div>
                    <div class="mini-body">
                        <a class="mini-title" href="<?php echo e($events_link); ?>"><?php echo e($ev["title"]); ?></a>
                        <span class="mini-meta"><?php echo e(format_event_date($ev["event_date"])); ?> at <?php echo e(format_event_time($ev["event_date"])); ?>, <?php echo e($ev["location"]); ?></span>
                        <div class="mini-tags">
                            <span class="badge"><?php echo e($types[$ev["event_type"]] ?? "Event"); ?></span>
                            <span class="tag"><?php echo e($ev["topic"]); ?></span>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>

        <a class="panel-link" href="<?php echo e($events_link); ?>">
            <?php echo $logged_in ? "See all events" : "Log in to register"; ?> &rarr;
        </a>
    </section>
<?php endif; ?>

<?php if (!$logged_in): ?>
    <section class="cta-band">
        <h2>Ready to join?</h2>
        <p>Create a free account to register for events, track your learning and meet a mentor.</p>
        <a class="btn" href="signup.php">Create an account</a>
    </section>
<?php endif; ?>

<?php require_once "includes/footer.php"; ?>