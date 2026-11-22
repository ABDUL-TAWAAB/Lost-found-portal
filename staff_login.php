
<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';

if (isset($_SESSION['user_id'])) {

    if (!empty($_SESSION['must_change_password'])) {
        header("Location: student/change_password.php");
        exit();
    }

    header("Location: " . get_dashboard_url($_SESSION['user_role']));
    exit();
}

$error_msg = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $staff_id = trim($_POST['staff_id'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($staff_id === '' || $password === '') {

        $error_msg = "Please enter your staff ID and password.";

    } else {

        $login_result = login_staff($conn, $staff_id, $password);

        if ($login_result === true) {

            if (!empty($_SESSION['must_change_password'])) {
                header("Location: student/change_password.php");
            } else {
                header("Location: staff/dashboard.php");
            }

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
            <h2>Staff Login</h2>

            <p>
                Access the University Lost & Found Portal
                using your official staff identification number.
            </p>
        </div>

        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="staff_login.php" class="auth-form">

            <div class="form-group">

                <label for="staff_id">
                    <i class="fas fa-id-card"></i>
                    Staff ID
                </label>

                <input
                    type="text"
                    id="staff_id"
                    name="staff_id"
                    placeholder="Enter your staff ID"
                    required
                    autocomplete="username"
                    value="<?php echo htmlspecialchars($_POST['staff_id'] ?? ''); ?>"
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
                    required
                    autocomplete="current-password"
                    placeholder="Enter your password"
                >

            </div>

            <button type="submit" class="btn btn-primary btn-full btn-large">
                <i class="fas fa-sign-in-alt"></i>
                Staff Login
            </button>

        </form>

        <div class="auth-footer">
            <p>
                Having trouble accessing your account?
                Contact your school administrator.
            </p>

            <p>
                <a href="index.php" class="text-blue">Back to Home</a>
            </p>
        </div>

    </div>

</div>

<?php
mysqli_close($conn);
include_once 'includes/footer.php';
?>
