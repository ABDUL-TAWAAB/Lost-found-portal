
<?php
require_once 'includes/auth.php';

$error_msg = '';
$success_msg = '';

// Ensure the user has successfully verified the reset OTP.
if (
    empty($_SESSION['reset_verified_user_id']) ||
    empty($_SESSION['reset_verified_role']) ||
    empty($_SESSION['reset_verified_at'])
) {
    header("Location: forgot_password.php");
    exit();
}

$user_id = (int) $_SESSION['reset_verified_user_id'];
$role = $_SESSION['reset_verified_role'];
$verified_at = (int) $_SESSION['reset_verified_at'];

// Only students and staff are allowed.
if (!in_array($role, ['student', 'staff'], true)) {
    header("Location: forgot_password.php");
    exit();
}

// OTP verification is valid for 10 minutes.
if (time() - $verified_at > 600) {
    unset(
        $_SESSION['reset_verified_user_id'],
        $_SESSION['reset_verified_role'],
        $_SESSION['reset_verified_at'],
        $_SESSION['reset_password_csrf']
    );

    header("Location: forgot_password.php?role=" . urlencode($role));
    exit();
}

// Create CSRF token.
if (empty($_SESSION['reset_password_csrf'])) {
    $_SESSION['reset_password_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['reset_password_csrf'], $_POST['csrf_token'])
    ) {
        $error_msg = "Invalid request. Please refresh the page and try again.";

    } else {

        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if ($new_password === '' || $confirm_password === '') {
            $error_msg = "Please complete all password fields.";

        } elseif (strlen($new_password) < 6) {
            $error_msg = "Your password must contain at least 6 characters.";

        } elseif (strlen($new_password) > 72) {
            $error_msg = "Your password is too long.";

        } elseif ($new_password !== $confirm_password) {
            $error_msg = "The passwords do not match.";

        } else {

            // Confirm that the account is still active.
            $check_stmt = mysqli_prepare(
                $conn,
                "SELECT id
                 FROM users
                 WHERE id = ?
                 AND role = ?
                 AND account_status = 'active'
                 AND must_change_password = 0
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($check_stmt, "is", $user_id, $role);
            mysqli_stmt_execute($check_stmt);

            $check_result = mysqli_stmt_get_result($check_stmt);
            $user = mysqli_fetch_assoc($check_result);

            mysqli_stmt_close($check_stmt);

            if (!$user) {
                $error_msg = "Your account could not be verified. Please contact the administrator.";

            } else {

                // Hash the new password.
                $hashed_password = password_hash(
                    $new_password,
                    PASSWORD_DEFAULT
                );

                if ($hashed_password === false) {
                    $error_msg = "Unable to update your password. Please try again.";

                } else {

                    $update_stmt = mysqli_prepare(
                        $conn,
                        "UPDATE users
                         SET password = ?
                         WHERE id = ?
                         AND role = ?
                         AND account_status = 'active'
                         AND must_change_password = 0"
                    );

                    mysqli_stmt_bind_param(
                        $update_stmt,
                        "sis",
                        $hashed_password,
                        $user_id,
                        $role
                    );

                    $updated = mysqli_stmt_execute($update_stmt);
                    $affected_rows = mysqli_stmt_affected_rows($update_stmt);

                    mysqli_stmt_close($update_stmt);

                    if ($updated && $affected_rows === 1) {

                        // Invalidate all remaining password-reset OTPs.
                        $invalidate_stmt = mysqli_prepare(
                            $conn,
                            "UPDATE auth_otps
                             SET used_at = NOW()
                             WHERE user_id = ?
                             AND purpose = 'password_reset'
                             AND used_at IS NULL"
                        );

                        mysqli_stmt_bind_param(
                            $invalidate_stmt,
                            "i",
                            $user_id
                        );

                        mysqli_stmt_execute($invalidate_stmt);
                        mysqli_stmt_close($invalidate_stmt);

                        // Clear password-reset session information.
                        unset(
                            $_SESSION['reset_verified_user_id'],
                            $_SESSION['reset_verified_role'],
                            $_SESSION['reset_verified_at'],
                            $_SESSION['reset_password_csrf'],
                            $_SESSION['reset_csrf'],
                            $_SESSION['pending_reset_user_id'],
                            $_SESSION['pending_reset_role'],
                            $_SESSION['pending_reset_otp_id'],
                            $_SESSION['verify_reset_csrf'],
                            $_SESSION['reset_request_submitted']
                        );

                        // Do not automatically log the user in.
                        // They should log in using their new password.
                        header(
                            "Location: " .
                            ($role === 'student'
                                ? 'student_login.php?reset=success'
                                : 'staff_login.php?reset=success')
                        );
                        exit();

                    } else {
                        $error_msg = "Password update failed. Please try again.";
                    }
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <meta charset="UTF-8">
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


    <!-- styling==================== -->
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'poppins', sans-serif;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #f1f5f9;
            padding: 20px;
        }

        .container {
            width: 100%;
            max-width: 430px;
            background: #fff;
            padding: 35px 30px;
            border-radius: 12px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .icon {
            width: 60px;
            height: 60px;
            margin: 0 auto 18px;
            background: #e0f2fe;
            color: #0369a1;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
        }

        h2 {
            text-align: center;
            color: #1e293b;
            margin-bottom: 10px;
        }

        .description {
            text-align: center;
            color: #64748b;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: bold;
            color: #334155;
            margin-bottom: 8px;
        }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            outline: none;
            font-size: 15px;
            margin-bottom: 18px;
        }

        input:focus {
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2,132,199,0.12);
        }

        button {
            width: 100%;
            padding: 13px;
            background: #0284c7;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #0369a1;
        }

        .message {
            padding: 12px;
            border-radius: 7px;
            font-size: 14px;
            line-height: 1.5;
            margin-bottom: 18px;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .back {
            display: block;
            text-align: center;
            margin-top: 22px;
            color: #0284c7;
            text-decoration: none;
            font-size: 14px;
        }

        .back:hover {
            text-decoration: underline;
        }

        @media (max-width: 480px) {
            .container {
                padding: 28px 20px;
            }
        }
    </style>
</head>

<body>

<div class="container">
    <h2>Create New Password</h2>

    <p class="description">
        Your email has been verified.
        Enter your new password below.
    </p>

    <?php if ($error_msg): ?>
        <div class="message error">
            <?= htmlspecialchars($error_msg) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="reset_password.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['reset_password_csrf']) ?>"
        >

        <label for="new_password">New Password</label>

        <input
            type="password"
            id="new_password"
            name="new_password"
            placeholder="Enter your new password"
            minlength="6"
            maxlength="72"
            required
            autocomplete="new-password"
        >

        <label for="confirm_password">Confirm New Password</label>

        <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            placeholder="Confirm your new password"
            minlength="6"
            maxlength="72"
            required
            autocomplete="new-password"
        >

        <button type="submit">Reset Password</button>

    </form>

    <a class="back"
       href="<?= $role === 'student' ? 'student_login.php' : 'staff_login.php' ?>">
        Back to Login
    </a>

</div>

</body>
</html>
