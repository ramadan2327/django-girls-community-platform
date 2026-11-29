<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/admin_functions.php";
start_secure_session();
require_admin($conn);

$c         = admin_counts($conn);
$monthly   = members_per_month($conn, 6);
$max_month = max(1, max($monthly));

$recent = fetch_rows(
    $conn,
    "SELECT id, full_name, email, member_type, role, avatar, created_at
       FROM users ORDER BY created_at DESC, id DESC LIMIT 5"
);

// The overview cards: label, value, note (Chapter 3: arrays)
$stats = [
    ["Members",             $c["members"],              $c["new_members"] . " joined in the last 30 days"],
    ["Mentors",             $c["mentors"],              $c["admins"] . " " . (($c["admins"] === 1) ? "admin" : "admins")],
    ["Upcoming events",     $c["upcoming_events"],      $c["events"] . " events in total"],
    ["Event sign-ups",      $c["registrations"],        $c["attended"] . " marked as attended"],
    ["Resources",           $c["resources"],            $c["completions"] . " completions"],
    ["Discussions",         $c["topics"],               $c["replies"] . " replies"],
    ["Mentorship requests", $c["mentorship_requests"],  $c["mentorships_accepted"] . " accepted"],
    ["Attendance rate",     pct($c["attended"], $c["registrations"]) . "%", "of event sign-ups"]
];

$page_title = "Admin";
$nav_active = "admin.php";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Admin panel</h1>
    <p>Manage members, events and learning content, and see how the community is doing.</p>
</div>

<?php echo admin_subnav("overview"); ?>

<section class="dash-stats dash-stats-4">
    <?php foreach ($stats as $stat): ?>
        <div class="stat-card">
            <span class="stat-label"><?php echo e($stat[0]); ?></span>
            <span class="stat-value"><?php echo e($stat[1]); ?></span>
            <span class="stat-note"><?php echo e($stat[2]); ?></span>
        </div>
    <?php endforeach; ?>
</section>

<section class="dash-grid dash-grid-even">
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

    <div class="panel">
        <h2>Quick actions</h2>
        <a class="btn" href="admin_events.php?new=1">Add an event</a>
        <a class="btn btn-outline-dark" href="admin_resources.php?new=1">Add a resource</a>
        <a class="btn btn-outline-dark" href="admin_users.php">Manage members</a>
        <a class="btn btn-outline-dark" href="admin_reports.php">View reports</a>
    </div>
</section>

<section class="panel">
    <h2>Newest members</h2>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr><th>Member</th><th>Type</th><th>Joined</th></tr>
            </thead>
            <tbody>
                <?php foreach ($recent as $m): ?>
                    <tr>
                        <td>
                            <div class="member-cell">
                                <?php echo avatar_html($m["full_name"], $m["avatar"], "avatar-sm"); ?>
                                <div>
                                    <strong><?php echo e($m["full_name"]); ?></strong>
                                    <span class="mini-meta"><?php echo e($m["email"]); ?></span>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge"><?php echo e(ucfirst($m["member_type"])); ?></span>
                            <?php if ($m["role"] === "admin"): ?>
                                <span class="badge badge-admin">Admin</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo e(date("j M Y", strtotime($m["created_at"]))); ?> (<?php echo e(time_ago($m["created_at"])); ?>)</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <a class="panel-link" href="admin_users.php">See all members &rarr;</a>
</section>

<?php require_once "includes/footer.php"; ?>