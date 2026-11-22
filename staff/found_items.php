
<?php
// ================================================================
// STAFF FOUND ITEMS MANAGEMENT
// staff/found_items.php
// ================================================================

require_once '../includes/db.php';
require_once '../includes/session.php';
require_once '../includes/functions.php';

// Only authenticated staff can access this page.
check_staff();

// ------------------------------------------------
// SEARCH AND FILTER VALUES
// ------------------------------------------------

$keyword = trim($_GET['keyword'] ?? '');
$category_id = isset($_GET['category']) ? (int) $_GET['category'] : 0;
$status = trim($_GET['status'] ?? '');

$allowed_statuses = ['Open', 'Claimed', 'Returned'];

if (!in_array($status, $allowed_statuses, true)) {
    $status = '';
}

// ------------------------------------------------
// FETCH CATEGORIES
// ------------------------------------------------

$categories = [];

$category_query = "
    SELECT id, category_name
    FROM categories
    ORDER BY category_name ASC
";

$category_result = mysqli_query($conn, $category_query);

if ($category_result) {
    while ($row = mysqli_fetch_assoc($category_result)) {
        $categories[] = $row;
    }
}

// ------------------------------------------------
// FETCH ALL FOUND ITEMS WITH FILTERS
// ------------------------------------------------

$items = [];

$sql = "
    SELECT
        i.id,
        i.title,
        i.description,
        i.image,
        i.location,
        i.date_lost_found,
        i.status,
        i.created_at,
        c.category_name,
        u.full_name AS reporter_name
    FROM items i
    INNER JOIN categories c ON i.category_id = c.id
    INNER JOIN users u ON i.user_id = u.id
    WHERE i.item_type = 'Found'
    AND (
        ? = ''
        OR i.title LIKE ?
        OR i.description LIKE ?
        OR u.full_name LIKE ?
    )
    AND (? = 0 OR i.category_id = ?)
    AND (? = '' OR i.status = ?)
    ORDER BY i.created_at DESC
";

$stmt = mysqli_prepare($conn, $sql);

if ($stmt) {

    $keyword_like = '%' . $keyword . '%';

    mysqli_stmt_bind_param(
        $stmt,
        "ssssiiss",
        $keyword,
        $keyword_like,
        $keyword_like,
        $keyword_like,
        $category_id,
        $category_id,
        $status,
        $status
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }

    mysqli_stmt_close($stmt);
}

// ------------------------------------------------
// PAGE INFORMATION
// ------------------------------------------------

$page_title = "Found Items Management";
$base_path = "../";

include_once '../includes/header.php';
?>

<div class="dashboard-layout">

    <!-- =====================================================
         STAFF SIDEBAR
    ====================================================== -->

    <aside class="dash-sidebar">

        <div class="sidebar-profile">

            <div class="sidebar-avatar"
                 style="display:flex;align-items:center;justify-content:center;background:#e0f2fe;">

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

            <a href="found_items.php" class="sidebar-link active">
                <i class="fas fa-box-open"></i>
                Found Items
            </a>

            <a href="claims.php" class="sidebar-link">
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

                <h2>Found Items Management</h2>

                <p>
                    View and monitor found items reported across the school.
                </p>

            </div>

        </div>


        <!-- =================================================
             SEARCH AND FILTERS
        ================================================== -->

        <div class="spec-table-card" style="margin-bottom: 1.5rem;">

            <h3 style="margin-bottom: 1rem;">
                <i class="fas fa-filter text-blue"></i>
                Search and Filter Items
            </h3>

            <form method="GET" action="found_items.php">

                <div style="
                    display:grid;
                    grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
                    gap:15px;
                ">

                    <div>

                        <label for="keyword">Search</label>

                        <input
                            type="text"
                            name="keyword"
                            id="keyword"
                            class="form-control"
                            placeholder="Item, description or reporter"
                            value="<?php echo htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'); ?>"
                        >

                    </div>


                    <div>

                        <label for="category">Category</label>

                        <select
                            name="category"
                            id="category"
                            class="form-control"
                        >

                            <option value="0">All Categories</option>

                            <?php foreach ($categories as $category): ?>

                                <option
                                    value="<?php echo (int) $category['id']; ?>"
                                    <?php echo $category_id === (int) $category['id'] ? 'selected' : ''; ?>
                                >

                                    <?php
                                    echo htmlspecialchars(
                                        $category['category_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    );
                                    ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <div>

                        <label for="status">Item Status</label>

                        <select
                            name="status"
                            id="status"
                            class="form-control"
                        >

                            <option value="">All Statuses</option>

                            <?php foreach ($allowed_statuses as $item_status): ?>

                                <option
                                    value="<?php echo $item_status; ?>"
                                    <?php echo $status === $item_status ? 'selected' : ''; ?>
                                >

                                    <?php echo $item_status; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                </div>


                <div style="margin-top: 1rem; display:flex; gap:10px; flex-wrap:wrap;">

                    <button type="submit" class="btn btn-primary">

                        <i class="fas fa-search"></i>
                        Search Items

                    </button>

                    <a href="found_items.php" class="btn btn-outline">

                        <i class="fas fa-redo"></i>
                        Clear Filters

                    </a>

                </div>

            </form>

        </div>


        <!-- =================================================
             FOUND ITEMS TABLE
        ================================================== -->

        <div class="spec-table-card">

            <div class="dash-header">

                <div>

                    <h3>
                        <i class="fas fa-box-open text-blue"></i>
                        School Found Items
                    </h3>

                    <p>
                        Showing <?php echo count($items); ?> matching item(s).
                    </p>

                </div>

                <span class="badge-role">
                    Staff View
                </span>

            </div>


            <?php if (!empty($items)): ?>

                <div class="table-responsive">

                    <table class="styled-table">

                        <thead>

                            <tr>
                                <th>Photo</th>
                                <th>Item</th>
                                <th>Category</th>
                                <th>Reported By</th>
                                <th>Location</th>
                                <th>Date Found</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($items as $item): ?>

                                <tr>

                                    <td>

                                        <img
                                            src="../assets/uploads/<?php echo htmlspecialchars($item['image'] ?: 'default-item.png', ENT_QUOTES, 'UTF-8'); ?>"
                                            alt="Found item"
                                            class="table-thumbnail"
                                            onerror="this.src='../assets/uploads/default-item.png'"
                                        >

                                    </td>


                                    <td>

                                        <strong>
                                            <?php
                                            echo htmlspecialchars(
                                                $item['title'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            );
                                            ?>
                                        </strong>

                                    </td>


                                    <td>

                                        <?php
                                        echo htmlspecialchars(
                                            $item['category_name'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php
                                        echo htmlspecialchars(
                                            $item['reporter_name'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php
                                        echo htmlspecialchars(
                                            $item['location'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        );
                                        ?>

                                    </td>


                                    <td>

                                        <?php echo format_date($item['date_lost_found']); ?>

                                    </td>


                                    <td>

                                        <?php echo get_status_badge($item['status']); ?>

                                    </td>


                                    <td>

                                        <a
                                            href="../item.php?id=<?php echo (int) $item['id']; ?>"
                                            class="btn btn-outline"
                                            title="View Item"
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
                        class="fas fa-box-open"
                        style="font-size:3rem;color:#94a3b8;"
                    ></i>

                    <h3>No Found Items Available</h3>

                    <p>
                        No found items match your search or filter criteria.
                    </p>

                    <a href="found_items.php" class="btn btn-outline">
                        View All Found Items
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
