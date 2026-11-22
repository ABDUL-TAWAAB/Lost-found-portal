
<?php
// ================================================================
// STAFF STUDENT CLAIMS MANAGEMENT
// staff/claims.php
// ================================================================

require_once '../includes/db.php';
require_once '../includes/session.php';
require_once '../includes/functions.php';

check_staff();

// ------------------------------------------------
// SEARCH AND FILTER VALUES
// ------------------------------------------------

$keyword = trim($_GET['keyword'] ?? '');
$status = trim($_GET['status'] ?? '');

$allowed_statuses = ['Pending', 'Approved', 'Rejected'];

if (!in_array($status, $allowed_statuses, true)) {
    $status = '';
}

// ------------------------------------------------
// FETCH CLAIMS ACROSS THE SCHOOL
// ------------------------------------------------

$claims = [];

$sql = "
    SELECT
        c.id AS claim_id,
        c.claim_message,
        c.owner_response,
        c.created_at,
        i.id AS item_id,
        i.title AS item_title,
        i.image AS item_image,
        i.status AS item_status,
        u.full_name AS claimant_name,
        u.email AS claimant_email,
        u.student_staff_id AS claimant_id
    FROM claims c
    INNER JOIN items i ON c.item_id = i.id
    INNER JOIN users u ON c.claimant_id = u.id
    WHERE i.item_type = 'Found'
    AND (
        ? = ''
        OR i.title LIKE ?
        OR u.full_name LIKE ?
        OR u.email LIKE ?
        OR c.claim_message LIKE ?
    )
    AND (
        ? = ''
        OR c.owner_response = ?
    )
    ORDER BY c.created_at DESC
";

$stmt = mysqli_prepare($conn, $sql);

if ($stmt) {

    $keyword_like = '%' . $keyword . '%';

    mysqli_stmt_bind_param(
        $stmt,
        "sssssss",
        $keyword,
        $keyword_like,
        $keyword_like,
        $keyword_like,
        $keyword_like,
        $status,
        $status
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $claims[] = $row;
    }

    mysqli_stmt_close($stmt);
}

// ------------------------------------------------
// FETCH CLAIM STATISTICS
// ------------------------------------------------

$pending_count = get_count(
    $conn,
    "SELECT COUNT(*)
     FROM claims c
     INNER JOIN items i ON c.item_id = i.id
     WHERE i.item_type = 'Found'
     AND c.owner_response = ?",
    ['Pending'],
    "s"
);

$approved_count = get_count(
    $conn,
    "SELECT COUNT(*)
     FROM claims c
     INNER JOIN items i ON c.item_id = i.id
     WHERE i.item_type = 'Found'
     AND c.owner_response = ?",
    ['Approved'],
    "s"
);

$rejected_count = get_count(
    $conn,
    "SELECT COUNT(*)
     FROM claims c
     INNER JOIN items i ON c.item_id = i.id
     WHERE i.item_type = 'Found'
     AND c.owner_response = ?",
    ['Rejected'],
    "s"
);

$base_path = "../";

include_once '../includes/header.php';
?>

<div class="dashboard-layout">

    <!-- =====================================================
         STAFF SIDEBAR
    ====================================================== -->

    <aside class="dash-sidebar">

        <div class="sidebar-profile">

            <div
                class="sidebar-avatar"
                style="display:flex;align-items:center;justify-content:center;background:#e0f2fe;"
            >
                <i class="fas fa-user-tie text-blue"></i>
            </div>

            <h4>
                <?php
                echo htmlspecialchars(
                    $_SESSION['user_name'] ?? 'Staff Member',
                    ENT_QUOTES,
                    'UTF-8'
                );
                ?>
            </h4>

            <span class="badge-role">Staff</span>

        </div>


        <nav class="sidebar-menu">

            <a href="dashboard.php" class="sidebar-link">
                <i class="fas fa-th-large"></i>
                Dashboard
            </a>

            <a href="found_items.php" class="sidebar-link">
                <i class="fas fa-box-open"></i>
                Found Items
            </a>

            <a href="claims.php" class="sidebar-link active">
                <i class="fas fa-file-invoice"></i>
                Student Claims
            </a>

            <a href="dashboard.php#staff-messages" class="sidebar-link">
                <i class="fas fa-envelope"></i>
                Messages
            </a>

        </nav>

    </aside>


    <!-- =====================================================
         MAIN CONTENT
    ====================================================== -->

    <main class="dash-main">

        <div class="dash-header">

            <div>

                <h2>Student Claims Management</h2>

                <p>
                    Monitor claims submitted by students for found items.
                </p>

            </div>

        </div>


        <!-- =================================================
             CLAIM STATISTICS
        ================================================== -->

        <section class="stats-container">

            <div class="stat-card">

                <div class="stat-icon bg-light-gold text-gold">
                    <i class="fas fa-clock"></i>
                </div>

                <div class="stat-info">

                    <h3><?php echo $pending_count; ?></h3>

                    <p>Pending Claims</p>

                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon bg-light-green text-green">
                    <i class="fas fa-check-circle"></i>
                </div>

                <div class="stat-info">

                    <h3><?php echo $approved_count; ?></h3>

                    <p>Approved Claims</p>

                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon bg-light-blue text-blue">
                    <i class="fas fa-times-circle"></i>
                </div>

                <div class="stat-info">

                    <h3><?php echo $rejected_count; ?></h3>

                    <p>Rejected Claims</p>

                </div>

            </div>

        </section>


        <!-- =================================================
             SEARCH AND FILTER
        ================================================== -->

        <div class="spec-table-card" style="margin-bottom:1.5rem;">

            <h3 style="margin-bottom:1rem;">

                <i class="fas fa-filter text-blue"></i>

                Search Student Claims

            </h3>


            <form method="GET" action="claims.php">

                <div style="
                    display:grid;
                    grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
                    gap:15px;
                ">

                    <div>

                        <label for="keyword">Search</label>

                        <input
                            type="text"
                            name="keyword"
                            id="keyword"
                            class="form-control"
                            placeholder="Item, student, email or message"
                            value="<?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>"
                        >

                    </div>


                    <div>

                        <label for="status">Claim Status</label>

                        <select
                            name="status"
                            id="status"
                            class="form-control"
                        >

                            <option value="">All Claim Statuses</option>

                            <?php foreach ($allowed_statuses as $claim_status): ?>

                                <option
                                    value="<?php echo $claim_status; ?>"
                                    <?php echo $status === $claim_status ? 'selected' : ''; ?>
                                >
                                    <?php echo $claim_status; ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>


                <div style="margin-top:1rem;display:flex;gap:10px;flex-wrap:wrap;">

                    <button type="submit" class="btn btn-primary">

                        <i class="fas fa-search"></i>
                        Search Claims

                    </button>


                    <a href="claims.php" class="btn btn-outline">

                        <i class="fas fa-redo"></i>
                        Clear Filters

                    </a>

                </div>

            </form>

        </div>


        <!-- =================================================
             CLAIMS TABLE
        ================================================== -->

        <div class="spec-table-card">

            <div class="dash-header">

                <div>

                    <h3>
                        <i class="fas fa-file-invoice text-blue"></i>
                        School-wide Student Claims
                    </h3>

                    <p>
                        <?php echo count($claims); ?> matching claim(s) found.
                    </p>

                </div>

                <span class="badge-role">Staff View</span>

            </div>


            <?php if (!empty($claims)): ?>

                <div class="table-responsive">

                    <table class="styled-table">

                        <thead>

                            <tr>
                                <th>Student</th>
                                <th>Student ID</th>
                                <th>Found Item</th>
                                <th>Claim Message</th>
                                <th>Date Submitted</th>
                                <th>Claim Status</th>
                                <th>Action</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($claims as $claim): ?>

                                <tr>

                                    <td>

                                        <strong>
                                            <?php
                                            echo htmlspecialchars(
                                                $claim['claimant_name'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            );
                                            ?>
                                        </strong>

                                        <br>

                                        <small>
                                            <?php
                                            echo htmlspecialchars(
                                                $claim['claimant_email'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            );
                                            ?>
                                        </small>

                                    </td>


                                    <td>

                                        <?php
                                        echo htmlspecialchars(
                                            $claim['claimant_id'] ?? 'N/A',
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php
                                        echo htmlspecialchars(
                                            $claim['item_title'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php
                                        $message = $claim['claim_message'] ?? '';

                                        $short_message = mb_strlen($message) > 70
                                            ? mb_substr($message, 0, 70) . '...'
                                            : $message;

                                        echo htmlspecialchars(
                                            $short_message,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php echo format_date($claim['created_at']); ?>

                                    </td>


                                    <td>

                                        <?php
                                        if ($claim['owner_response'] === 'Approved') {
                                            echo '<span class="badge bg-light-green text-green">Approved</span>';

                                        } elseif ($claim['owner_response'] === 'Rejected') {
                                            echo '<span class="badge bg-light-gold text-gold">Rejected</span>';

                                        } else {
                                            echo '<span class="badge bg-light-blue text-blue">Pending</span>';
                                        }
                                        ?>

                                    </td>


                                    <td>

                                        <a
                                            href="../item.php?id=<?php echo (int) $claim['item_id']; ?>"
                                            class="btn btn-outline"
                                            title="View Found Item"
                                        >

                                            <i class="fas fa-eye"></i>

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div style="text-align:center;padding:2rem;">

                    <i
                        class="fas fa-clipboard-list"
                        style="font-size:3rem;color:#94a3b8;"
                    ></i>

                    <h3>No Student Claims Found</h3>

                    <p>
                        There are no claims matching your search criteria.
                    </p>

                    <a href="claims.php" class="btn btn-outline">
                        View All Claims
                    </a>

                </div>

            <?php endif; ?>

        </div>

    </main>

</div>


<?php
mysqli_close($conn);

include_once '../includes/footer.php';
?>
