
<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';

if (isset($_SESSION['user_id'])) {

    if (!empty($_SESSION['must_change_password'])) {
        header("Location: student/change_password.php");
        exit();
    }

    if ($_SESSION['user_role'] === 'admin') {
        header("Location: admin/dashboard.php");
        exit();
    }

    header("Location: " . get_dashboard_url($_SESSION['user_role']));
    exit();
}

$error_msg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $admin_id = trim($_POST['admin_id'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($admin_id === '' || $password === '') {

        $error_msg = "Please enter your administrator ID and password.";

    } else {

        $login_result = login_admin($conn, $admin_id, $password);

        if ($login_result === true) {

            header("Location: admin/dashboard.php");
            exit();

        } else {

            $error_msg = $login_result;
        }
    }
}

$base_path = "";
include_once 'includes/header.php';
?>

<div class="auth-wrapper">

    <div class="auth-card">

        <div class="auth-header">

            <i class="fas fa-user-shield fa-3x"></i>

            <h2>Administrator Login</h2>

            <p>
                Restricted access for authorized
                University Lost & Found administrators.
            </p>

        </div>

        <?php if (!empty($error_msg)): ?>

            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_msg); ?>
            </div>

        <?php endif; ?>

        <form method="POST"
              action="admin_login.php"
              class="auth-form">

            <div class="form-group">

                <label for="admin_id">
                    <i class="fas fa-id-card"></i>
                    Administrator ID
                </label>

                <input
                    type="text"
                    id="admin_id"
                    name="admin_id"
                    placeholder="Enter administrator ID"
                    required
                    autocomplete="username"
                    value="<?php echo htmlspecialchars($_POST['admin_id'] ?? ''); ?>"
                >

            </div>

            <div class="form-group">

                <label for="password">
                    <i class="fas fa-lock"></i>
                    Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                    autocomplete="current-password"
                >

            </div>

            <button type="submit"
                    class="btn btn-primary btn-full btn-large">

                <i class="fas fa-sign-in-alt"></i>
                Administrator Login

            </button>

        </form>

        <div class="auth-footer">

            <p>
                This portal is restricted to authorized administrators.
            </p>

            <p>
                <a href="login.php" class="text-blue">
                    Back to Login Selection
                </a>
            </p>

        </div>

    </div>

</div>

<?php
mysqli_close($conn);
include_once 'includes/footer.php';
?>
