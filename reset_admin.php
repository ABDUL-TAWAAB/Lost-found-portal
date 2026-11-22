
<?php
require_once 'includes/db.php';

// Confirm that this is the correct administrator account.
$admin_id = 4;

// Choose your new administrator password here.
$new_password = 'admin123$';

if ($new_password === 'CHANGE_THIS_TO_YOUR_NEW_PASSWORD') {
    die('Please set your new password in the PHP file first.');
}

$hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

$query = "
    UPDATE users
    SET password = ?, role = 'admin'
    WHERE id = ? AND student_staff_id = 'admin2026'
";

$stmt = mysqli_prepare($conn, $query);

mysqli_stmt_bind_param(
    $stmt,
    "si",
    $hashed_password,
    $admin_id
);

if (mysqli_stmt_execute($stmt) &&
    mysqli_stmt_affected_rows($stmt) >= 0) {

    echo "Administrator password reset successfully!";

} else {
    echo "Password reset failed. Please check your database.";
}

mysqli_stmt_close($stmt);
mysqli_close($conn);
?>
