
<?php
// ================================================================
// SCHOOL LOST & FOUND PORTAL
// Shared Header and Role-Based Navigation
// ================================================================

// Ensure the project base URL is available.
if (!defined('PROJECT_BASE')) {
    define('PROJECT_BASE', '/School-Lost-found-portal');
}

$app_base = PROJECT_BASE;

// Start session if it has not already started.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Identify the currently logged-in user's role.
$user_role = $_SESSION['user_role'] ?? null;
$is_logged_in = isset($_SESSION['user_id']);

// Determine the correct dashboard for each role.
$dashboard_link = $app_base . '/index.php';

if ($is_logged_in) {

    if ($user_role === 'admin') {
        $dashboard_link = $app_base . '/admin/dashboard.php';

    } elseif ($user_role === 'staff') {
        $dashboard_link = $app_base . '/staff/dashboard.php';

    } else {
        $dashboard_link = $app_base . '/student/dashboard.php';
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>School Lost & Found Portal</title>

    <!-- Basic Icons -->
    <link
        href="https://cdn.boxicons.com/3.0.8/fonts/basic/boxicons.min.css"
        rel="stylesheet">
    <!-- Filled Icons -->
    <link href="https://cdn.boxicons.com/3.0.8/fonts/filled/boxicons-filled.min.css" rel="stylesheet" >

    <!-- Brand Icons -->
    <link
        href="https://cdn.boxicons.com/3.0.8/fonts/brands/boxicons-brands.min.css" rel="stylesheet">
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com" >
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin >
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet" >
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" >
    <!-- Custom CSS -->
    <link
        rel="stylesheet"
        href="<?php echo $app_base; ?>/assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>"
    >
    <link rel="icon" type="image/png" href="/School-Lost-found-portal/favicon.png">
</head>
<body>
    <!-- =====================================================
         MAIN NAVIGATION
    ====================================================== -->
    <header class="main-navbar">
        <div class="nav-container">
            <!-- Brand Logo -->
            <a href="<?php echo $app_base; ?>/index.php" class="nav-logo">
                <i class="fas fa-search-location text-green"></i>
                <span>Lost<span class="text-blue">&</span>Found</span>
            </a>
            <!-- Mobile Toggle -->
            <label for="nav-toggle" class="nav-toggle-label" >
                <i class="bx bx-bell"></i>
                <i id="hamburger" class="bx bx-menu-right" ></i>
            </label>
            <!-- Navigation Links -->
            <nav class="nav-menu">
                <a href="<?php echo $app_base; ?>/index.php" class="nav-link" >
                    Home
                </a>
                <a href="<?php echo $app_base; ?>/search.php"
                    class="nav-link" >
                    Browse Items
                </a>
                <?php if ($is_logged_in && $user_role === 'student'): ?>
                    <a href="<?php echo $dashboard_link; ?>" class="nav-link nav-highlight">
                        <i class="fas fa-th-large"></i>
                        Dashboard
                    </a>
                    <a href="<?php echo $app_base; ?>/student/profile.php" class="nav-link mobile-sidebar-link">
                        <i class="fas fa-user-circle"></i>
                        Profile Settings
                    </a>
                    <a href="<?php echo $app_base; ?>/student/my-items.php" class="nav-link mobile-sidebar-link">
                        <i class="fas fa-list-ul"></i>
                        My Reports
                    </a>
                    <a href="<?php echo $app_base; ?>/student/add-item.php" class="nav-link mobile-sidebar-link">
                        <i class="fas fa-plus-circle"></i>
                        Post New Item
                    </a>
                    <a href="<?php echo $app_base; ?>/student/claims.php" class="nav-link mobile-sidebar-link">
                        <i class="fas fa-gavel"></i>
                        Manage Claims
                    </a>
                    <a href="<?php echo $app_base; ?>/student/messages.php" class="nav-link mobile-sidebar-link">
                        <i class="fas fa-envelope"></i>
                        Message Box
                    </a>
                    <a href="<?php echo $app_base; ?>/logout.php" class="btn btn-primary nav-btn">
                        <i class="fas fa-sign-out-alt"></i>
                        Logout
                    </a>
                <?php endif; ?>
                <?php if ($is_logged_in && $user_role !== 'student'): ?>
                    <!-- Role-Based Dashboard -->
                    <a href="<?php echo $dashboard_link; ?>" class="nav-link nav-highlight" >

                        <i class="fas fa-th-large"></i>

                        <?php
                        if ($user_role === 'admin') {
                            echo 'Admin Panel';

                        } elseif ($user_role === 'staff') {
                            echo 'Staff Dashboard';

                        } else {
                            echo 'Student Dashboard';
                        }
                        ?>
                    </a>
                    <!-- Student Navigation -->
                    <?php if ($user_role === 'student'): ?>
                        <a href="<?php echo $app_base; ?>/student/messages.php"
                            class="nav-link" >
                            <i class="fas fa-envelope"></i>
                            Messages
                        </a>
                    <?php endif; ?>
                    <!-- Profile -->
                    <?php if ($user_role === 'student' || $user_role === 'staff'): ?>
                        <a href="<?php echo $app_base; ?>/student/profile.php" class="nav-link" >
                            <i class="fas fa-user-circle"></i>
                            Profile
                        </a>
                    <?php endif; ?>
                    <!-- Logout -->
                    <a href="<?php echo $app_base; ?>/logout.php" class="nav-btn">
                        <i class="fas fa-sign-out-alt"></i>
                        Logout
                    </a>
                <?php elseif (!$is_logged_in): ?>
                    <!-- Guest Navigation -->
                    <a href="<?php echo $app_base; ?>/login.php" class="nav-link"><i class="fas fa-sign-in-alt"></i>Login</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <!-- Page Content -->

    <main class="page-container">
