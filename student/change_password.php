
<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: ../index.php");
    exit();
}

$error_msg = "";
$success_msg = "";

$user_id = (int) $_SESSION['user_id'];

// Only students and staff use this temporary-password workflow.
if (!in_array($_SESSION['user_role'], ['student', 'staff'], true)) {
    header("Location: ../index.php");
    exit();
}

// This page is only for accounts that must change their temporary password.
if ((int)($_SESSION['must_change_password'] ?? 0) !== 1) {
    header("Location: " . get_dashboard_url($_SESSION['user_role']));
    exit();
}

// Generate CSRF token.
if (empty($_SESSION['change_password_csrf'])) {
    $_SESSION['change_password_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf_token = $_POST['csrf_token'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (
        !is_string($csrf_token) ||
        !hash_equals($_SESSION['change_password_csrf'], $csrf_token)
    ) {
        $error_msg = "Invalid form submission. Please refresh the page and try again.";

    } elseif ($new_password === '' || $confirm_password === '') {
        $error_msg = "Please complete all fields.";

    } elseif ($new_password !== $confirm_password) {
        $error_msg = "Your new passwords do not match.";

    } elseif (strlen($new_password) < 6) {
        $error_msg = "Your new password must contain at least 6 characters.";

    } else {

        $hashed_password = password_hash(
            $new_password,
            PASSWORD_DEFAULT
        );

        if ($hashed_password === false) {
            $error_msg = "Unable to secure your password. Please try again.";

        } else {

            $update_query = "
                UPDATE users
                SET password = ?, must_change_password = 0
                WHERE id = ?
                AND must_change_password = 1
                AND role IN ('student', 'staff')
                AND account_status = 'active'
            ";

            $update_stmt = mysqli_prepare($conn, $update_query);

            if ($update_stmt) {

                mysqli_stmt_bind_param(
                    $update_stmt,
                    "si",
                    $hashed_password,
                    $user_id
                );

                if (
                    mysqli_stmt_execute($update_stmt) &&
                    mysqli_stmt_affected_rows($update_stmt) === 1
                ) {

                    $_SESSION['must_change_password'] = 0;

                    unset($_SESSION['change_password_csrf']);

                    $success_msg = "Your password has been changed successfully.";

                    header(
                        "Refresh: 2; url=" .
                        get_dashboard_url($_SESSION['user_role'])
                    );

                } else {
                    $error_msg = "Unable to update your password. Please try again.";
                }

                mysqli_stmt_close($update_stmt);

            } else {
                $error_msg = "A system error occurred. Please try again.";
            }
        }
    }
}
?>

<style>
    
/* =========================================
   CHANGE PASSWORD PAGE
========================================= */

.change-password-page {
    min-height: 75vh;
    padding: 55px 20px;
    display: flex;
    justify-content: center;
    align-items: center;
    background: #f4f7fb;
}

.change-password-card {
    width: 100%;
    max-width: 510px;
    background: #ffffff;
    border-radius: 16px;
    padding: 38px;
    box-shadow: 0 10px 35px rgba(15, 23, 42, 0.08);
    border: 1px solid #e8edf4;
}

/* Header */

.cp-header {
    text-align: center;
    margin-bottom: 30px;
}

.cp-icon {
    width: 65px;
    height: 65px;
    margin: 0 auto 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 18px;
    background: #eaf2ff;
    color: #2563eb;
    font-size: 29px;
}

.cp-label {
    display: inline-block;
    color: #2563eb;
    background: #eff6ff;
    padding: 6px 12px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;
    margin-bottom: 12px;
}

.cp-header h2 {
    font-size: 26px;
    font-weight: 700;
    color: #172033;
    margin: 0 0 12px;
}

.cp-header p {
    color: #64748b;
    font-size: 14px;
    line-height: 1.7;
    margin: 0;
}

/* Form */

.cp-form {
    width: 100%;
}

.cp-form-group {
    margin-bottom: 21px;
}

.cp-form-group label {
    display: block;
    margin-bottom: 9px;
    color: #263449;
    font-size: 14px;
    font-weight: 600;
}

.cp-form-group input {
    width: 100%;
    height: 49px;
    padding: 0 15px;
    border: 1px solid #dce3ed;
    border-radius: 9px;
    background: #ffffff;
    color: #172033;
    font-size: 14px;
    outline: none;
    transition: border-color 0.2s, box-shadow 0.2s;
    box-sizing: border-box;
}

.cp-form-group input:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}

.cp-form-group input::placeholder {
    color: #a0aaba;
}

/* Password information */

.cp-password-hint {
    margin-top: 9px;
    color: #718096;
    font-size: 12px;
    line-height: 1.5;
}

/* Button */

.cp-submit-btn {
    width: 100%;
    min-height: 49px;
    border: none;
    border-radius: 9px;
    background: #2563eb;
    color: #ffffff;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.2s, transform 0.2s;
    margin-top: 7px;
}

.cp-submit-btn:hover {
    background: #1d4ed8;
    transform: translateY(-1px);
}

.cp-submit-btn:active {
    transform: translateY(0);
}

/* Alerts */

.cp-alert {
    padding: 13px 15px;
    margin-bottom: 22px;
    border-radius: 9px;
    font-size: 13px;
    line-height: 1.6;
}

.cp-alert-error {
    color: #b91c1c;
    background: #fef2f2;
    border: 1px solid #fecaca;
}

.cp-alert-success {
    color: #166534;
    background: #f0fdf4;
    border: 1px solid #bbf7d0;
}

/* Security note */

.cp-security-note {
    display: flex;
    gap: 12px;
    align-items: flex-start;
    padding: 15px;
    margin-top: 25px;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #e8edf4;
}

.cp-security-note-icon {
    font-size: 19px;
    color: #2563eb;
}

.cp-security-note p {
    margin: 0;
    color: #64748b;
    font-size: 12px;
    line-height: 1.6;
}

.cp-security-note strong {
    color: #334155;
}

/* Mobile responsiveness */

@media (max-width: 600px) {

    .change-password-page {
        min-height: auto;
        padding: 30px 14px;
    }

    .change-password-card {
        padding: 27px 20px;
        border-radius: 13px;
    }

    .cp-header h2 {
        font-size: 23px;
    }
}
</style>

<div class="change-password-page">

    <div class="change-password-card">

        <!-- PAGE HEADER -->

        <div class="cp-header">

            <div class="cp-icon">
                &#128274;
            </div>

            <span class="cp-label">
                ACCOUNT SECURITY
            </span>

            <h2>Change Your Password</h2>

            <p>
                Welcome,
                <strong>
                    <?php echo htmlspecialchars(
                        $_SESSION['user_name'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>
                </strong>.
                Before accessing your dashboard, please create
                a new password for your account.
            </p>

        </div>

        <!-- ERROR MESSAGE -->

        <?php if (!empty($error_msg)): ?>

            <div class="cp-alert cp-alert-error">

                <strong>Unable to update password.</strong><br>

                <?php echo htmlspecialchars(
                    $error_msg,
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>

            </div>

        <?php endif; ?>

        <!-- SUCCESS MESSAGE -->

        <?php if (!empty($success_msg)): ?>

            <div class="cp-alert cp-alert-success">

                <strong>Success!</strong><br>

                <?php echo htmlspecialchars(
                    $success_msg,
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>

                <br>
                Redirecting to your dashboard...

            </div>

        <?php endif; ?>

        <!-- PASSWORD FORM -->

        <?php if (empty($success_msg)): ?>

            <form
                method="POST"
                action="change_password.php"
                class="cp-form"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars(
                        $_SESSION['change_password_csrf'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                >

                <div class="cp-form-group">

                    <label for="new_password">
                        New Password
                    </label>

                    <input
                        type="password"
                        id="new_password"
                        name="new_password"
                        placeholder="Create a new password"
                        required
                        minlength="6"
                        autocomplete="new-password"
                    >

                    <div class="cp-password-hint">
                        Your password must contain at least 6 characters.
                    </div>

                </div>

                <div class="cp-form-group">

                    <label for="confirm_password">
                        Confirm New Password
                    </label>

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Enter your new password again"
                        required
                        minlength="6"
                        autocomplete="new-password"
                    >

                </div>

                <button
                    type="submit"
                    class="cp-submit-btn"
                >
                    Update Password
                </button>

            </form>

        <?php endif; ?>

        <!-- SECURITY INFORMATION -->

        <div class="cp-security-note">

            <div class="cp-security-note-icon">
                &#128274;
            </div>

            <p>
                <strong>Keep your account secure.</strong><br>
                Choose a password that is difficult for others to guess.
                Do not share your password with anyone.
            </p>

        </div>

    </div>

</div>
