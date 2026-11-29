<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/admin_functions.php";
start_secure_session();
require_admin($conn);

$admin_id = (int) $_SESSION["user_id"];
$errors   = [];

// Change a member's role, or delete a member
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = post_text("action");
    $target = (int) post_text("user_id");

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";

    } elseif ($target === $admin_id) {
        $errors[] = "You cannot change or delete your own account here.";

    } else {
        $found = fetch_rows($conn, "SELECT id, avatar FROM users WHERE id = ?", "i", [$target]);

        if (empty($found)) {
            $errors[] = "That member no longer exists.";

        } elseif ($action === "set_role") {
            $role = post_text("role");

            if (!in_array($role, ["member", "admin"], true)) {
                $errors[] = "That role is not valid.";
            } else {
                $result = execute_statement($conn, "UPDATE users SET role = ? WHERE id = ?", "si", [$role, $target]);
                if ($result["ok"]) {
                    header("Location: admin_users.php?done=role");
                    exit;
                }
                $errors[] = "Something went wrong. Please try again.";
            }

        } elseif ($action === "delete_user") {
            // Their registrations, progress, posts and requests are deleted with them (ON DELETE CASCADE)
            $result = execute_statement($conn, "DELETE FROM users WHERE id = ?", "i", [$target]);
            if ($result["ok"]) {
                delete_avatar($found[0]["avatar"]);
                header("Location: admin_users.php?done=deleted");
                exit;
            }
            $errors[] = "Something went wrong. Please try again.";

        } else {
            $errors[] = "That request was not valid.";
        }
    }
}

// Search and filters
$q           = get_text("q");
$role_filter = get_text("role", 10);
$type_filter = get_text("type", 10);
$page        = max(1, (int) get_text("page", 6));
$per_page    = 10;

if (!in_array($role_filter, ["member", "admin"], true)) {
    $role_filter = "all";
}
if (!in_array($type_filter, ["learner", "mentor"], true)) {
    $type_filter = "all";
}

$where  = " WHERE 1 = 1";
$types  = "";
$values = [];

if ($q !== "") {
    $like    = "%" . addcslashes($q, "%_\\") . "%";
    $where  .= " AND (u.full_name LIKE ? OR u.email LIKE ?)";
    $types  .= "ss";
    $values[] = $like;
    $values[] = $like;
}
if ($role_filter !== "all") {
    $where  .= " AND u.role = ?";
    $types  .= "s";
    $values[] = $role_filter;
}
if ($type_filter !== "all") {
    $where  .= " AND u.member_type = ?";
    $types  .= "s";
    $values[] = $type_filter;
}

$count  = fetch_rows($conn, "SELECT COUNT(*) AS total FROM users u" . $where, $types, $values);
$total  = (int) $count[0]["total"];
$pages  = max(1, (int) ceil($total / $per_page));
$page   = min($page, $pages);
$offset = ($page - 1) * $per_page;

$members = fetch_rows(
    $conn,
    "SELECT u.id, u.full_name, u.email, u.role, u.member_type, u.avatar, u.created_at,
            (SELECT COUNT(*) FROM event_registrations r WHERE r.user_id = u.id AND r.status IN ('registered','attended')) AS events_joined,
            (SELECT COUNT(*) FROM resource_progress p WHERE p.user_id = u.id AND p.status = 'completed') AS completed,
            (SELECT COUNT(*) FROM forum_topics t WHERE t.user_id = u.id) + (SELECT COUNT(*) FROM forum_posts f WHERE f.user_id = u.id) AS posts
       FROM users u" . $where . "
      ORDER BY u.created_at DESC, u.id DESC
      LIMIT ? OFFSET ?",
    $types . "ii",
    array_merge($values, [$per_page, $offset])
);

// Keep the filters when moving between pages
$page_params = [];
if ($q !== "")              { $page_params["q"]    = $q; }
if ($role_filter !== "all") { $page_params["role"] = $role_filter; }
if ($type_filter !== "all") { $page_params["type"] = $type_filter; }

$messages = [
    "role"    => "The member's role has been updated.",
    "deleted" => "The member has been deleted."
];
$done = get_text("done", 20);

$page_title = "Members";
$nav_active = "admin.php";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Members</h1>
    <p><?php echo $total; ?> <?php echo ($total === 1) ? "member" : "members"; ?> found.</p>
</div>

<?php echo admin_subnav("users"); ?>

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

<form method="GET" action="admin_users.php" class="search-bar">
    <input type="search" name="q" value="<?php echo e($q); ?>" placeholder="Search by name or email..." maxlength="60">

    <select name="type" aria-label="Member type">
        <option value="all">All types</option>
        <option value="learner" <?php echo ($type_filter === "learner") ? "selected" : ""; ?>>Learners</option>
        <option value="mentor" <?php echo ($type_filter === "mentor") ? "selected" : ""; ?>>Mentors</option>
    </select>

    <select name="role" aria-label="Role">
        <option value="all">All roles</option>
        <option value="member" <?php echo ($role_filter === "member") ? "selected" : ""; ?>>Members</option>
        <option value="admin" <?php echo ($role_filter === "admin") ? "selected" : ""; ?>>Admins</option>
    </select>

    <button type="submit" class="btn btn-sm">Filter</button>

    <?php if (!empty($page_params)): ?>
        <a class="search-clear" href="admin_users.php">Clear filters</a>
    <?php endif; ?>
</form>

<?php if (empty($members)): ?>
    <div class="empty-state">
        <p>No members match your search.</p>
    </div>
<?php else: ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Member</th>
                    <th>Type</th>
                    <th>Joined</th>
                    <th>Activity</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($members as $m): ?>
                    <?php $is_me = ((int) $m["id"] === $admin_id); ?>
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
                        <td><?php echo e(date("j M Y", strtotime($m["created_at"]))); ?></td>
                        <td>
                            <?php echo (int) $m["events_joined"]; ?> events &middot;
                            <?php echo (int) $m["completed"]; ?> resources &middot;
                            <?php echo (int) $m["posts"]; ?> posts
                        </td>
                        <td>
                            <?php if ($is_me): ?>
                                <span class="post-time">This is you</span>
                            <?php else: ?>
                                <div class="table-actions">
                                    <?php if ($m["role"] === "admin"): ?>
                                        <?php echo admin_action_form(
                                            "admin_users.php",
                                            ["action" => "set_role", "user_id" => $m["id"], "role" => "member"],
                                            "Remove admin",
                                            "btn btn-sm btn-outline-dark",
                                            "Remove admin access from this member?"
                                        ); ?>
                                    <?php else: ?>
                                        <?php echo admin_action_form(
                                            "admin_users.php",
                                            ["action" => "set_role", "user_id" => $m["id"], "role" => "admin"],
                                            "Make admin",
                                            "btn btn-sm btn-outline-dark",
                                            "Give this member full admin access?"
                                        ); ?>
                                    <?php endif; ?>

                                    <?php echo admin_action_form(
                                        "admin_users.php",
                                        ["action" => "delete_user", "user_id" => $m["id"]],
                                        "Delete",
                                        "btn btn-sm btn-danger-outline",
                                        "Delete this member and all their data? This cannot be undone."
                                    ); ?>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php echo pagination_html($page, $pages, "admin_users.php", $page_params); ?>
<?php endif; ?>

<?php require_once "includes/footer.php"; ?>