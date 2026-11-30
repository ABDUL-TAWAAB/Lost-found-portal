
<?php
// ============================================================
// SCHOOL LOST & FOUND PORTAL
// Student and Staff Account Activation
// File: activate_account.php
// ============================================================

require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/mail_config.php';

if (isset($_SESSION['user_id'])) {
    header("Location: " . get_dashboard_url($_SESSION['user_role']));
    exit();
}

// Accept only student or staff.
$role = $_GET['role'] ?? $_POST['role'] ?? 'student';

if (!in_array($role, ['student', 'staff'], true)) {
    $role = 'student';
}

$error_msg = '';
$success_msg = '';

// CSRF protection.
if (empty($_SESSION['activation_csrf'])) {
    $_SESSION['activation_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $identifier = trim($_POST['identifier'] ?? '');
    $submitted_role = $_POST['role'] ?? '';
    $csrf_token = $_POST['csrf_token'] ?? '';

    if (!in_array($submitted_role, ['student', 'staff'], true)) {
        $error_msg = "Invalid activation request.";
    } elseif (
        !hash_equals($_SESSION['activation_csrf'], $csrf_token)
    ) {
        $error_msg = "Invalid request. Please refresh the page and try again.";
    } elseif ($identifier === '') {
        $error_msg = "Please enter your identification number.";
    } else {

        $role = $submitted_role;

        // Find the account.
        $query = "
            SELECT
                id,
                full_name,
                email,
                must_change_password,
                account_status
            FROM users
            WHERE student_staff_id = ?
            AND role = ?
            LIMIT 1
        ";

        $stmt = mysqli_prepare($conn, $query);
        mysqli_stmt_bind_param($stmt, "ss", $identifier, $role);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        mysqli_stmt_close($stmt);

        if (
            !$user ||
            $user['account_status'] !== 'active' ||
            (int)$user['must_change_password'] !== 1
        ) {

            $error_msg = "We could not process this activation. Check your ID or contact the school administrator.";

        } else {

            $user_id = (int)$user['id'];

            // Allow at most 3 OTP requests within 10 minutes.
            $limit_query = "
                SELECT COUNT(*) AS total
                FROM auth_otps
                WHERE user_id = ?
                AND purpose = 'activation'
                AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
            ";

            $limit_stmt = mysqli_prepare($conn, $limit_query);
            mysqli_stmt_bind_param($limit_stmt, "i", $user_id);
            mysqli_stmt_execute($limit_stmt);

            $limit_result = mysqli_stmt_get_result($limit_stmt);
            $limit_data = mysqli_fetch_assoc($limit_result);

            mysqli_stmt_close($limit_stmt);

            if ((int)$limit_data['total'] >= 3) {

                $error_msg = "You have requested too many OTP codes. Please try again after 10 minutes.";

            } else {

                // Generate a six-digit OTP.
                $otp = (string) random_int(100000, 999999);

                // Hash the OTP before storing it.
                $otp_hash = password_hash($otp, PASSWORD_DEFAULT);

                // OTP expires after five minutes.
                $expires_at = date('Y-m-d H:i:s', time() + 300);

                $insert_query = "
                    INSERT INTO auth_otps
                    (user_id, otp_hash, purpose, expires_at)
                    VALUES (?, ?, 'activation', ?)
                ";

                $insert_stmt = mysqli_prepare($conn, $insert_query);

                mysqli_stmt_bind_param(
                    $insert_stmt,
                    "iss",
                    $user_id,
                    $otp_hash,
                    $expires_at
                );

                if (mysqli_stmt_execute($insert_stmt)) {

                    $otp_id = mysqli_insert_id($conn);

                    // Send OTP to the registered email address.
                    $email_sent = sendOTPEmail(
                        $user['email'],
                        $user['full_name'],
                        $otp
                    );

                    if ($email_sent) {

                        // Invalidate previous unused activation OTPs.
                        $invalidate_query = "
                            UPDATE auth_otps
                            SET used_at = NOW()
                            WHERE user_id = ?
                            AND purpose = 'activation'
                            AND used_at IS NULL
                            AND id != ?
                        ";

                        $invalidate_stmt = mysqli_prepare(
                            $conn,
                            $invalidate_query
                        );

                        mysqli_stmt_bind_param(
                            $invalidate_stmt,
                            "ii",
                            $user_id,
                            $otp_id
                        );

                        mysqli_stmt_execute($invalidate_stmt);
                        mysqli_stmt_close($invalidate_stmt);

                        // Save pending activation information.
                        $_SESSION['pending_activation_user_id'] = $user_id;
                        $_SESSION['pending_activation_role'] = $role;
                        $_SESSION['pending_activation_otp_id'] = $otp_id;

                        // Redirect to OTP verification.
                        header("Location: verify_otp.php");
                        exit();

                    } else {

                        // Remove OTP if email delivery failed.
                        $delete_query = "
                            DELETE FROM auth_otps
                            WHERE id = ?
                        ";

                        $delete_stmt = mysqli_prepare(
                            $conn,
                            $delete_query
                        );

                        mysqli_stmt_bind_param(
                            $delete_stmt,
                            "i",
                            $otp_id
                        );

                        mysqli_stmt_execute($delete_stmt);
                        mysqli_stmt_close($delete_stmt);

                        error_log("Activation OTP email delivery failed.");

                        $error_msg = "We could not send your verification code. Please try again later.";
                    }

                } else {

                    error_log("OTP insertion failed: " . mysqli_stmt_error($insert_stmt));

                    $error_msg = "Unable to process your request. Please try again.";
                }

                mysqli_stmt_close($insert_stmt);
            }
        }
    }
}

$base_path = '';
include_once 'includes/header.php';
?>

<div class="auth-wrapper">

    <div class="auth-card">

        <div class="auth-header">

            <h2>Activate Your Account</h2>

            <p>
                Verify your registered email address to create
                your personal portal password.
            </p>

        </div>

        <?php if (!empty($error_msg)): ?>

            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_msg); ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="activate_account.php" class="auth-form">

            <input
                type="hidden"
                name="role"
                value="<?php echo htmlspecialchars($role); ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION['activation_csrf']); ?>"
            >

            <div class="form-group">

                <label for="identifier">
                    <i class="fas fa-id-card"></i>

                    <?php echo $role === 'student'
                        ? 'University Index Number'
                        : 'Staff ID'; ?>

                </label>

                <input
                    type="text"
                    id="identifier"
                    name="identifier"
                    placeholder="<?php echo $role === 'student'
                        ? 'Enter your index number'
                        : 'Enter your staff ID'; ?>"
                    required
                    autocomplete="username"
                    value="<?php echo htmlspecialchars($_POST['identifier'] ?? ''); ?>"
                >

            </div>

            <button
                type="submit"
                class="btn btn-primary btn-full btn-large"
            >
                <i class="fas fa-envelope"></i>
                Send Verification Code
            </button>

        </form>

        <div class="auth-footer">

            <p>
                <?php if ($role === 'student'): ?>
                    Are you a staff member?
                    <a href="activate_account.php?role=staff" class="text-blue">
                        Activate Staff Account
                    </a>
                <?php else: ?>
                    Are you a student?
                    <a href="activate_account.php?role=student" class="text-blue">
                        Activate Student Account
                    </a>
                <?php endif; ?>
            </p>

            <p>
                <a
                    href="<?php echo $role === 'student'
                        ? 'student_login.php'
                        : 'staff_login.php'; ?>"
                    class="text-blue"
                >
                    Back to Login
                </a>
            </p>

        </div>

    </div>

</div>

<?php
mysqli_close($conn);
include_once 'includes/footer.php';
?>
