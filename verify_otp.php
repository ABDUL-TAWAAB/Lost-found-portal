
<?php
// ============================================================
// SCHOOL LOST & FOUND PORTAL
// OTP Verification
// File: verify_otp.php
// ============================================================

require_once 'includes/auth.php';

// Ensure activation was started.
if (
    empty($_SESSION['pending_activation_user_id']) ||
    empty($_SESSION['pending_activation_role']) ||
    empty($_SESSION['pending_activation_otp_id'])
) {
    header("Location: activate_account.php");
    exit();
}

$error_msg = '';

$user_id = (int) $_SESSION['pending_activation_user_id'];
$role = $_SESSION['pending_activation_role'];
$otp_id = (int) $_SESSION['pending_activation_otp_id'];

// Validate pending role.
if (!in_array($role, ['student', 'staff'], true)) {
    header("Location: activate_account.php");
    exit();
}

// Create CSRF token.
if (empty($_SESSION['verify_otp_csrf'])) {
    $_SESSION['verify_otp_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $otp = trim($_POST['otp'] ?? '');
    $csrf_token = $_POST['csrf_token'] ?? '';

    if (
        !hash_equals($_SESSION['verify_otp_csrf'], $csrf_token)
    ) {

        $error_msg = "Invalid request. Please refresh the page.";

    } elseif (!preg_match('/^[0-9]{6}$/', $otp)) {

        $error_msg = "Please enter a valid six-digit verification code.";

    } else {

        // Get the pending OTP.
        $query = "
            SELECT
                id,
                otp_hash,
                attempts,
                expires_at,
                used_at
            FROM auth_otps
            WHERE id = ?
            AND user_id = ?
            AND purpose = 'activation'
            LIMIT 1
        ";

        $stmt = mysqli_prepare($conn, $query);

        mysqli_stmt_bind_param(
            $stmt,
            "ii",
            $otp_id,
            $user_id
        );

        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $otp_record = mysqli_fetch_assoc($result);

        mysqli_stmt_close($stmt);

        if (!$otp_record) {

            $error_msg = "Verification code not found. Please request a new code.";

        } elseif ($otp_record['used_at'] !== null) {

            $error_msg = "This verification code has already been used.";

        } elseif (strtotime($otp_record['expires_at']) <= time()) {

            // Expire the OTP.
            $expire_stmt = mysqli_prepare(
                $conn,
                "UPDATE auth_otps SET used_at = NOW() WHERE id = ? AND used_at IS NULL"
            );

            mysqli_stmt_bind_param($expire_stmt, "i", $otp_id);
            mysqli_stmt_execute($expire_stmt);
            mysqli_stmt_close($expire_stmt);

            $error_msg = "Your verification code has expired. Please request another code.";

        } elseif ((int)$otp_record['attempts'] >= 5) {

            $error_msg = "You have exceeded the maximum verification attempts. Please request another code.";

        } elseif (!password_verify($otp, $otp_record['otp_hash'])) {

            // Increase incorrect attempt count.
            $attempt_stmt = mysqli_prepare(
                $conn,
                "UPDATE auth_otps SET attempts = attempts + 1 WHERE id = ? AND used_at IS NULL"
            );

            mysqli_stmt_bind_param($attempt_stmt, "i", $otp_id);
            mysqli_stmt_execute($attempt_stmt);
            mysqli_stmt_close($attempt_stmt);

            $remaining = 4 - (int)$otp_record['attempts'];

            if ($remaining <= 0) {

                $error_msg = "You have exceeded the maximum verification attempts. Please request another code.";

            } else {

                $error_msg = "Incorrect verification code. You have " .
                    $remaining . " attempt(s) remaining.";
            }

        } else {

            // Confirm that the account still needs activation.
            $account_query = "
                SELECT id, role, must_change_password, account_status
                FROM users
                WHERE id = ?
                LIMIT 1
            ";

            $account_stmt = mysqli_prepare($conn, $account_query);

            mysqli_stmt_bind_param(
                $account_stmt,
                "i",
                $user_id
            );

            mysqli_stmt_execute($account_stmt);

            $account_result = mysqli_stmt_get_result($account_stmt);
            $account = mysqli_fetch_assoc($account_result);

            mysqli_stmt_close($account_stmt);

            if (
                !$account ||
                $account['role'] !== $role ||
                $account['account_status'] !== 'active' ||
                (int)$account['must_change_password'] !== 1
            ) {

                $error_msg = "This account cannot be activated. Please contact the administrator.";

            } else {

                // Mark OTP as used.
                $used_stmt = mysqli_prepare(
                    $conn,
                    "UPDATE auth_otps SET used_at = NOW() WHERE id = ? AND used_at IS NULL AND expires_at > NOW() AND attempts < 5"
                );

                mysqli_stmt_bind_param(
                    $used_stmt,
                    "i",
                    $otp_id
                );

                mysqli_stmt_execute($used_stmt);

                $updated = mysqli_stmt_affected_rows($used_stmt);

                mysqli_stmt_close($used_stmt);

                if ($updated === 1) {

                    // Store verified activation information.
                    $_SESSION['activation_verified_user_id'] = $user_id;
                    $_SESSION['activation_verified_role'] = $role;
                    $_SESSION['activation_verified_at'] = time();

                    // Remove pending OTP information.
                    unset(
                        $_SESSION['pending_activation_user_id'],
                        $_SESSION['pending_activation_role'],
                        $_SESSION['pending_activation_otp_id']
                    );

                    unset($_SESSION['verify_otp_csrf']);

                    header("Location: create_password.php");
                    exit();

                } else {

                    $error_msg = "Verification could not be completed. Please request a new code.";
                }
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

            <h2>Verify Your Email</h2>

            <p>
                Enter the six-digit verification code sent
                to your registered email address.
            </p>

        </div>

        <?php if (!empty($error_msg)): ?>

            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_msg); ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="verify_otp.php" class="auth-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION['verify_otp_csrf']); ?>"
            >

            <div class="form-group">

                <label for="otp">
                    <i class="fas fa-shield-alt"></i>
                    Verification Code
                </label>

                <input
                    type="text"
                    id="otp"
                    name="otp"
                    placeholder="Enter your 6-digit code"
                    maxlength="6"
                    minlength="6"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    autocomplete="one-time-code"
                    required
                    autofocus
                >

            </div>

            <button
                type="submit"
                class="btn btn-primary btn-full btn-large"
            >
                <i class="fas fa-check-circle"></i>
                Verify Code
            </button>

        </form>

        <div class="auth-footer">

            <p>
                Your verification code expires after 5 minutes.
            </p>

            <p>
                <a href="activate_account.php?role=<?php echo htmlspecialchars($role); ?>" class="text-blue">
                    Request a new verification code
                </a>
            </p>

        </div>

    </div>

</div>

<?php
mysqli_close($conn);
include_once 'includes/footer.php';
?>
