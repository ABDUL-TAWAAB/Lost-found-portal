
<?php
require_once 'includes/session.php';

if (isset($_SESSION['user_id'])) {

    if (!empty($_SESSION['must_change_password'])) {
        header("Location: student/change_password.php");
        exit();
    }

    switch ($_SESSION['user_role']) {

        case 'student':
            header("Location: student/dashboard.php");
            break;

        case 'staff':
            header("Location: staff/dashboard.php");
            break;

        case 'admin':
            header("Location: admin/dashboard.php");
            break;

        default:
            header("Location: index.php");
    }

    exit();
}

$base_path = "";
include_once 'includes/header.php';
?>

<div class="auth-wrapper">

    <div class="auth-card width-medium">

        <div class="auth-header">
            <h2>Welcome to Lost & Found</h2>

            <p>
                Select your account type to access
                the University Lost & Found Portal.
            </p>
        </div>

        <div class="auth-form">

            <div class="form-group">
                <a href="student_login.php"
                   class="btn btn-primary btn-large btn-full">
                    <i class="fas fa-graduation-cap"></i>
                    Student Login
                </a>
            </div>

            <div class="form-group">
                <a href="staff_login.php"
                   class="btn btn-primary btn-large btn-full">
                    <i class="fas fa-briefcase"></i>
                    Staff Login
                </a>
            </div>

            <div class="form-group">
                <a href="admin_login.php"
                   class="btn btn-primary btn-large btn-full">
                    <i class="fas fa-user-shield"></i>
                    Administrator Login
                </a>
            </div>

        </div>

        <div class="auth-footer">
            <p>
                Need assistance accessing your account?
                Please contact the school administrator.
            </p>

            <p>
                <a href="index.php" class="text-blue">
                    Back to Home
                </a>
            </p>
        </div>

    </div>

</div>

<?php include_once 'includes/footer.php'; ?>
