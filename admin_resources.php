<?php
require_once "config.php";
require_once "includes/functions.php";
require_once "includes/admin_functions.php";
start_secure_session();
require_admin($conn);

$admin_id = (int) $_SESSION["user_id"];
$types    = resource_types();
$topics   = topic_list();

$errors  = [];
$form    = null;   // when set, the add or edit form is shown
$edit_id = 0;

// Save (add or edit) or delete a resource
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = post_text("action");

    if (!csrf_valid()) {
        $errors[] = "Your session expired. Please try again.";

    } elseif ($action === "save") {
        $edit_id = (int) post_text("id");
        $form    = resource_input();

        if ($edit_id > 0) {
            $found = fetch_rows($conn, "SELECT id FROM resources WHERE id = ?", "i", [$edit_id]);
            if (empty($found)) {
                $errors[] = "That resource no longer exists.";
            }
        }

        if (empty($errors)) {
            $errors = resource_problems($form);
        }

        if (empty($errors)) {
            if ($edit_id > 0) {
                $result = execute_statement(
                    $conn,
                    "UPDATE resources SET title = ?, description = ?, resource_type = ?, topic = ?, url = ? WHERE id = ?",
                    "sssssi",
                    [$form["title"], $form["description"], $form["resource_type"], $form["topic"], $form["url"], $edit_id]
                );
                $done = "updated";
            } else {
                $result = execute_statement(
                    $conn,
                    "INSERT INTO resources (title, description, resource_type, topic, url, created_by) VALUES (?, ?, ?, ?, ?, ?)",
                    "sssssi",
                    [$form["title"], $form["description"], $form["resource_type"], $form["topic"], $form["url"], $admin_id]
                );
                $done = "created";
            }

            if ($result["ok"]) {
                header("Location: admin_resources.php?done=" . $done);
                exit;
            }
            $errors[] = "Something went wrong. Please try again.";
        }

    } elseif ($action === "delete") {
        // Members' progress on it is deleted with it (ON DELETE CASCADE)
        $result = execute_statement($conn, "DELETE FROM resources WHERE id = ?", "i", [(int) post_text("resource_id")]);

        if ($result["ok"] && $result["affected"] > 0) {
            header("Location: admin_resources.php?done=deleted");
            exit;
        }
        $errors[] = "That resource could not be deleted.";

    } else {
        $errors[] = "That request was not valid.";
    }
}

// Opening the form from a link: ?new=1 or ?edit=ID
if ($form === null && $_SERVER["REQUEST_METHOD"] === "GET") {
    if (isset($_GET["new"])) {
        $form = [
            "title" => "", "description" => "", "resource_type" => "tutorial", "topic" => $topics[0], "url" => ""
        ];

    } elseif (isset($_GET["edit"])) {
        $edit_id = (int) get_text("edit", 10);
        $found   = fetch_rows($conn, "SELECT * FROM resources WHERE id = ?", "i", [$edit_id]);

        if (empty($found)) {
            $errors[] = "That resource no longer exists.";
            $edit_id  = 0;
        } else {
            $res  = $found[0];
            $form = [
                "title"         => $res["title"],
                "description"   => $res["description"],
                "resource_type" => $res["resource_type"],
                "topic"         => $res["topic"],
                "url"           => $res["url"]
            ];
        }
    }
}

$resources = fetch_rows(
    $conn,
    "SELECT r.id, r.title, r.resource_type, r.topic, r.url,
            (SELECT COUNT(*) FROM resource_progress p WHERE p.resource_id = r.id) AS started,
            (SELECT COUNT(*) FROM resource_progress p WHERE p.resource_id = r.id AND p.status = 'completed') AS completed
       FROM resources r
      ORDER BY r.created_at DESC, r.id DESC"
);

$messages = [
    "created" => "The resource has been added.",
    "updated" => "The resource has been updated.",
    "deleted" => "The resource has been deleted."
];
$done = get_text("done", 20);

$page_title = "Manage resources";
$nav_active = "admin.php";
require_once "includes/header.php";
?>

<div class="page-head">
    <h1>Resources</h1>
    <p>Add tutorials, articles and guides for the learning library.</p>
</div>

<?php echo admin_subnav("resources"); ?>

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

<?php if ($form !== null): ?>

    <div class="auth-card auth-card-xl">
        <h1><?php echo ($edit_id > 0) ? "Edit resource" : "Add a resource"; ?></h1>
        <p class="subtitle">Members find it in the resource library and on their dashboards.</p>

        <form method="POST" action="admin_resources.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?php echo (int) $edit_id; ?>">

            <div class="form-group">
                <label for="title">Title</label>
                <input type="text" id="title" name="title" maxlength="150" value="<?php echo e($form["title"]); ?>" required>
            </div>

            <div class="form-group">
                <label for="description">Description</label>
                <textarea id="description" name="description" maxlength="500" required><?php echo e($form["description"]); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="resource_type">Type</label>
                    <select id="resource_type" name="resource_type">
                        <?php foreach ($types as $value => $label): ?>
                            <option value="<?php echo e($value); ?>" <?php echo ($form["resource_type"] === $value) ? "selected" : ""; ?>><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="topic">Topic</label>
                    <select id="topic" name="topic">
                        <?php foreach ($topics as $topic): ?>
                            <option value="<?php echo e($topic); ?>" <?php echo ($form["topic"] === $topic) ? "selected" : ""; ?>><?php echo e($topic); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="url">Web address</label>
                <input type="url" id="url" name="url" maxlength="255" placeholder="https://" value="<?php echo e($form["url"]); ?>" required>
            </div>

            <div class="form-buttons">
                <button type="submit" class="btn btn-sm"><?php echo ($edit_id > 0) ? "Save changes" : "Add resource"; ?></button>
                <a class="cancel-link" href="admin_resources.php">Cancel</a>
            </div>
        </form>
    </div>

<?php else: ?>

    <div class="toolbar">
        <span class="post-time"><?php echo count($resources); ?> <?php echo (count($resources) === 1) ? "resource" : "resources"; ?> in the library</span>
        <a class="btn btn-sm" href="admin_resources.php?new=1">Add a resource</a>
    </div>

    <?php if (empty($resources)): ?>
        <div class="empty-state">
            <p>No resources yet. Add the first one.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Resource</th>
                        <th>Learners</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($resources as $res): ?>
                        <tr>
                            <td>
                                <a class="table-title" href="<?php echo e(safe_url($res["url"])); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($res["title"]); ?></a>
                                <div class="mini-tags">
                                    <span class="badge"><?php echo e($types[$res["resource_type"]] ?? "Resource"); ?></span>
                                    <span class="tag"><?php echo e($res["topic"]); ?></span>
                                </div>
                            </td>
                            <td>
                                <?php echo (int) $res["completed"]; ?> completed<br>
                                <span class="mini-meta"><?php echo (int) $res["started"]; ?> started</span>
                            </td>
                            <td>
                                <div class="table-actions">
                                    <a class="btn btn-sm btn-outline-dark" href="admin_resources.php?edit=<?php echo (int) $res["id"]; ?>">Edit</a>
                                    <?php echo admin_action_form(
                                        "admin_resources.php",
                                        ["action" => "delete", "resource_id" => $res["id"]],
                                        "Delete",
                                        "btn btn-sm btn-danger-outline",
                                        "Delete this resource and every member progress record for it? This cannot be undone."
                                    ); ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

<?php endif; ?>

<?php require_once "includes/footer.php"; ?>