
<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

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

    $index_number = trim($_POST['index_number'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($index_number === '' || $password === '') {
        $error_msg = "Please enter your index number and password.";
    } else {

        $login_result = login_student(
            $conn,
            $index_number,
            $password
        );

        if ($login_result === true) {

            if (!empty($_SESSION['must_change_password'])) {
                header("Location: student/change_password.php");
            } else {
                header("Location: student/dashboard.php");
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
            <h2>Student Login</h2>
            <p>
                Welcome to the University Lost & Found Portal.
                Login using your university index number.
            </p>
        </div>

        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="student_login.php" class="auth-form">

            <div class="form-group">

                <label for="index_number">
                    <i class="fas fa-id-card"></i>
                    University Index Number
                </label>

                <input
                    type="text"
                    id="index_number"
                    name="index_number"
                    placeholder="e.g. ITE22001"
                    required
                    autocomplete="username"
                    value="<?php echo htmlspecialchars($_POST['index_number'] ?? ''); ?>"
                >

            </div>

            <div class="form-group">

                <label for="password">
                    <i class="fas fa-lock"></i>
                    Password
                </label>

                <div class="password-box">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                        autocomplete="current-password"
                    >

                    <i class="bx bx-eye-slash" id="eye-icon"></i>

                </div>

            </div>

            <button type="submit" class="btn btn-primary btn-full btn-large">
                <i class="fas fa-sign-in-alt"></i>
                Student Login
            </button>

        </form>

        <div class="auth-footer">
            <p>
                Having trouble accessing your account?
                Contact your school administrator.
            </p>

            <p>
                <a href="index.php" class="text-blue">
                    Back to Home
                </a>
            </p>
        </div>

    </div>

</div>

<?php
mysqli_close($conn);
include_once 'includes/footer.php';
?>
