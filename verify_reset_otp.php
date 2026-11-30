
<?php
require_once 'includes/auth.php';

$error_msg = '';
$success_msg = '';

// Check that the user has requested a password-reset OTP.
if (
    empty($_SESSION['pending_reset_user_id']) ||
    empty($_SESSION['pending_reset_role']) ||
    empty($_SESSION['pending_reset_otp_id'])
) {
    header("Location: forgot_password.php");
    exit();
}

$user_id = (int) $_SESSION['pending_reset_user_id'];
$role = $_SESSION['pending_reset_role'];
$otp_id = (int) $_SESSION['pending_reset_otp_id'];

// Only students and staff can use this page.
if (!in_array($role, ['student', 'staff'], true)) {
    header("Location: forgot_password.php");
    exit();
}

// Create CSRF token.
if (empty($_SESSION['verify_reset_csrf'])) {
    $_SESSION['verify_reset_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['verify_reset_csrf'], $_POST['csrf_token'])
    ) {
        $error_msg = "Invalid request. Please refresh the page and try again.";

    } else {

        $otp = trim($_POST['otp'] ?? '');

        if (!preg_match('/^[0-9]{6}$/', $otp)) {
            $error_msg = "Please enter a valid six-digit verification code.";

        } else {

            // Retrieve the latest password-reset OTP.
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id, otp_hash, attempts, expires_at, used_at
                 FROM auth_otps
                 WHERE id = ?
                 AND user_id = ?
                 AND purpose = 'password_reset'
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmt, "ii", $otp_id, $user_id);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $otp_record = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if (!$otp_record) {
                $error_msg = "Verification code not found. Please request a new code.";

            } elseif ($otp_record['used_at'] !== null) {
                $error_msg = "This verification code has already been used. Please request a new code.";

            } elseif (strtotime($otp_record['expires_at']) <= time()) {
                $error_msg = "This verification code has expired. Please request a new one.";

            } elseif ((int) $otp_record['attempts'] >= 5) {
                $error_msg = "You have exceeded the maximum attempts. Please request a new code.";

            } elseif (!password_verify($otp, $otp_record['otp_hash'])) {

                // Increase the number of incorrect attempts.
                $attempt_stmt = mysqli_prepare(
                    $conn,
                    "UPDATE auth_otps
                     SET attempts = attempts + 1
                     WHERE id = ?
                     AND user_id = ?
                     AND used_at IS NULL
                     AND attempts < 5"
                );

                mysqli_stmt_bind_param($attempt_stmt, "ii", $otp_id, $user_id);
                mysqli_stmt_execute($attempt_stmt);
                mysqli_stmt_close($attempt_stmt);

                $remaining = max(0, 4 - (int) $otp_record['attempts']);

                $error_msg = "Incorrect verification code. You have "
                    . $remaining . " attempt(s) remaining.";

            } else {

                // Confirm that the account is still eligible for password recovery.
                $user_stmt = mysqli_prepare(
                    $conn,
                    "SELECT id
                     FROM users
                     WHERE id = ?
                     AND role = ?
                     AND account_status = 'active'
                     AND must_change_password = 0
                     LIMIT 1"
                );

                mysqli_stmt_bind_param($user_stmt, "is", $user_id, $role);
                mysqli_stmt_execute($user_stmt);

                $user_result = mysqli_stmt_get_result($user_stmt);
                $user = mysqli_fetch_assoc($user_result);

                mysqli_stmt_close($user_stmt);

                if (!$user) {
                    $error_msg = "This account cannot use password recovery. Please contact the administrator.";

                } else {

                    // Mark the OTP as used. This also prevents reuse.
                    $update_stmt = mysqli_prepare(
                        $conn,
                        "UPDATE auth_otps
                         SET used_at = NOW()
                         WHERE id = ?
                         AND user_id = ?
                         AND purpose = 'password_reset'
                         AND used_at IS NULL
                         AND attempts < 5
                         AND expires_at > NOW()"
                    );

                    mysqli_stmt_bind_param($update_stmt, "ii", $otp_id, $user_id);
                    mysqli_stmt_execute($update_stmt);

                    $updated = mysqli_stmt_affected_rows($update_stmt);

                    mysqli_stmt_close($update_stmt);

                    if ($updated === 1) {

                        // Save the verified reset information in the session.
                        session_regenerate_id(true);

                        $_SESSION['reset_verified_user_id'] = $user_id;
                        $_SESSION['reset_verified_role'] = $role;
                        $_SESSION['reset_verified_at'] = time();

                        unset(
                            $_SESSION['pending_reset_user_id'],
                            $_SESSION['pending_reset_role'],
                            $_SESSION['pending_reset_otp_id'],
                            $_SESSION['verify_reset_csrf']
                        );

                        header("Location: reset_password.php");
                        exit();

                    } else {
                        $error_msg = "The verification code has expired or is no longer valid. Please request a new one.";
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
    <title>Verify OTP</title>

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
            padding: 14px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            outline: none;
            font-size: 20px;
            text-align: center;
            letter-spacing: 8px;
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

    <div class="icon">✉️</div>

    <h2>Verify Your Email</h2>

    <p class="description">
        Enter the six-digit verification code sent to your registered email address.
        The code expires after five minutes.
    </p>

    <?php if ($error_msg): ?>
        <div class="message error">
            <?= htmlspecialchars($error_msg) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="verify_reset_otp.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['verify_reset_csrf']) ?>"
        >

        <label for="otp">Verification Code</label>

        <input
            type="text"
            id="otp"
            name="otp"
            placeholder="000000"
            maxlength="6"
            inputmode="numeric"
            pattern="[0-9]{6}"
            autocomplete="one-time-code"
            required
            autofocus
        >

        <button type="submit">Verify Code</button>

    </form>

    <a class="back"
       href="forgot_password.php?role=<?= htmlspecialchars($role) ?>">
        Request a New Code
    </a>

</div>

</body>
</html>
