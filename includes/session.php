
<?php
// ============================================================
// SCHOOL LOST & FOUND PORTAL
// Secure Session and Role Management
// ============================================================

// Project base URL.
// Change this if your project folder has a different name.
define('PROJECT_BASE', '/School-Lost-found-portal');
// Session security configuration.
if (session_status() === PHP_SESSION_NONE) {

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}


/**
 * Destroy the current session.
 */
function destroy_user_session() {

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {

        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}


/**
 * Check login, inactivity timeout and mandatory password change.
 */
function check_login() {

    if (!isset($_SESSION['user_id'])) {

        header("Location: " . PROJECT_BASE . "/login.php");
        exit();
    }

    // 30-minute inactivity timeout.
    $timeout_seconds = 1800;

    if (isset($_SESSION['last_activity'])) {

        $inactive_duration =
            time() - $_SESSION['last_activity'];

        if ($inactive_duration > $timeout_seconds) {

            destroy_user_session();

            header(
                "Location: " .
                PROJECT_BASE .
                "/login.php?msg=timeout"
            );

            exit();
        }
    }

    $_SESSION['last_activity'] = time();

    // Force users to change temporary passwords.
    $current_page = basename($_SERVER['PHP_SELF']);

    $allowed_pages = [
        'change_password.php',
        'logout.php'
    ];

    if (
        !empty($_SESSION['must_change_password']) &&
        !in_array($current_page, $allowed_pages, true)
    ) {

        header(
            "Location: " .
            PROJECT_BASE .
            "/student/change_password.php"
        );

        exit();
    }
}


/**
 * Protect a page using its required role.
 */
function require_role($role) {

    check_login();

    if (
        !isset($_SESSION['user_role']) ||
        $_SESSION['user_role'] !== $role
    ) {

        http_response_code(403);

        exit("Access denied. You are not authorized to view this page.");
    }
}


/**
 * Administrator protection.
 */
function check_admin() {

    require_role('admin');
}


/**
 * Student protection.
 */
function check_student() {

    require_role('student');
}


/**
 * Staff protection.
 */
function check_staff() {

    require_role('staff');
}


/**
 * Retrieve authenticated user information.
 */
function get_logged_in_user() {

    if (isset($_SESSION['user_id'])) {

        return [
            'id' => $_SESSION['user_id'],
            'name' => $_SESSION['user_name'] ?? '',
            'email' => $_SESSION['user_email'] ?? '',
            'role' => $_SESSION['user_role'] ?? '',
            'id_card' => $_SESSION['user_id_card'] ?? '',
            'must_change_password' =>
                $_SESSION['must_change_password'] ?? 0
        ];
    }

    return null;
}

?>
