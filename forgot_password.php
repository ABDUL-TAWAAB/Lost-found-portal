
<?php
require_once 'includes/auth.php';
require_once 'includes/mail_config.php';

// If already logged in, go to the appropriate dashboard.
if (isset($_SESSION['user_id'])) {
    header("Location: " . get_dashboard_url($_SESSION['user_role']));
    exit();
}

$error_msg = '';
$success_msg = '';

$role = $_GET['role'] ?? $_POST['role'] ?? 'student';

// Only students and staff can use this recovery process.
if (!in_array($role, ['student', 'staff'], true)) {
    $role = 'student';
}

// Generate CSRF token.
if (empty($_SESSION['reset_csrf'])) {
    $_SESSION['reset_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['reset_csrf'], $_POST['csrf_token'])
    ) {
        $error_msg = "Invalid request. Please refresh the page and try again.";

    } else {

        $identifier = trim($_POST['identifier'] ?? '');

        if ($identifier === '') {
            $error_msg = "Please enter your ID number.";

        } else {

            // Find an active, already activated student or staff account.
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id, full_name, email
                 FROM users
                 WHERE student_staff_id = ?
                 AND role = ?
                 AND account_status = 'active'
                 AND must_change_password = 0
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmt, "ss", $identifier, $role);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $user = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            // Use the same response whether the account exists or not.
            $generic_message =
                "If your account details are correct, an OTP will be sent to your registered email.";

            if ($user) {

                $user_id = (int) $user['id'];

                // Limit OTP requests to 3 within 10 minutes.
                $limit_stmt = mysqli_prepare(
                    $conn,
                    "SELECT COUNT(*) AS total
                     FROM auth_otps
                     WHERE user_id = ?
                     AND purpose = 'password_reset'
                     AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
                );

                mysqli_stmt_bind_param($limit_stmt, "i", $user_id);
                mysqli_stmt_execute($limit_stmt);

                $limit_result = mysqli_stmt_get_result($limit_stmt);
                $limit_data = mysqli_fetch_assoc($limit_result);

                mysqli_stmt_close($limit_stmt);

                if ((int) $limit_data['total'] < 3) {

                    // Generate a six-digit OTP.
                    $otp = (string) random_int(100000, 999999);

                    $otp_hash = password_hash($otp, PASSWORD_DEFAULT);

                    $expires_at = date('Y-m-d H:i:s', time() + 300);

                    // Store the OTP.
                    $insert_stmt = mysqli_prepare(
                        $conn,
                        "INSERT INTO auth_otps
                         (user_id, otp_hash, purpose, expires_at)
                         VALUES (?, ?, 'password_reset', ?)"
                    );

                    mysqli_stmt_bind_param(
                        $insert_stmt,
                        "iss",
                        $user_id,
                        $otp_hash,
                        $expires_at
                    );

                    $inserted = mysqli_stmt_execute($insert_stmt);
                    $otp_id = mysqli_insert_id($conn);

                    mysqli_stmt_close($insert_stmt);

                    if ($inserted) {

                        // Send the OTP to the registered email.
                        $email_sent = sendOTPEmail(
                            $user['email'],
                            $user['full_name'],
                            $otp
                        );

                        if ($email_sent) {

                            // Invalidate older unused password-reset OTPs.
                            $invalidate_stmt = mysqli_prepare(
                                $conn,
                                "UPDATE auth_otps
                                 SET used_at = NOW()
                                 WHERE user_id = ?
                                 AND purpose = 'password_reset'
                                 AND id != ?
                                 AND used_at IS NULL"
                            );

                            mysqli_stmt_bind_param(
                                $invalidate_stmt,
                                "ii",
                                $user_id,
                                $otp_id
                            );

                            mysqli_stmt_execute($invalidate_stmt);
                            mysqli_stmt_close($invalidate_stmt);

                            // Save reset information in the session.
                            $_SESSION['pending_reset_user_id'] = $user_id;
                            $_SESSION['pending_reset_role'] = $role;
                            $_SESSION['pending_reset_otp_id'] = $otp_id;

                            $_SESSION['reset_request_submitted'] = true;

                            header("Location: verify_reset_otp.php");
                            exit();

                        } else {

                            // Remove the OTP if the email could not be sent.
                            $delete_stmt = mysqli_prepare(
                                $conn,
                                "DELETE FROM auth_otps WHERE id = ?"
                            );

                            mysqli_stmt_bind_param($delete_stmt, "i", $otp_id);
                            mysqli_stmt_execute($delete_stmt);
                            mysqli_stmt_close($delete_stmt);

                            error_log("Password reset OTP email failed for user ID: " . $user_id);
                        }

                    }
                }
            }

            // Same message for unknown accounts, rate limits and email failures.
            $success_msg = $generic_message;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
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
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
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

        .success {
            background: #dcfce7;
            color: #166534;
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

    <h2>Forgot Password?</h2>

    <p class="description">
        Enter your registered student index number or staff ID.
        We will send a verification code to your registered email address.
    </p>

    <?php if ($error_msg): ?>
        <div class="message error">
            <?= htmlspecialchars($error_msg) ?>
        </div>
    <?php endif; ?>

    <?php if ($success_msg): ?>
        <div class="message success">
            <?= htmlspecialchars($success_msg) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="forgot_password.php?role=<?= htmlspecialchars($role) ?>">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['reset_csrf']) ?>"
        >

        <input
            type="hidden"
            name="role"
            value="<?= htmlspecialchars($role) ?>"
        >

        <label for="identifier">
            <?= $role === 'student' ? 'Student Index Number' : 'Staff ID' ?>
        </label>

        <input
            type="text"
            id="identifier"
            name="identifier"
            placeholder="<?= $role === 'student' ? 'Enter your index number' : 'Enter your staff ID' ?>"
            required
            autocomplete="username"
        >

        <button type="submit">Send Verification Code</button>

    </form>

    <a class="back"
       href="<?= $role === 'student' ? 'student_login.php' : 'staff_login.php' ?>">
        Back to Login
    </a>

</div>

</body>
</html>
