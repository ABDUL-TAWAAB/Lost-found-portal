
<?php
// ============================================================
// SCHOOL LOST & FOUND PORTAL
// First-Time Password Creation
// File: create_password.php
// ============================================================

require_once 'includes/auth.php';

// Only users who successfully verified their activation OTP
// can access this page.
if (
    empty($_SESSION['activation_verified_user_id']) ||
    empty($_SESSION['activation_verified_role']) ||
    empty($_SESSION['activation_verified_at'])
) {
    header("Location: activate_account.php");
    exit();
}

// Verification must be recent (within 10 minutes).
if (time() - (int)$_SESSION['activation_verified_at'] > 600) {

    unset(
        $_SESSION['activation_verified_user_id'],
        $_SESSION['activation_verified_role'],
        $_SESSION['activation_verified_at']
    );

    header("Location: activate_account.php");
    exit();
}

$user_id = (int)$_SESSION['activation_verified_user_id'];
$role = $_SESSION['activation_verified_role'];

if (!in_array($role, ['student', 'staff'], true)) {
    header("Location: activate_account.php");
    exit();
}

$error_msg = '';
$success_msg = '';

// CSRF protection.
if (empty($_SESSION['create_password_csrf'])) {
    $_SESSION['create_password_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $csrf_token = $_POST['csrf_token'] ?? '';

    if (
        !hash_equals($_SESSION['create_password_csrf'], $csrf_token)
    ) {

        $error_msg = "Invalid request. Please refresh the page.";

    } elseif ($password === '' || $confirm_password === '') {

        $error_msg = "Please complete both password fields.";

    } elseif (strlen($password) < 6) {

        $error_msg = "Your password must contain at least 6 characters.";

    } elseif (strlen($password) > 72) {

        $error_msg = "Your password must not exceed 72 bytes.";

    } elseif ($password !== $confirm_password) {

        $error_msg = "The passwords do not match.";

    } else {

        // Confirm that the account still needs activation.
        $query = "
            SELECT
                id,
                full_name,
                student_staff_id,
                email,
                role,
                must_change_password,
                account_status
            FROM users
            WHERE id = ?
            LIMIT 1
        ";

        $stmt = mysqli_prepare($conn, $query);

        mysqli_stmt_bind_param($stmt, "i", $user_id);

        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        mysqli_stmt_close($stmt);

        if (
            !$user ||
            $user['role'] !== $role ||
            $user['account_status'] !== 'active' ||
            (int)$user['must_change_password'] !== 1
        ) {

            $error_msg = "Your account cannot be activated. Please contact the administrator.";

        } else {

            // Hash the new permanent password.
            $password_hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            if ($password_hash === false) {

                $error_msg = "Unable to secure your password. Please try again.";

            } else {

                // Save password and complete account activation.
                $update_query = "
                    UPDATE users
                    SET
                        password = ?,
                        must_change_password = 0
                    WHERE id = ?
                    AND role = ?
                    AND account_status = 'active'
                    AND must_change_password = 1
                ";

                $update_stmt = mysqli_prepare(
                    $conn,
                    $update_query
                );

                mysqli_stmt_bind_param(
                    $update_stmt,
                    "sis",
                    $password_hash,
                    $user_id,
                    $role
                );

                if (mysqli_stmt_execute($update_stmt)) {

                    $updated = mysqli_stmt_affected_rows($update_stmt);

                    if ($updated === 1) {

                        // Create authenticated session.
                        session_regenerate_id(true);

                        $_SESSION['user_id'] = (int)$user['id'];
                        $_SESSION['user_name'] = $user['full_name'];
                        $_SESSION['user_email'] = $user['email'];
                        $_SESSION['user_role'] = $user['role'];
                        $_SESSION['user_id_card'] = $user['student_staff_id'];

                        $_SESSION['must_change_password'] = 0;
                        $_SESSION['last_activity'] = time();

                        // Remove activation session information.
                        unset(
                            $_SESSION['activation_verified_user_id'],
                            $_SESSION['activation_verified_role'],
                            $_SESSION['activation_verified_at'],
                            $_SESSION['create_password_csrf'],
                            $_SESSION['activation_csrf'],
                            $_SESSION['verify_otp_csrf']
                        );

                        mysqli_stmt_close($update_stmt);

                        // Send user to the correct dashboard.
                        header("Location: " . get_dashboard_url($role));
                        exit();

                    } else {

                        $error_msg = "Your account may already have been activated. Please try logging in.";
                    }

                } else {

                    error_log(
                        "Password update failed: " .
                        mysqli_stmt_error($update_stmt)
                    );

                    $error_msg = "Unable to save your password. Please try again.";
                }

                mysqli_stmt_close($update_stmt);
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

            <h2>Create Your Password</h2>

            <p>
                Your email has been verified successfully.
                Create a personal password to access your account.
            </p>

        </div>

        <?php if (!empty($error_msg)): ?>

            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_msg); ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="create_password.php" class="auth-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION['create_password_csrf']); ?>"
            >

            <div class="form-group">

                <label for="password">
                    <i class="fas fa-lock"></i>
                    New Password
                </label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Create your password"
                    minlength="6"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >

            </div>

            <div class="form-group">

                <label for="confirm_password">
                    <i class="fas fa-lock"></i>
                    Confirm Password
                </label>

                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Enter your password again"
                    minlength="6"
                    maxlength="72"
                    autocomplete="new-password"
                    required
                >

            </div>

            <p class="text-muted">
                Your password must contain at least 6 characters.
            </p>

            <button
                type="submit"
                class="btn btn-primary btn-full btn-large"
            >
                <i class="fas fa-check-circle"></i>
                Save Password & Continue
            </button>

        </form>

        <div class="auth-footer">

            <p>
                Your password will be used for future logins.
            </p>

        </div>

    </div>

</div>

<?php
mysqli_close($conn);
include_once 'includes/footer.php';
?>
