<?php
// =================================================================
// PHP Session Inactivity Timeout Handler (includes/session_timeout.php)
// Enforces a server-side 30-minute (1800s) maximum inactivity lifetime.
// =================================================================

function check_session_timeout($timeout_seconds = 60) {
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    if (isset($_SESSION['user_id'])) {
        // Check if last activity timestamp exists
        if (isset($_SESSION['last_activity'])) {
            $inactive_duration = time() - $_SESSION['last_activity'];
            
            // If inactive duration exceeds timeout limit (30 mins = 1800s)
            if ($inactive_duration > $timeout_seconds) {
                // Clear session data array
                $_SESSION = array();

                // Unset and destroy session
                if (function_exists('session_unset')) {
                    session_unset();
                }
                if (function_exists('session_destroy')) {
                    session_destroy();
                }

                // Determine relative login route based on execution location
                $script_dir = basename(dirname($_SERVER['PHP_SELF'] ?? ''));
                $login_path = ($script_dir === 'user' || $script_dir === 'admin') ? '../login.php?msg=timeout' : 'login.php?msg=timeout';

                // Redirect to login page with timeout notice
                header("Location: " . $login_path);
                exit();
            }
        }

        // Update last activity timestamp to current server time on active request
        $_SESSION['last_activity'] = time();
    }
}

// Automatically invoke timeout verification when this file is required
check_session_timeout(1800);
?>
