<?php
// =================================================================
// My Reported Items Page (student/my-items.php)
// Displays a list of all posts (lost & found) reported by this user.
// Allows deleting their own posts with safe ownership checks.
// =================================================================

// 1. Include dependencies
require_once '../includes/db.php';
require_once '../includes/session.php';
require_once '../includes/functions.php';

// 2. Protect page - redirect to login.php if not logged in
check_login();

$user = get_logged_in_user();
$user_id = $user['id'];

$error_msg = "";
$success_msg = $_SESSION['my_items_success_msg'] ?? "";
unset($_SESSION['my_items_success_msg']);
$delete_succeeded = false;

$delete_token_key = 'my_items_delete_csrf';
if (empty($_SESSION[$delete_token_key])) {
    $_SESSION[$delete_token_key] = bin2hex(random_bytes(32));
}
$delete_csrf_token = $_SESSION[$delete_token_key];

$status_token_key = 'my_items_status_csrf';
if (empty($_SESSION[$status_token_key])) {
    $_SESSION[$status_token_key] = bin2hex(random_bytes(32));
}
$status_csrf_token = $_SESSION[$status_token_key];

// 3. Handle the reporter's delete request.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_item'])) {
    $submitted_token = $_POST['csrf_token'] ?? '';
    $delete_id_value = $_POST['item_id'] ?? '';

    if (
        !is_string($submitted_token) ||
        !hash_equals($delete_csrf_token, $submitted_token)
    ) {
        http_response_code(403);
        $error_msg = "Your request could not be verified. Please refresh the page and try again.";
    } elseif (
        !is_string($delete_id_value) ||
        ($delete_id = filter_var($delete_id_value, FILTER_VALIDATE_INT)) === false ||
        $delete_id <= 0
    ) {
        $error_msg = "Invalid report selected for deletion.";
    } else {
        $check_query = "SELECT image FROM items WHERE id = ? AND user_id = ?";
        $check_stmt = mysqli_prepare($conn, $check_query);

        if (!$check_stmt) {
            $error_msg = "Unable to prepare the report deletion request.";
        } else {
            mysqli_stmt_bind_param($check_stmt, "ii", $delete_id, $user_id);

            if (!mysqli_stmt_execute($check_stmt)) {
                $error_msg = "Unable to verify report ownership.";
            } else {
                $result = mysqli_stmt_get_result($check_stmt);
                $owned_item = $result ? mysqli_fetch_assoc($result) : null;

                if (!$result) {
                    $error_msg = "Unable to verify report ownership.";
                } elseif (!$owned_item) {
                    $error_msg = "Report not found, or you do not have permission to delete it.";
                } else {
                    $image_to_delete = $owned_item['image'];
                    $delete_query = "DELETE FROM items WHERE id = ? AND user_id = ?";
                    $delete_stmt = mysqli_prepare($conn, $delete_query);

                    if (!$delete_stmt) {
                        $error_msg = "Unable to prepare the report deletion.";
                    } else {
                        mysqli_stmt_bind_param($delete_stmt, "ii", $delete_id, $user_id);

                        if (
                            mysqli_stmt_execute($delete_stmt) &&
                            mysqli_stmt_affected_rows($delete_stmt) === 1
                        ) {
                            $success_msg = "Item report was deleted successfully.";
                            $delete_succeeded = true;

                            if (
                                !empty($image_to_delete) &&
                                !in_array($image_to_delete, ['default_item.jpg', 'default-item.png'], true)
                            ) {
                                $uploads_dir = realpath(__DIR__ . '/../assets/uploads');
                                if (!$uploads_dir) {
                                    $success_msg .= " Its image file could not be located for cleanup.";
                                } else {
                                    $image_path = $uploads_dir
                                        . DIRECTORY_SEPARATOR
                                        . basename($image_to_delete);

                                    if (is_file($image_path) && !unlink($image_path)) {
                                        $success_msg .= " Its image file could not be removed.";
                                    }
                                }
                            }
                        } else {
                            $error_msg = "Unable to delete the report. It may have already been removed.";
                        }

                        mysqli_stmt_close($delete_stmt);
                    }
                }
            }

            mysqli_stmt_close($check_stmt);
        }
    }

    if ($delete_succeeded) {
        $_SESSION['my_items_success_msg'] = $success_msg;
        header("Location: my-items.php");
        exit();
    }
}

// 3b. Handle a reporter's status update from the reports list.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $status_updated = false;
    $submitted_token = $_POST['csrf_token'] ?? '';
    $status_id_value = $_POST['item_id'] ?? '';
    $new_status = $_POST['status'] ?? '';

    if (!is_string($submitted_token) || !hash_equals($status_csrf_token, $submitted_token)) {
        http_response_code(403);
        $error_msg = "Your request could not be verified. Please refresh the page and try again.";
    } elseif (
        !is_string($status_id_value) ||
        ($status_item_id = filter_var($status_id_value, FILTER_VALIDATE_INT)) === false ||
        $status_item_id <= 0
    ) {
        $error_msg = "Invalid report selected for status update.";
    } elseif (!is_string($new_status) || !in_array($new_status, get_item_statuses(), true)) {
        $error_msg = "Invalid item status.";
    } else {
        $current_query = "SELECT status FROM items WHERE id = ? AND user_id = ?";
        $current_stmt = mysqli_prepare($conn, $current_query);

        if (!$current_stmt) {
            $error_msg = "Unable to prepare the status update request.";
        } else {
            mysqli_stmt_bind_param($current_stmt, "ii", $status_item_id, $user_id);

            if (!mysqli_stmt_execute($current_stmt)) {
                $error_msg = "Unable to verify report ownership and current status.";
            } else {
                $current_result = mysqli_stmt_get_result($current_stmt);
                $owned_item = $current_result ? mysqli_fetch_assoc($current_result) : null;

                if (!$current_result) {
                    $error_msg = "Unable to verify report ownership and current status.";
                } elseif (!$owned_item) {
                    $error_msg = "Report not found, or you do not have permission to update it.";
                } else {
                    $current_status = $owned_item['status'];
                    $allowed_statuses = get_reporter_item_statuses($current_status);

                    if (!in_array($new_status, $allowed_statuses, true)) {
                        $error_msg = "That status change is not allowed. Claimed status requires an approved claim.";
                    } elseif ($new_status === $current_status) {
                        $success_msg = "The report status is already " . $new_status . ".";
                        $status_updated = true;
                    } else {
                        $update_query = "UPDATE items SET status = ? WHERE id = ? AND user_id = ? AND status = ?";
                        $update_stmt = mysqli_prepare($conn, $update_query);

                        if (!$update_stmt) {
                            $error_msg = "Unable to prepare the status update.";
                        } else {
                            mysqli_stmt_bind_param($update_stmt, "siis", $new_status, $status_item_id, $user_id, $current_status);

                            if (
                                mysqli_stmt_execute($update_stmt) &&
                                mysqli_stmt_affected_rows($update_stmt) === 1
                            ) {
                                $success_msg = "Report status updated to " . $new_status . ".";
                                $status_updated = true;
                            } else {
                                $error_msg = "Unable to update the report status. It may have changed; please refresh and try again.";
                            }

                            mysqli_stmt_close($update_stmt);
                        }
                    }
                }
            }

            mysqli_stmt_close($current_stmt);
        }
    }

    if ($status_updated) {
        $_SESSION['my_items_success_msg'] = $success_msg;
        header("Location: my-items.php");
        exit();
    }
}

// 4. Fetch all items reported by this user
$list_query = "SELECT i.*, c.category_name 
               FROM items i 
               JOIN categories c ON i.category_id = c.id 
               WHERE i.user_id = ? 
               ORDER BY i.created_at DESC";
$stmt = mysqli_prepare($conn, $list_query);
$my_items = [];
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $my_items[] = $row;
    }
    mysqli_stmt_close($stmt);
}

// Fetch counts for sidebar badges
$claims_count = get_count($conn, "SELECT COUNT(*) FROM claims c JOIN items i ON c.item_id = i.id WHERE i.user_id = ? AND c.owner_response = 'pending'", [$user_id], "i");
$unread_msg_count = get_count($conn, "SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0", [$user_id], "i");

$base_path = "../";
include_once '../includes/header.php';
?>

<div class="dashboard-layout student-page-layout">
    
    <!-- Sidebar -->
    <aside class="dash-sidebar">
        <div class="sidebar-profile">
            <i class="fas fa-user-circle text-blue" style="font-size: 5rem; margin-bottom: 0.75rem;"></i>
            <h4><?php echo htmlspecialchars($user['name']); ?></h4>
            <p><?php echo htmlspecialchars($user['id_card']); ?></p>
            <span class="badge-role mt-1"><?php echo ucfirst($user['role']); ?></span>
        </div>
        
        <nav class="sidebar-menu">
            <a href="dashboard.php" class="sidebar-link"><i class="fas fa-th-large"></i> Dashboard</a>
            <a href="profile.php" class="sidebar-link"><i class="fas fa-user-circle"></i> Profile Settings</a>
            <a href="my-items.php" class="sidebar-link active"><i class="fas fa-list-ul"></i> My Reports</a>
            <a href="add-item.php" class="sidebar-link"><i class="fas fa-plus-circle"></i> Post New Item</a>
            <a href="claims.php" class="sidebar-link"><i class="fas fa-gavel"></i> Manage Claims <?php echo $claims_count > 0 ? "<span class='text-green'>($claims_count)</span>" : ""; ?></a>
            <a href="messages.php" class="sidebar-link"><i class="fas fa-envelope"></i> Message Box <?php echo $unread_msg_count > 0 ? "<span class='text-blue'>($unread_msg_count)</span>" : ""; ?></a>
        </nav>
    </aside>

    <!-- Content workspace -->
    <main class="dash-main">
        <div class="dash-header">
            <h2>My Reported Items</h2>
            <a href="add-item.php" class="btn btn-primary"><i class="fas fa-plus"></i> Post New Report</a>
        </div>

        <!-- Alerts -->
        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i> <?php echo $error_msg; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($success_msg)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success_msg; ?>
            </div>
        <?php endif; ?>

        <!-- Items Table Card -->
        <div class="spec-table-card">
            <?php if (count($my_items) > 0): ?>
                <div class="table-responsive mobile-card-table-wrapper">
                    <table class="styled-table mobile-card-table">
                        <thead>
                            <tr>
                                <th>Photo</th>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Category</th>
                                <th>Date Lost/Found</th>
                                <th>Resolution Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($my_items as $item): ?>
                                <tr>
                                    <td data-label="Photo">
                                        <img src="<?php echo $base_path; ?>assets/uploads/<?php echo $item['image']; ?>" alt="Preview" class="table-thumbnail" onerror="this.src='./assets/uploads/default_item.jpg';">
                                    </td>
                                    <td data-label="Title">
                                        <strong><?php echo htmlspecialchars($item['title']); ?></strong>
                                    </td>
                                    <td data-label="Type"><?php echo get_type_badge($item['item_type']); ?></td>
                                    <td data-label="Category"><?php echo htmlspecialchars($item['category_name']); ?></td>
                                    <td data-label="Date Lost/Found"><?php echo format_date($item['date_lost_found']); ?></td>
                                    <td data-label="Resolution Status">
                                        <?php echo get_status_badge($item['status']); ?>
                                        <?php $reporter_statuses = get_reporter_item_statuses($item['status']); ?>
                                        <?php if (count($reporter_statuses) > 1): ?>
                                            <form action="my-items.php" method="POST" style="display: flex; flex-wrap: wrap; gap: 0.4rem; margin-top: 0.5rem;">
                                                <input type="hidden" name="update_status" value="1">
                                                <input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($status_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                <select name="status" aria-label="Resolution status for <?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>" style="max-width: 100%; padding: 0.35rem; border: 1px solid var(--border-gray); border-radius: 6px;">
                                                    <?php foreach (get_item_statuses() as $status_option): ?>
                                                        <?php $can_select_status = in_array($status_option, $reporter_statuses, true); ?>
                                                        <option value="<?php echo $status_option; ?>" <?php echo $item['status'] === $status_option ? 'selected' : ''; ?> <?php echo $can_select_status ? '' : 'disabled'; ?>>
                                                            <?php echo $status_option === 'Claimed' && !$can_select_status
                                                                ? 'Claimed (requires approved claim)'
                                                                : $status_option; ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="btn btn-outline" style="padding: 0.35rem 0.55rem; font-size: 0.8rem;">Update</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Actions">
                                        <div class="action-buttons-group">
                                            <!-- View public page -->
                                            <a href="<?php echo $base_path; ?>item.php?id=<?php echo $item['id']; ?>" class="btn btn-outline" style="padding: 0.35rem 0.7rem; font-size: 0.85rem;" title="View Details"><i class="far fa-eye"></i></a>
                                            <!-- Edit button -->
                                            <a href="edit-item.php?id=<?php echo $item['id']; ?>" class="btn btn-primary" style="padding: 0.35rem 0.7rem; font-size: 0.85rem;" title="Edit Report"><i class="far fa-edit"></i></a>
                                            <form action="my-items.php" method="POST" style="display: inline;">
                                                <input type="hidden" name="delete_item" value="1">
                                                <input type="hidden" name="item_id" value="<?php echo (int)$item['id']; ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($delete_csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                                                <button type="submit" class="btn btn-danger confirm-delete" style="padding: 0.35rem 0.7rem; font-size: 0.85rem;" title="Delete Report" data-message="Are you sure you want to delete this report? This action cannot be undone."><i class="far fa-trash-alt"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center" style="padding: 3rem 1rem; color: var(--medium-gray);">
                    <i class="fas fa-clipboardempty" style="font-size: 4rem; margin-bottom: 1.5rem; opacity: 0.5;"></i>
                    <h3>No Reports Yet</h3>
                    <p>You have not reported any lost or found items on the portal. Once you report an item, it will show up here.</p>
                    <a href="add-item.php" class="btn btn-primary mt-1"><i class="fas fa-plus"></i> Post Report Now</a>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php
mysqli_close($conn);
include_once '../includes/footer.php';
?>
