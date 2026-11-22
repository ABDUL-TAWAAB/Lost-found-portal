<?php
require_once 'includes/db.php';
require_once 'includes/auth.php';

//check_admin();

$error_msg = '';
$success_msg = '';

if (empty($_SESSION['admin_signup_csrf'])) {
    $_SESSION['admin_signup_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['admin_signup_csrf'], $csrf_token)) {
        $error_msg = 'Your session expired. Please refresh and try again.';
    } else {
        $full_name = trim($_POST['full_name'] ?? '');
        $admin_id = trim($_POST['admin_id'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if ($full_name === '' || $admin_id === '' || $email === '' || $phone === '' ||
            $password === '' || $confirm_password === '') {
            $error_msg = 'Please fill in all required fields.';
        } elseif (strlen($full_name) > 100) {
            $error_msg = 'Full name must be 100 characters or fewer.';
        } elseif (strlen($admin_id) > 30) {
            $error_msg = 'Administrator ID must be 30 characters or fewer.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $error_msg = 'Please enter a valid email address.';
        } elseif (strlen($phone) > 20) {
            $error_msg = 'Phone number must be 20 characters or fewer.';
        } elseif (strlen($password) < 8) {
            $error_msg = 'Password must be at least 8 characters long.';
        } elseif (!hash_equals($password, $confirm_password)) {
            $error_msg = 'Passwords do not match.';
        } else {
            $check_query = "
                SELECT id
                FROM users
                WHERE email = ? OR student_staff_id = ?
                LIMIT 1
            ";
            $check_stmt = mysqli_prepare($conn, $check_query);

            if (!$check_stmt) {
                error_log('Administrator signup duplicate check failed: ' . mysqli_error($conn));
                $error_msg = 'Unable to create the account. Please try again.';
            } else {
                mysqli_stmt_bind_param($check_stmt, 'ss', $email, $admin_id);
                mysqli_stmt_execute($check_stmt);
                $check_result = mysqli_stmt_get_result($check_stmt);
                $existing = mysqli_fetch_assoc($check_result);
                mysqli_stmt_close($check_stmt);

                if ($existing) {
                    $error_msg = 'An account already exists with that email or administrator ID.';
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $insert_query = "
                        INSERT INTO users
                            (full_name, student_staff_id, email, phone, password,
                             role, profile_picture, must_change_password, account_status)
                        VALUES (?, ?, ?, ?, ?, 'admin', 'default_profile.jpg', 0, 'active')
                    ";
                    $insert_stmt = mysqli_prepare($conn, $insert_query);

                    if (!$insert_stmt) {
                        error_log('Administrator signup insert failed: ' . mysqli_error($conn));
                        $error_msg = 'Unable to create the account. Please try again.';
                    } else {
                        mysqli_stmt_bind_param(
                            $insert_stmt,
                            'sssss',
                            $full_name,
                            $admin_id,
                            $email,
                            $phone,
                            $hashed_password
                        );

                        if (mysqli_stmt_execute($insert_stmt)) {
                            $success_msg = 'Administrator account created successfully.';
                            $_POST = [];
                        } else {
                            error_log('Administrator signup execution failed: ' . mysqli_stmt_error($insert_stmt));
                            $error_msg = 'Unable to create the account. Please try again.';
                        }

                        mysqli_stmt_close($insert_stmt);
                    }
                }
            }
        }
    }
}

$base_path = '';
include_once 'includes/header.php';
?>

<div class="auth-wrapper">
    <div class="auth-card width-medium">
        <div class="auth-header">
            <i class="fas fa-user-shield fa-3x" style="color: var(--primary-blue); margin-bottom: 1rem;"></i>
            <h2>Create Administrator Account</h2>
            <p>Create a new administrator account for the Lost &amp; Found Portal.</p>
        </div>

        <?php if ($error_msg !== ''): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <?php if ($success_msg !== ''): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($success_msg); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="admin_signup.php" class="auth-form form-grid" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['admin_signup_csrf']); ?>">

            <div class="form-group span-2">
                <label for="full_name"><i class="fas fa-user"></i> Full Name <span class="required">*</span></label>
                <input type="text" id="full_name" name="full_name" maxlength="100"
                       placeholder="e.g. Alex Mensah" required
                       value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
            </div>

            <div class="form-group">
                <label for="admin_id"><i class="fas fa-id-card"></i> Administrator ID <span class="required">*</span></label>
                <input type="text" id="admin_id" name="admin_id" maxlength="30"
                       placeholder="e.g. ADMIN-001" required autocomplete="username"
                       value="<?php echo htmlspecialchars($_POST['admin_id'] ?? ''); ?>">
            </div>

            <div class="form-group">
                <label for="phone"><i class="fas fa-phone"></i> Phone Number <span class="required">*</span></label>
                <input type="tel" id="phone" name="phone" maxlength="20"
                       placeholder="e.g. +233 555 0199" required
                       value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
            </div>

            <div class="form-group span-2">
                <label for="email"><i class="fas fa-envelope"></i> Email Address <span class="required">*</span></label>
                <input type="email" id="email" name="email" maxlength="100"
                       placeholder="admin@school.edu" required autocomplete="email"
                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
            </div>

            <div class="form-group">
                <label for="password"><i class="fas fa-lock"></i> Password <span class="required">*</span></label>
                <div class="password-box">
                    <input type="password" id="password" name="password" minlength="8"
                           placeholder="At least 8 characters" required autocomplete="new-password">
                    <i class="bx bx-eye-slash password-toggle" data-target="password" style="cursor: pointer; margin-right: 0.75rem;"></i>
                </div>
            </div>

            <div class="form-group">
                <label for="confirm_password"><i class="fas fa-lock"></i> Confirm Password <span class="required">*</span></label>
                <div class="password-box">
                    <input type="password" id="confirm_password" name="confirm_password" minlength="8"
                           placeholder="Re-enter password" required autocomplete="new-password">
                    <i class="bx bx-eye-slash password-toggle" data-target="confirm_password" style="cursor: pointer; margin-right: 0.75rem;"></i>
                </div>
            </div>

            <div class="span-2 flex-center">
                <button type="submit" class="btn btn-primary btn-large btn-full mt-1">
                    <i class="fas fa-user-plus"></i>
                    Create Administrator
                </button>
            </div>
        </form>

        <div class="auth-footer">
            <p>
                <a href="admin/users.php" class="text-blue">
                    <i class="fas fa-arrow-left"></i> Back to User Accounts
                </a>
            </p>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.password-toggle').forEach(function (icon) {
    icon.addEventListener('click', function () {
        var input = document.getElementById(icon.dataset.target);
        var isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        icon.classList.toggle('bx-eye-slash', !isPassword);
        icon.classList.toggle('bx-eye-alt', isPassword);
    });
});
</script>

<?php
mysqli_close($conn);
include_once 'includes/footer.php';
?>
