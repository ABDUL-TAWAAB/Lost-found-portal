
<?php
// ============================================================
// SCHOOL LOST & FOUND PORTAL
// Central Authentication System
// Supports: Student, Staff and Administrator
// ============================================================

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/session.php';


/**
 * Authenticate a user according to their role.
 *
 * student = Index number
 * staff   = Staff ID
 * admin   = Administrator ID
 */
function authenticate_user($conn, $identifier, $password, $role) {

    $allowed_roles = ['student', 'staff', 'admin'];

    if (!in_array($role, $allowed_roles, true)) {
        return "Invalid login request.";
    }

    $identifier = trim($identifier);

    if ($identifier === '' || $password === '') {
        return "Please enter your login details.";
    }

    $query = "
        SELECT
            id,
            full_name,
            student_staff_id,
            email,
            password,
            role,
            must_change_password,
            account_status
        FROM users
        WHERE student_staff_id = ?
        AND role = ?
        LIMIT 1
    ";

    $stmt = mysqli_prepare($conn, $query);

    if (!$stmt) {
        error_log("Login preparation failed: " . mysqli_error($conn));
        return "Unable to process login. Please try again.";
    }

    mysqli_stmt_bind_param($stmt, "ss", $identifier, $role);

    if (!mysqli_stmt_execute($stmt)) {
        error_log("Login execution failed: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return "Unable to process login. Please try again.";
    }

    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    if (!$user) {
        return "Invalid ID or password.";
    }

    if ($user['account_status'] !== 'active') {
        return "Your account is inactive. Please contact the administrator.";
    }

    // First-time student/staff accounts must be activated
    // before they can use the normal login form.
    if (
        in_array($role, ['student', 'staff'], true) &&
        (int)$user['must_change_password'] === 1
    ) {
        return "Your account has not been activated. Please use the Activate Account option to create your password.";
    }

    // Verify the permanent password.
    if (!password_verify($password, $user['password'])) {
        return "Invalid ID or password.";
    }

    // Prevent session fixation.
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_id_card'] = $user['student_staff_id'];
    $_SESSION['must_change_password'] = (int)$user['must_change_password'];
    $_SESSION['last_activity'] = time();

    return true;
}


/**
 * Student login.
 */
function login_student($conn, $index_number, $password) {

    return authenticate_user(
        $conn,
        $index_number,
        $password,
        'student'
    );
}


/**
 * Staff login.
 */
function login_staff($conn, $staff_id, $password) {

    return authenticate_user(
        $conn,
        $staff_id,
        $password,
        'staff'
    );
}


/**
 * Administrator login.
 */
function login_admin($conn, $admin_id, $password) {

    return authenticate_user(
        $conn,
        $admin_id,
        $password,
        'admin'
    );
}


/**
 * Get the correct dashboard based on user role.
 */
function get_dashboard_url($role) {

    switch ($role) {

        case 'student':
            return '/School-Lost-found-portal/student/dashboard.php';

        case 'staff':
            return '/School-Lost-found-portal/staff/dashboard.php';

        case 'admin':
            return '/School-Lost-found-portal/admin/dashboard.php';

        default:
            return '/School-Lost-found-portal/index.php';
    }
}


/**
 * Public registration is disabled.
 */
function register_user(
    $conn,
    $full_name,
    $student_staff_id,
    $email,
    $phone,
    $password,
    $role,
    $profile_picture
) {
    return "Public registration is disabled. Please contact the school administrator.";
}


/**
 * Old general email login is disabled.
 */
function login_user($conn, $email, $password) {

    return "Please use your designated student, staff or administrator login page.";
}

?>
