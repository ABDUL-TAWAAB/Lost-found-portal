
<?php
// ================================================================
// STAFF PROFILE PAGE
// staff/profile.php
// Allows staff to view and update their profile information,
// upload a profile picture, and change their password.
// ================================================================

// 1. Include dependencies
require_once '../includes/db.php';
require_once '../includes/session.php';
require_once '../includes/functions.php';

// 2. Protect page - staff accounts only
check_staff();

// 3. Retrieve logged-in staff information
$session_user = get_logged_in_user();
$user_id = (int) $session_user['id'];

$error_msg = "";
$success_msg = "";
$success = false;

// 4. Create CSRF token
if (empty($_SESSION['staff_profile_csrf'])) {
    $_SESSION['staff_profile_csrf'] = bin2hex(random_bytes(32));
}

// 5. Fetch latest staff information
$user_query = "
    SELECT id, full_name, student_staff_id, email, phone,
           password, role, profile_picture, account_status
    FROM users
    WHERE id = ? AND role = 'staff'
    LIMIT 1
";

$stmt = mysqli_prepare($conn, $user_query);
$user_data = null;

if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $user_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);
    $user_data = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);
}

if (!$user_data) {
    mysqli_close($conn);
    header("Location: dashboard.php");
    exit();
}

// 6. Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verify CSRF token
    $submitted_token = $_POST['csrf_token'] ?? '';

    if (
        empty($submitted_token) ||
        !hash_equals($_SESSION['staff_profile_csrf'], $submitted_token)
    ) {
        $error_msg = "Invalid form submission. Please refresh the page and try again.";
    } else {

        // Retrieve form information
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');

        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        // Required field validation
        if (
            empty($full_name) ||
            empty($email) ||
            empty($phone)
        ) {
            $error_msg = "Please fill in all required fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error_msg = "Please enter a valid email address.";
        } elseif (strlen($full_name) > 100) {
            $error_msg = "Full name must not exceed 100 characters.";
        } elseif (strlen($email) > 100) {
            $error_msg = "Email address must not exceed 100 characters.";
        } elseif (strlen($phone) > 20) {
            $error_msg = "Phone number must not exceed 20 characters.";
        }

        // Check whether email belongs to another account
        if (empty($error_msg)) {

            $uniq_query = "
                SELECT id
                FROM users
                WHERE email = ? AND id != ?
                LIMIT 1
            ";

            $uniq_stmt = mysqli_prepare($conn, $uniq_query);

            if ($uniq_stmt) {
                mysqli_stmt_bind_param(
                    $uniq_stmt,
                    "si",
                    $email,
                    $user_id
                );

                mysqli_stmt_execute($uniq_stmt);
                mysqli_stmt_store_result($uniq_stmt);

                if (mysqli_stmt_num_rows($uniq_stmt) > 0) {
                    $error_msg = "This email address is already registered to another account.";
                }

                mysqli_stmt_close($uniq_stmt);

            } else {
                $error_msg = "Unable to validate your email address.";
            }
        }

        // Validate optional password change
        $update_password = false;
        $hashed_password = '';

        if (empty($error_msg) && !empty($new_password)) {

            if ($new_password !== $confirm_password) {
                $error_msg = "New passwords do not match.";
            } elseif (strlen($new_password) < 6) {
                $error_msg = "New password must be at least 6 characters long.";
            } else {
                $update_password = true;
                $hashed_password = password_hash(
                    $new_password,
                    PASSWORD_DEFAULT
                );
            }
        }

        // Handle profile picture
        $profile_pic = $user_data['profile_picture'];

        if (
            empty($error_msg) &&
            isset($_FILES['profile_pic']) &&
            $_FILES['profile_pic']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            if ($_FILES['profile_pic']['error'] !== UPLOAD_ERR_OK) {
                $error_msg = "There was a problem uploading your profile picture.";
            } else {

                $uploaded = upload_image(
                    $_FILES['profile_pic'],
                    '../assets/uploads/',
                    $user_data['profile_picture']
                );

                if ($uploaded !== false) {
                    $profile_pic = $uploaded;
                } else {
                    $error_msg = "Failed to upload profile picture. Ensure the image is under 2MB and is JPG, PNG or GIF.";
                }
            }
        }

        // Save profile information
        if (empty($error_msg)) {

            if ($update_password) {

                $update_query = "
                    UPDATE users
                    SET full_name = ?,
                        email = ?,
                        phone = ?,
                        password = ?,
                        profile_picture = ?
                    WHERE id = ? AND role = 'staff'
                ";

                $up_stmt = mysqli_prepare($conn, $update_query);

                if ($up_stmt) {
                    mysqli_stmt_bind_param(
                        $up_stmt,
                        "sssssi",
                        $full_name,
                        $email,
                        $phone,
                        $hashed_password,
                        $profile_pic,
                        $user_id
                    );

                    $success = mysqli_stmt_execute($up_stmt);
                    mysqli_stmt_close($up_stmt);
                }

            } else {

                $update_query = "
                    UPDATE users
                    SET full_name = ?,
                        email = ?,
                        phone = ?,
                        profile_picture = ?
                    WHERE id = ? AND role = 'staff'
                ";

                $up_stmt = mysqli_prepare($conn, $update_query);

                if ($up_stmt) {
                    mysqli_stmt_bind_param(
                        $up_stmt,
                        "ssssi",
                        $full_name,
                        $email,
                        $phone,
                        $profile_pic,
                        $user_id
                    );

                    $success = mysqli_stmt_execute($up_stmt);
                    mysqli_stmt_close($up_stmt);
                }
            }

            if ($success) {

                $success_msg = "Your staff profile has been updated successfully!";

                // Update session information
                $_SESSION['user_name'] = $full_name;
                $_SESSION['user_email'] = $email;

                // Refresh displayed information
                $user_data['full_name'] = $full_name;
                $user_data['email'] = $email;
                $user_data['phone'] = $phone;
                $user_data['profile_picture'] = $profile_pic;

                // Refresh CSRF token
                $_SESSION['staff_profile_csrf'] = bin2hex(random_bytes(32));

            } else {
                $error_msg = "Failed to update your profile. Please try again.";
            }
        }
    }
}

// 7. Fetch sidebar counts
$claims_count = get_count(
    $conn,
    "SELECT COUNT(*)
     FROM claims c
     JOIN items i ON c.item_id = i.id
     WHERE i.item_type = 'Found'
     AND c.owner_response = 'Pending'",
    [],
    ""
);

$unread_msg_count = get_count(
    $conn,
    "SELECT COUNT(*)
     FROM messages
     WHERE receiver_id = ? AND is_read = 0",
    [$user_id],
    "i"
);

// 8. Page setup
$base_path = "../";

include_once '../includes/header.php';
?>

<div class="dashboard-layout">

    <!-- STAFF SIDEBAR -->
    <aside class="dash-sidebar">

        <div class="sidebar-profile">

            <img
                src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($user_data['profile_picture'] ?? 'default_avatar.png'); ?>"
                alt="Staff Profile Picture"
                class="sidebar-avatar"
                onerror="this.src='../assets/images/default_profile.jpg'"
            >

            <h4><?php echo htmlspecialchars($user_data['full_name']); ?></h4>

            <p><?php echo htmlspecialchars($user_data['student_staff_id']); ?></p>

            <span class="badge-role mt-1">Staff</span>

        </div>

        <nav class="sidebar-menu">

            <a href="dashboard.php" class="sidebar-link">
                <i class="fas fa-th-large"></i>
                Dashboard
            </a>

            <a href="found_items.php" class="sidebar-link">
                <i class="fas fa-search"></i>
                Found Items
            </a>

            <a href="claims.php" class="sidebar-link">
                <i class="fas fa-gavel"></i>
                Manage Claims
                <?php if ($claims_count > 0): ?>
                    <span class="text-green">(<?php echo $claims_count; ?>)</span>
                <?php endif; ?>
            </a>

            <a href="messages.php" class="sidebar-link">
                <i class="fas fa-envelope"></i>
                Messages
                <?php if ($unread_msg_count > 0): ?>
                    <span class="text-blue">(<?php echo $unread_msg_count; ?>)</span>
                <?php endif; ?>
            </a>

            <a href="profile.php" class="sidebar-link active">
                <i class="fas fa-user-circle"></i>
                Profile Settings
            </a>

        </nav>

    </aside>

    <!-- MAIN WORKSPACE -->
    <main class="dash-main">

        <div class="spec-table-card">

            <div class="dash-header"
                 style="border-bottom: 1px solid var(--light-gray); padding-bottom: 1rem; margin-bottom: 1.5rem;">

                <h3>
                    <i class="fas fa-user-edit text-blue"></i>
                    Staff Profile Settings
                </h3>

                <p style="color: var(--medium-gray); font-size: 0.9rem; margin-top: 0.25rem;">
                    View and update your staff information, profile picture and account password.
                </p>

            </div>

            <!-- ERROR MESSAGE -->
            <?php if (!empty($error_msg)): ?>

                <div class="alert alert-danger" style="margin-bottom: 1.5rem;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <?php echo htmlspecialchars($error_msg); ?>
                </div>

            <?php endif; ?>

            <!-- SUCCESS MESSAGE -->
            <?php if (!empty($success_msg)): ?>

                <div class="alert alert-success" style="margin-bottom: 1.5rem;">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success_msg); ?>
                </div>

            <?php endif; ?>

            <!-- PROFILE FORM -->
            <form
                action="profile.php"
                method="POST"
                enctype="multipart/form-data"
                class="auth-form"
                style="max-width: 100%; padding: 0;"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['staff_profile_csrf']); ?>"
                >

                <div style="display: flex; flex-direction: column; gap: 2rem;">

                    <!-- PROFILE PICTURE -->
                    <div style="display: flex; align-items: center; gap: 1.5rem; flex-wrap: wrap; background: #f8fafc; padding: 1.25rem; border-radius: 8px; border: 1px solid #e2e8f0;">

                        <img
                            src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($user_data['profile_picture'] ?? 'default_avatar.png'); ?>"
                            alt="Profile Picture"
                            style="width: 90px; height: 90px; border-radius: 50%; object-fit: cover; border: 3px solid var(--blue); box-shadow: var(--shadow-sm);"
                            onerror="this.src='../assets/images/default_profile.jpg'"
                        >

                        <div>

                            <h4 style="margin: 0 0 0.25rem 0; font-size: 1.1rem; color: var(--dark-gray);">
                                Profile Picture
                            </h4>

                            <p style="margin: 0 0 0.75rem 0; font-size: 0.85rem; color: var(--medium-gray);">
                                Upload a new profile picture (JPG, PNG or GIF, maximum 2MB).
                            </p>

                            <input
                                type="file"
                                name="profile_pic"
                                id="profile_pic"
                                accept=".jpg,.jpeg,.png,.gif"
                                style="font-size: 0.85rem;"
                            >

                        </div>

                    </div>

                    <!-- PERSONAL INFORMATION -->
                    <div>

                        <h4 style="margin-bottom: 1rem; color: var(--blue); border-bottom: 1px solid #e2e8f0; padding-bottom: 0.5rem;">
                            <i class="far fa-address-card"></i>
                            Personal Information
                        </h4>

                        <div class="form-row"
                             style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem; margin-bottom: 1.5rem;">

                            <div class="form-group" style="margin-bottom: 0;">

                                <label for="full_name">
                                    <i class="fas fa-user"></i>
                                    Full Name <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="text"
                                    id="full_name"
                                    name="full_name"
                                    required
                                    maxlength="100"
                                    value="<?php echo htmlspecialchars($user_data['full_name']); ?>"
                                    placeholder="Enter your full name"
                                >

                            </div>

                            <div class="form-group" style="margin-bottom: 0;">

                                <label for="student_staff_id">
                                    <i class="fas fa-id-card"></i>
                                    Staff ID
                                </label>

                                <input
                                    type="text"
                                    id="student_staff_id"
                                    value="<?php echo htmlspecialchars($user_data['student_staff_id']); ?>"
                                    readonly
                                    style="background: #f1f5f9; cursor: not-allowed;"
                                >

                                <small style="color: var(--medium-gray);">
                                    Your Staff ID cannot be changed here.
                                </small>

                            </div>

                        </div>

                        <div class="form-row"
                             style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem;">

                            <div class="form-group" style="margin-bottom: 0;">

                                <label for="email">
                                    <i class="fas fa-envelope"></i>
                                    Email Address <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="email"
                                    id="email"
                                    name="email"
                                    required
                                    maxlength="100"
                                    value="<?php echo htmlspecialchars($user_data['email']); ?>"
                                    placeholder="Enter your email address"
                                >

                            </div>

                            <div class="form-group" style="margin-bottom: 0;">

                                <label for="phone">
                                    <i class="fas fa-phone"></i>
                                    Phone Number <span class="text-danger">*</span>
                                </label>

                                <input
                                    type="text"
                                    id="phone"
                                    name="phone"
                                    required
                                    maxlength="20"
                                    value="<?php echo htmlspecialchars($user_data['phone']); ?>"
                                    placeholder="Enter your phone number"
                                >

                            </div>

                        </div>

                    </div>

                    <!-- SECURITY SETTINGS -->
                    <div style="background: #fffbeb; border: 1px solid #fde68a; padding: 1.25rem; border-radius: 8px;">

                        <h4 style="margin: 0 0 0.5rem 0; color: #b45309;">
                            <i class="fas fa-key"></i>
                            Security Settings
                        </h4>

                        <p style="margin: 0 0 1rem 0; font-size: 0.85rem; color: #78350f;">
                            Leave these fields blank if you do not want to change your password.
                        </p>

                        <div class="form-row"
                             style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem;">

                            <div class="form-group" style="margin-bottom: 0;">

                                <label for="new_password" style="color: #78350f;">
                                    <i class="fas fa-lock"></i>
                                    New Password
                                </label>

                                <input
                                    type="password"
                                    id="new_password"
                                    name="new_password"
                                    minlength="6"
                                    placeholder="Minimum 6 characters"
                                    autocomplete="new-password"
                                    style="border-color: #fcd34d;"
                                >

                            </div>

                            <div class="form-group" style="margin-bottom: 0;">

                                <label for="confirm_password" style="color: #78350f;">
                                    <i class="fas fa-lock"></i>
                                    Confirm New Password
                                </label>

                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    placeholder="Repeat your new password"
                                    autocomplete="new-password"
                                    style="border-color: #fcd34d;"
                                >

                            </div>

                        </div>

                    </div>

                    <!-- ACCOUNT ROLE -->
                    <div style="background: #f1f5f9; padding: 1rem; border-radius: 8px; border: 1px solid #cbd5e1; display: flex; align-items: center; justify-content: space-between;">

                        <span style="font-weight: 500; color: #475569;">
                            <i class="fas fa-shield-alt"></i>
                            Account Role:
                        </span>

                        <span class="badge-role"
                              style="font-size: 0.9rem; padding: 0.35rem 0.85rem; background: var(--blue); color: #fff; border-radius: 4px; font-weight: 600;">
                            Staff
                        </span>

                    </div>

                    <!-- ACCOUNT STATUS -->
                    <div style="background: #f8fafc; padding: 1rem; border-radius: 8px; border: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">

                        <span style="font-weight: 500; color: #475569;">
                            <i class="fas fa-user-check"></i>
                            Account Status:
                        </span>

                        <span style="font-weight: 600; color: <?php echo $user_data['account_status'] === 'active' ? '#15803d' : '#b91c1c'; ?>;">
                            <?php echo ucfirst(htmlspecialchars($user_data['account_status'])); ?>
                        </span>

                    </div>

                    <!-- ACTION BUTTONS -->
                    <div style="display: flex; gap: 1rem; margin-top: 1rem; flex-wrap: wrap;">

                        <button
                            type="submit"
                            class="btn btn-primary"
                            style="padding: 0.75rem 2rem; display: flex; align-items: center; gap: 0.5rem;"
                        >
                            <i class="fas fa-save"></i>
                            Save Changes
                        </button>

                        <a
                            href="dashboard.php"
                            class="btn btn-outline"
                            style="padding: 0.75rem 1.5rem; display: flex; align-items: center; gap: 0.5rem;"
                        >
                            <i class="fas fa-times"></i>
                            Cancel
                        </a>

                    </div>

                </div>

            </form>

        </div>

    </main>

</div>

<?php
// 9. Close database connection and include footer
mysqli_close($conn);
include_once '../includes/footer.php';
?>
