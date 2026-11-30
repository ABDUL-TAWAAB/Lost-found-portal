
<?php
// ================================================================
// STAFF DASHBOARD
// staff/dashboard.php
// ================================================================

// 1. Include dependencies
require_once '../includes/db.php';
require_once '../includes/session.php';
require_once '../includes/functions.php';

// 2. Protect the page
check_login();

// Only staff members can access this dashboard.
if (
    !isset($_SESSION['user_role']) ||
    $_SESSION['user_role'] !== 'staff'
) {
    header("Location: ../index.php");
    exit();
}

// 3. Retrieve logged-in staff information
$user = get_logged_in_user();
$user_id = (int) $user['id'];

$staff_name = $user['name'] ?? $_SESSION['user_name'] ?? 'Staff Member';
$staff_id = $user['id_card'] ?? '';

// 4. Dashboard statistics

// All found items reported across the school
$total_found_items = get_count(
    $conn,
    "SELECT COUNT(*) FROM items WHERE item_type = ?",
    ['Found'],
    "s"
);

// Found items that are still open
$open_found_items = get_count(
    $conn,
    "SELECT COUNT(*) FROM items
     WHERE item_type = ? AND status = ?",
    ['Found', 'Open'],
    "ss"
);

// All pending claims on found items
$pending_claims_count = get_count(
    $conn,
    "SELECT COUNT(*)
     FROM claims c
     INNER JOIN items i ON c.item_id = i.id
     WHERE i.item_type = ?
     AND c.owner_response = ?",
    ['Found', 'Pending'],
    "ss"
);

// Found items that have been returned
$returned_items_count = get_count(
    $conn,
    "SELECT COUNT(*) FROM items
     WHERE item_type = ? AND status = ?",
    ['Found', 'Returned'],
    "ss"
);

// Unread messages received by this staff member
$unread_msg_count = get_count(
    $conn,
    "SELECT COUNT(*) FROM messages
     WHERE receiver_id = ? AND is_read = 0",
    [$user_id],
    "i"
);

// 5. Fetch the five most recent found items

$recent_items = [];

$recent_items_query = "
    SELECT
        i.id,
        i.title,
        i.image,
        i.date_lost_found,
        i.status,
        i.created_at,
        c.category_name,
        u.full_name AS reporter_name
    FROM items i
    INNER JOIN categories c ON i.category_id = c.id
    INNER JOIN users u ON i.user_id = u.id
    WHERE i.item_type = 'Found'
    ORDER BY i.created_at DESC
    LIMIT 5
";

$stmt = mysqli_prepare($conn, $recent_items_query);

if ($stmt) {
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $recent_items[] = $row;
    }

    mysqli_stmt_close($stmt);
}

// 6. Fetch the five most recent claims on found items

$recent_claims = [];

$recent_claims_query = "
    SELECT
        c.id AS claim_id,
        c.claim_message,
        c.owner_response,
        c.created_at,
        i.id AS item_id,
        i.title AS item_title,
        u.full_name AS claimant_name
    FROM claims c
    INNER JOIN items i ON c.item_id = i.id
    INNER JOIN users u ON c.claimant_id = u.id
    WHERE i.item_type = 'Found'
    ORDER BY c.created_at DESC
    LIMIT 5
";

$claim_stmt = mysqli_prepare($conn, $recent_claims_query);

if ($claim_stmt) {
    mysqli_stmt_execute($claim_stmt);

    $claim_result = mysqli_stmt_get_result($claim_stmt);

    while ($row = mysqli_fetch_assoc($claim_result)) {
        $recent_claims[] = $row;
    }

    mysqli_stmt_close($claim_stmt);
}

// 7. Fetch staff profile picture

$profile_pic = "default_avatar.png";

$pic_query = "
    SELECT profile_picture
    FROM users
    WHERE id = ?
    LIMIT 1
";

$pic_stmt = mysqli_prepare($conn, $pic_query);

if ($pic_stmt) {

    mysqli_stmt_bind_param($pic_stmt, "i", $user_id);

    mysqli_stmt_execute($pic_stmt);

    $pic_result = mysqli_stmt_get_result($pic_stmt);

    if ($pic_row = mysqli_fetch_assoc($pic_result)) {

        if (!empty($pic_row['profile_picture'])) {
            $profile_pic = $pic_row['profile_picture'];
        }
    }

    mysqli_stmt_close($pic_stmt);
}

$base_path = "../";

include_once '../includes/header.php';
?>

<div class="dashboard-layout">

    <!-- =====================================================
         STAFF SIDEBAR
    ====================================================== -->

    <aside class="dash-sidebar">

        <div class="sidebar-profile">

            <img
                src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($profile_pic, ENT_QUOTES, 'UTF-8'); ?>"
                alt="Staff Avatar"
                class="sidebar-avatar"
                onerror="this.src='../assets/images/default_profile.jpg'"
            >

            <h4>
                <?php echo htmlspecialchars($staff_name, ENT_QUOTES, 'UTF-8'); ?>
            </h4>

            <p>
                <?php echo htmlspecialchars($staff_id, ENT_QUOTES, 'UTF-8'); ?>
            </p>

            <span class="badge-role mt-1">
                Staff
            </span>

        </div>

        <nav class="sidebar-menu">

            <a href="dashboard.php" class="sidebar-link active">
                <i class="fas fa-th-large"></i>
                Dashboard
            </a>

            <a href="found_items.php" class="sidebar-link">
                <i class="fas fa-box-open"></i>
                Found Items
            </a>

            <a href="claims.php" class="sidebar-link">
                <i class="fas fa-file-invoice"></i>
                Student Claims

                <?php if ($pending_claims_count > 0): ?>
                    <span class="text-green">
                        (<?php echo $pending_claims_count; ?>)
                    </span>
                <?php endif; ?>

            </a>

            <a href="messages.php" class="sidebar-link">
                <i class="fas fa-envelope"></i>
                Messages

                <?php if ($unread_msg_count > 0): ?>
                    <span class="text-blue">
                        (<?php echo $unread_msg_count; ?>)
                    </span>
                <?php endif; ?>

            </a>

            <a href="profile.php" class="sidebar-link">
                <i class="fas fa-user-circle"></i>
                Profile Settings
            </a>

        </nav>

    </aside>


    <!-- =====================================================
         MAIN DASHBOARD WORKSPACE
    ====================================================== -->

    <main class="dash-main">

        <!-- WELCOME SECTION -->

        <div
            class="item-desc-card bg-light-blue"
            style="border-color: #bfdbfe; margin-bottom: 0;"
        >

            <h2 class="text-blue">
                Welcome, <?php echo htmlspecialchars($staff_name, ENT_QUOTES, 'UTF-8'); ?>!
            </h2>

            <p>
                Welcome to your Staff Dashboard.

                From here, you can monitor found items across the school,
                keep track of student claims, and assist in coordinating
                the return of lost belongings.
            </p>

        </div>


        <!-- =================================================
             DASHBOARD STATISTICS
        ================================================== -->

        <section class="stats-container" style="margin-bottom: 0;">

            <!-- TOTAL FOUND ITEMS -->

            <div class="stat-card">

                <div class="stat-icon bg-light-blue text-blue">
                    <i class="fas fa-box-open"></i>
                </div>

                <div class="stat-info">

                    <h3>
                        <?php echo $total_found_items; ?>
                    </h3>

                    <p>Total Found Items</p>

                </div>

            </div>


            <!-- OPEN FOUND ITEMS -->

            <div class="stat-card">

                <div class="stat-icon bg-light-gold text-gold">
                    <i class="fas fa-folder-open"></i>
                </div>

                <div class="stat-info">

                    <h3>
                        <?php echo $open_found_items; ?>
                    </h3>

                    <p>Open Found Items</p>

                </div>

            </div>


            <!-- PENDING CLAIMS -->

            <div class="stat-card">

                <div class="stat-icon bg-light-green text-green">
                    <i class="fas fa-file-invoice"></i>
                </div>

                <div class="stat-info">

                    <h3>
                        <?php echo $pending_claims_count; ?>
                    </h3>

                    <p>Pending Claims</p>

                </div>

            </div>


            <!-- RETURNED ITEMS -->

            <div class="stat-card">

                <div class="stat-icon bg-light-blue text-blue">
                    <i class="fas fa-check-circle"></i>
                </div>

                <div class="stat-info">

                    <h3>
                        <?php echo $returned_items_count; ?>
                    </h3>

                    <p>Returned Items</p>

                </div>

            </div>


            <!-- UNREAD MESSAGES -->

            <div class="stat-card">

                <div class="stat-icon bg-light-gold text-gold">
                    <i class="fas fa-envelope"></i>
                </div>

                <div class="stat-info">

                    <h3>
                        <?php echo $unread_msg_count; ?>
                    </h3>

                    <p>Unread Messages</p>

                </div>

            </div>

        </section>


        <!-- =================================================
             RECENT FOUND ITEMS
        ================================================== -->

        <div class="spec-table-card" id="found-items">

            <div
                class="dash-header"
                style="border: none; padding-bottom: 0; margin-bottom: 1rem;"
            >

                <h3>
                    <i class="fas fa-box-open text-blue"></i>
                    Recent Found Items
                </h3>

                <span class="badge-role">
                    School-wide Records
                </span>

            </div>


            <?php if (count($recent_items) > 0): ?>

                <div class="table-responsive mobile-card-table-wrapper">

                    <table class="styled-table mobile-card-table">

                        <thead>

                            <tr>
                                <th>Photo</th>
                                <th>Item</th>
                                <th>Category</th>
                                <th>Reported By</th>
                                <th>Date Found</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($recent_items as $item): ?>

                                <tr>

                                    <td data-label="Photo">

                                        <img
                                            src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($item['image'] ?? 'default-item.png', ENT_QUOTES, 'UTF-8'); ?>"
                                            alt="Item"
                                            class="table-thumbnail"
                                            onerror="this.src='../assets/uploads/default-item.png'"
                                        >

                                    </td>

                                    <td data-label="Item">
                                        <strong>
                                            <?php echo htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </strong>
                                    </td>

                                    <td data-label="Category">
                                        <?php echo htmlspecialchars($item['category_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Reported By">
                                        <?php echo htmlspecialchars($item['reporter_name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Date Found">
                                        <?php echo format_date($item['date_lost_found']); ?>
                                    </td>

                                    <td data-label="Status">
                                        <?php echo get_status_badge($item['status']); ?>
                                    </td>

                                    <td data-label="Action">

                                        <a
                                            href="<?php echo $base_path; ?>item.php?id=<?php echo (int)$item['id']; ?>"
                                            class="btn btn-outline"
                                            style="padding: 0.3rem 0.6rem; font-size: 0.8rem;"
                                            title="View Item"
                                        >
                                            <i class="far fa-eye"></i>
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div
                    class="text-center"
                    style="padding: 2rem; color: var(--medium-gray);"
                >

                    <i
                        class="fas fa-box-open"
                        style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"
                    ></i>

                    <p>
                        There are no found items recorded in the system yet.
                    </p>

                </div>

            <?php endif; ?>

        </div>


        <!-- =================================================
             RECENT STUDENT CLAIMS
        ================================================== -->

        <div class="spec-table-card" id="pending-claims">

            <div
                class="dash-header"
                style="border: none; padding-bottom: 0; margin-bottom: 1rem;"
            >

                <h3>
                    <i class="fas fa-file-invoice text-blue"></i>
                    Recent Student Claims
                </h3>

                <span class="badge-role">
                    School-wide Claims
                </span>

            </div>


            <?php if (count($recent_claims) > 0): ?>

                <div class="table-responsive mobile-card-table-wrapper">

                    <table class="styled-table mobile-card-table">

                        <thead>

                            <tr>
                                <th>Claimant</th>
                                <th>Item</th>
                                <th>Claim Message</th>
                                <th>Date Submitted</th>
                                <th>Response</th>
                                <th>Action</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($recent_claims as $claim): ?>

                                <tr>

                                    <td data-label="Claimant">
                                        <strong>
                                            <?php echo htmlspecialchars($claim['claimant_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </strong>
                                    </td>

                                    <td data-label="Item">
                                        <?php echo htmlspecialchars($claim['item_title'], ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Claim Message">
                                        <?php
                                        $message = $claim['claim_message'];

                                        if (strlen($message) > 65) {
                                            $message = substr($message, 0, 65) . '...';
                                        }

                                        echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
                                        ?>
                                    </td>

                                    <td data-label="Date Submitted">
                                        <?php echo format_date($claim['created_at']); ?>
                                    </td>

                                    <td data-label="Response">

                                        <?php
                                        $response = $claim['owner_response'];

                                        if ($response === 'Approved') {
                                            echo '<span class="badge bg-light-green text-green">Approved</span>';
                                        } elseif ($response === 'Rejected') {
                                            echo '<span class="badge bg-light-gold text-gold">Rejected</span>';
                                        } else {
                                            echo '<span class="badge bg-light-blue text-blue">Pending</span>';
                                        }
                                        ?>

                                    </td>

                                    <td data-label="Action">

                                        <a
                                            href="<?php echo $base_path; ?>item.php?id=<?php echo (int)$claim['item_id']; ?>"
                                            class="btn btn-outline"
                                            style="padding: 0.3rem 0.6rem; font-size: 0.8rem;"
                                            title="View Item"
                                        >
                                            <i class="far fa-eye"></i>
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div
                    class="text-center"
                    style="padding: 2rem; color: var(--medium-gray);"
                >

                    <i
                        class="fas fa-clipboard-check"
                        style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.5;"
                    ></i>

                    <p>
                        There are no student claims on found items yet.
                    </p>

                </div>

            <?php endif; ?>

        </div>


        <!-- =================================================
             STAFF MESSAGE INFORMATION
        ================================================== -->

        <div class="spec-table-card" id="staff-messages">

            <div class="dash-header" style="border: none;">

                <h3>
                    <i class="fas fa-envelope text-blue"></i>
                    Message Overview
                </h3>

            </div>

            <p>
                You currently have

                <strong class="text-blue">
                    <?php echo $unread_msg_count; ?>
                </strong>

                unread message(s) in your inbox.
            </p>

            <p style="color: var(--medium-gray); font-size: 13px;">
                The staff messaging page can be connected here when we
                implement the staff message interface.
            </p>

        </div>

    </main>

</div>


<?php
mysqli_close($conn);

include_once '../includes/footer.php';
?>
