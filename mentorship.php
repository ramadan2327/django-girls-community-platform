<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/event_functions.php";
require_once "includes/community_functions.php";
start_secure_session();
require_login();

// Never let the browser keep a copy of this page
header("Cache-Control: no-store, no-cache, must-revalidate");

$user_id = (int) $_SESSION["user_id"];

$errors       = [];
$open_mentor  = 0;
$form_message = "";

// Send, cancel, accept or decline a request (the buttons post to this page)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = post_text("action");

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";

    } elseif ($action === "request") {
        $mentor_id    = (int) post_text("mentor_id");
        $form_message = post_text("message");

        if (post_too_fast()) {
            $errors[] = "Please wait a few seconds before sending another request.";
            $open_mentor = $mentor_id;
        } else {
            $result = request_mentorship($conn, $user_id, $mentor_id, $form_message);

            if ($result["ok"]) {
                mark_posted();
                header("Location: mentorship.php?done=requested");
                exit;
            }
            $errors[]    = $result["error"];
            $open_mentor = $mentor_id;
        }

    } elseif ($action === "cancel") {
        $result = cancel_request($conn, $user_id, (int) post_text("request_id"));

        if ($result["ok"]) {
            header("Location: mentorship.php?done=cancelled");
            exit;
        }
        $errors[] = $result["error"];

    } elseif ($action === "accept" || $action === "decline") {
        $result = respond_to_request($conn, $user_id, (int) post_text("request_id"), $action);

        if ($result["ok"]) {
            header("Location: mentorship.php?done=" . $action . "ed");
            exit;
        }
        $errors[] = $result["error"];

    } else {
        $errors[] = "That request was not valid.";
    }
}

$me        = fetch_rows($conn, "SELECT member_type FROM users WHERE id = ?", "i", [$user_id]);
$is_mentor = !empty($me) && $me[0]["member_type"] === "mentor";
$interests = my_interests($conn, $user_id);

// Every mentor except me, with my request status for each
$mentors = fetch_rows(
    $conn,
    "SELECT u.id, u.full_name, u.avatar, u.bio, u.interests, m.id AS request_id, m.status AS request_status
       FROM users u
       LEFT JOIN mentorships m ON m.mentor_id = u.id AND m.mentee_id = ?
      WHERE u.member_type = 'mentor' AND u.id <> ?
      ORDER BY u.full_name",
    "ii",
    [$user_id, $user_id]
);

// Work out how many interests I share with each mentor, then put the best matches first
foreach ($mentors as &$m) {
    $m["tags"]   = interests_to_array($m["interests"]);
    $m["shared"] = count(array_intersect($m["tags"], $interests));
}
unset($m);

usort($mentors, function ($a, $b) {
    return [$b["shared"], $a["full_name"]] <=> [$a["shared"], $b["full_name"]];
});

// Requests I have sent
$outgoing = fetch_rows(
    $conn,
    "SELECT m.id, m.message, m.status, m.created_at, u.full_name, u.email, u.avatar
       FROM mentorships m
       JOIN users u ON u.id = m.mentor_id
      WHERE m.mentee_id = ?
      ORDER BY m.created_at DESC",
    "i",
    [$user_id]
);

// Requests other members have sent to me, waiting ones first
$incoming = fetch_rows(
    $conn,
    "SELECT m.id, m.message, m.status, m.created_at, u.full_name, u.email, u.avatar, u.interests
       FROM mentorships m
       JOIN users u ON u.id = m.mentee_id
      WHERE m.mentor_id = ?
      ORDER BY FIELD(m.status, 'pending', 'accepted', 'declined'), m.created_at DESC",
    "i",
    [$user_id]
);

$my_mentors = array_filter($outgoing, fn($r) => $r["status"] === "accepted");
$my_mentees = array_filter($incoming, fn($r) => $r["status"] === "accepted");

$stats = [
    "Mentors available" => count($mentors),
    "Your mentors"      => count($my_mentors),
    "Your mentees"      => count($my_mentees)
];

$messages = [
    "requested" => "Your request has been sent. You will see the answer here.",
    "cancelled" => "Your request has been cancelled.",
    "accepted"  => "You accepted the request. Their contact details are now shown below.",
    "declined"  => "You declined the request."
];
$done = get_text("done", 20);

$page_title = "Mentorship";
$nav_active = "forum.php";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Mentorship</h1>
    <p>Learn from experienced developers, or guide someone who is just starting out.</p>
</div>

<?php echo community_subnav("mentorship"); ?>

<?php if (isset($messages[$done])): ?>
    <div class="alert alert-success"><?php echo e($messages[$done]); ?></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?php echo e($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="dash-stats">
    <?php foreach ($stats as $label => $value): ?>
        <div class="stat-card">
            <span class="stat-label"><?php echo e($label); ?></span>
            <span class="stat-value"><?php echo (int) $value; ?></span>
        </div>
    <?php endforeach; ?>
</section>

<?php if ($is_mentor || !empty($incoming)): ?>
    <h2 class="section-title" style="margin-top: 8px;">Requests from members</h2>

    <?php if (empty($incoming)): ?>
        <div class="empty-state">
            <p>No one has asked you for mentorship yet. Add a bio and your interests on your profile so learners can find you.</p>
            <a class="btn btn-sm" href="profile.php">Update my profile</a>
        </div>
    <?php else: ?>
        <div class="mentor-grid">
            <?php foreach ($incoming as $req): ?>
                <?php $label = mentorship_label($req["status"]); ?>
                <article class="mentor-card">
                    <div class="mentor-head">
                        <?php echo avatar_html($req["full_name"], $req["avatar"], "avatar-sm"); ?>
                        <div>
                            <h3><?php echo e($req["full_name"]); ?></h3>
                            <span class="post-time"><?php echo e(time_ago($req["created_at"])); ?></span>
                        </div>
                    </div>

                    <p class="request-quote"><?php echo nl2br(e($req["message"])); ?></p>

                    <?php $their_tags = interests_to_array($req["interests"]); ?>
                    <?php if (!empty($their_tags)): ?>
                        <ul class="tag-list">
                            <?php foreach ($their_tags as $tag): ?>
                                <li class="tag <?php echo in_array($tag, $interests, true) ? "tag-match" : ""; ?>"><?php echo e($tag); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <div class="mentor-footer">
                        <?php if ($req["status"] === "pending"): ?>
                            <?php echo mentorship_action_form("accept", $req["id"], "Accept", "btn btn-sm"); ?>
                            <?php echo mentorship_action_form("decline", $req["id"], "Decline", "btn btn-sm btn-danger-outline"); ?>
                        <?php else: ?>
                            <span class="status-chip <?php echo e($label[1]); ?>"><?php echo e($label[0]); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ($req["status"] === "accepted"): ?>
                        <p class="contact-line">Contact: <a href="mailto:<?php echo e($req["email"]); ?>"><?php echo e($req["email"]); ?></a></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if (!empty($outgoing)): ?>
    <h2 class="section-title">My requests</h2>

    <div class="mentor-grid">
        <?php foreach ($outgoing as $req): ?>
            <?php $label = mentorship_label($req["status"]); ?>
            <article class="mentor-card">
                <div class="mentor-head">
                    <?php echo avatar_html($req["full_name"], $req["avatar"], "avatar-sm"); ?>
                    <div>
                        <h3><?php echo e($req["full_name"]); ?></h3>
                        <span class="post-time">sent <?php echo e(time_ago($req["created_at"])); ?></span>
                    </div>
                </div>

                <p class="request-quote"><?php echo nl2br(e($req["message"])); ?></p>

                <div class="mentor-footer">
                    <span class="status-chip <?php echo e($label[1]); ?>"><?php echo e($label[0]); ?></span>
                    <?php if ($req["status"] === "pending"): ?>
                        <?php echo mentorship_action_form("cancel", $req["id"], "Cancel request", "btn btn-sm btn-danger-outline"); ?>
                    <?php endif; ?>
                </div>

                <?php if ($req["status"] === "accepted"): ?>
                    <p class="contact-line">Contact your mentor: <a href="mailto:<?php echo e($req["email"]); ?>"><?php echo e($req["email"]); ?></a></p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<h2 class="section-title">Find a mentor</h2>

<?php if (empty($mentors)): ?>
    <div class="empty-state">
        <p>There are no mentors yet. Members who choose "Mentor" on their profile will appear here.</p>
    </div>
<?php else: ?>
    <div class="mentor-grid">
        <?php foreach ($mentors as $m): ?>
            <article class="mentor-card">
                <div class="mentor-head">
                    <?php echo avatar_html($m["full_name"], $m["avatar"], "avatar-sm"); ?>
                    <div>
                        <h3><?php echo e($m["full_name"]); ?></h3>
                        <?php if ($m["shared"] > 0): ?>
                            <span class="match-note"><?php echo (int) $m["shared"]; ?> shared <?php echo ($m["shared"] === 1) ? "interest" : "interests"; ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($m["bio"])): ?>
                    <p class="mentor-bio"><?php echo e($m["bio"]); ?></p>
                <?php endif; ?>

                <?php if (!empty($m["tags"])): ?>
                    <ul class="tag-list">
                        <?php foreach ($m["tags"] as $tag): ?>
                            <li class="tag <?php echo in_array($tag, $interests, true) ? "tag-match" : ""; ?>"><?php echo e($tag); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <div class="mentor-footer">
                    <?php if ($m["request_status"] === "pending"): ?>
                        <span class="status-chip status-progress">Request sent</span>
                        <?php echo mentorship_action_form("cancel", $m["request_id"], "Cancel request", "btn btn-sm btn-danger-outline"); ?>

                    <?php elseif ($m["request_status"] === "accepted"): ?>
                        <span class="status-chip status-done">Your mentor</span>

                    <?php else: ?>
                        <?php if ($m["request_status"] === "declined"): ?>
                            <span class="status-chip status-cancelled">Declined</span>
                        <?php endif; ?>

                        <details class="request-details" <?php echo ($open_mentor === (int) $m["id"]) ? "open" : ""; ?>>
                            <summary>Request mentorship</summary>
                            <form method="POST" action="mentorship.php" class="request-form">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="action" value="request">
                                <input type="hidden" name="mentor_id" value="<?php echo (int) $m["id"]; ?>">

                                <label for="msg-<?php echo (int) $m["id"]; ?>">What would you like help with?</label>
                                <textarea id="msg-<?php echo (int) $m["id"]; ?>" name="message" maxlength="300" required><?php echo ($open_mentor === (int) $m["id"]) ? e($form_message) : ""; ?></textarea>
                                <button type="submit" class="btn btn-sm">Send request</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require_once "includes/footer.php"; ?>