
<?php
// =================================================================
// STAFF MESSAGE CENTRE
// staff/messages.php
// Allows staff to communicate with users who have messaged them.
// =================================================================

// 1. Include dependencies
require_once '../includes/db.php';
require_once '../includes/session.php';
require_once '../includes/functions.php';
require_once '../includes/encryption.php';
require_once '../includes/config.php';

// 2. Protect the page
check_staff();

$user = get_logged_in_user();
$user_id = (int) $user['id'];

$error_msg = '';
$success_msg = '';

// 3. Create CSRF token
if (empty($_SESSION['staff_message_csrf'])) {
    $_SESSION['staff_message_csrf'] = bin2hex(random_bytes(32));
}

// 4. Handle sending a reply
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_reply'])) {

    $posted_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($posted_token) ||
        !hash_equals($_SESSION['staff_message_csrf'], $posted_token)
    ) {
        $error_msg = "Invalid request. Please refresh the page and try again.";
    } else {

        $active_item_id = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
        $active_other_id = filter_input(INPUT_POST, 'receiver_id', FILTER_VALIDATE_INT);

        $reply_text = trim($_POST['reply_message'] ?? '');

        if (
            !$active_item_id ||
            !$active_other_id ||
            $active_item_id <= 0 ||
            $active_other_id <= 0
        ) {
            $error_msg = "Invalid conversation selected.";
        } elseif ($active_other_id === $user_id) {
            $error_msg = "You cannot send a message to yourself.";
        } elseif ($reply_text === '') {
            $error_msg = "Your message cannot be empty.";
        } elseif (strlen($reply_text) > 5000) {
            $error_msg = "Your message is too long. Please keep it below 5,000 characters.";
        } else {

            // Confirm that this conversation already exists
            // and that the staff member is one of its participants.
            $check_query = "
                SELECT id
                FROM messages
                WHERE item_id = ?
                AND (
                    (sender_id = ? AND receiver_id = ?)
                    OR
                    (sender_id = ? AND receiver_id = ?)
                )
                LIMIT 1
            ";

            $check_stmt = mysqli_prepare($conn, $check_query);

            if ($check_stmt) {

                mysqli_stmt_bind_param(
                    $check_stmt,
                    "iiiii",
                    $active_item_id,
                    $user_id,
                    $active_other_id,
                    $active_other_id,
                    $user_id
                );

                mysqli_stmt_execute($check_stmt);
                $check_result = mysqli_stmt_get_result($check_stmt);
                $conversation_exists = mysqli_num_rows($check_result) > 0;

                mysqli_stmt_close($check_stmt);

                if (!$conversation_exists) {

                    $error_msg = "You are not authorised to reply to this conversation.";

                } else {

                    // Encrypt the message before saving it.
                    $encrypted_message = encryptMessage($reply_text);

                    $insert_query = "
                        INSERT INTO messages
                        (sender_id, receiver_id, item_id, message)
                        VALUES (?, ?, ?, ?)
                    ";

                    $insert_stmt = mysqli_prepare($conn, $insert_query);

                    if ($insert_stmt) {

                        mysqli_stmt_bind_param(
                            $insert_stmt,
                            "iiis",
                            $user_id,
                            $active_other_id,
                            $active_item_id,
                            $encrypted_message
                        );

                        if (mysqli_stmt_execute($insert_stmt)) {

                            mysqli_stmt_close($insert_stmt);

                            // Post-Redirect-Get prevents duplicate messages.
                            header(
                                "Location: messages.php?chat_user_id=" .
                                $active_other_id .
                                "&item_id=" .
                                $active_item_id
                            );
                            exit();

                        } else {

                            $error_msg = "Unable to send your message. Please try again.";
                            mysqli_stmt_close($insert_stmt);
                        }

                    } else {

                        $error_msg = "Unable to prepare the message. Please try again.";
                    }
                }

            } else {

                $error_msg = "Unable to verify the conversation.";
            }
        }
    }
}

// 5. Retrieve conversations involving the logged-in staff member
$conversations = [];
$all_messages = [];
$unread_msg_count = 0;

$conversations_query = "
    SELECT
        m.*,
        i.title AS item_title,
        i.image AS item_pic,
        i.item_type,
        i.status AS item_status,
        u.full_name AS other_name,
        u.profile_picture AS other_pic,
        u.role AS other_role,
        u.id AS other_id

    FROM messages m

    INNER JOIN items i
        ON m.item_id = i.id

    INNER JOIN users u
        ON u.id = IF(m.sender_id = ?, m.receiver_id, m.sender_id)

    WHERE m.sender_id = ?
       OR m.receiver_id = ?

    ORDER BY m.created_at DESC
";

$conversations_stmt = mysqli_prepare($conn, $conversations_query);

if ($conversations_stmt) {

    mysqli_stmt_bind_param(
        $conversations_stmt,
        "iii",
        $user_id,
        $user_id,
        $user_id
    );

    mysqli_stmt_execute($conversations_stmt);

    $conversations_result = mysqli_stmt_get_result($conversations_stmt);

    while ($row = mysqli_fetch_assoc($conversations_result)) {
        $all_messages[] = $row;
    }

    mysqli_stmt_close($conversations_stmt);
}

// 6. Group messages by item and other participant
foreach ($all_messages as $msg) {

    $item_id = (int) $msg['item_id'];
    $other_id = (int) $msg['other_id'];

    $conversation_key = $item_id . '_' . $other_id;

    if (!isset($conversations[$conversation_key])) {

        $conversations[$conversation_key] = [
            'item_id' => $item_id,
            'item_title' => $msg['item_title'],
            'item_pic' => $msg['item_pic'],
            'item_type' => $msg['item_type'],
            'item_status' => $msg['item_status'],
            'other_id' => $other_id,
            'other_name' => $msg['other_name'],
            'other_pic' => $msg['other_pic'],
            'other_role' => $msg['other_role'],
            'last_message' => $msg['message'],
            'last_message_time' => $msg['created_at'],
            'unread_count' => 0
        ];
    }

    // Count messages received by this staff account that are unread.
    if (
        (int) $msg['receiver_id'] === $user_id &&
        (int) $msg['is_read'] === 0
    ) {
        $conversations[$conversation_key]['unread_count']++;
        $unread_msg_count++;
    }
}

// 7. Select active conversation
$active_item_id = isset($_GET['item_id'])
    ? (int) $_GET['item_id']
    : 0;

$active_other_id = isset($_GET['chat_user_id'])
    ? (int) $_GET['chat_user_id']
    : 0;

// Open the latest conversation automatically if none is selected.
if (
    ($active_item_id === 0 || $active_other_id === 0) &&
    count($conversations) > 0
) {
    $first_conversation = reset($conversations);

    $active_item_id = $first_conversation['item_id'];
    $active_other_id = $first_conversation['other_id'];
}

$active_key = $active_item_id . '_' . $active_other_id;

$active_conv = isset($conversations[$active_key])
    ? $conversations[$active_key]
    : null;

// 8. Mark incoming messages in the active conversation as read.
if ($active_conv && $active_conv['unread_count'] > 0) {

    $mark_query = "
        UPDATE messages
        SET is_read = 1
        WHERE item_id = ?
          AND sender_id = ?
          AND receiver_id = ?
          AND is_read = 0
    ";

    $mark_stmt = mysqli_prepare($conn, $mark_query);

    if ($mark_stmt) {

        mysqli_stmt_bind_param(
            $mark_stmt,
            "iii",
            $active_item_id,
            $active_other_id,
            $user_id
        );

        if (mysqli_stmt_execute($mark_stmt)) {

            $unread_msg_count -= $active_conv['unread_count'];

            $conversations[$active_key]['unread_count'] = 0;
            $active_conv['unread_count'] = 0;
        }

        mysqli_stmt_close($mark_stmt);
    }
}

// 9. Retrieve messages in the active conversation.
$active_messages = [];

if ($active_conv) {

    $logs_query = "
        SELECT
            m.*,
            u.full_name AS sender_name,
            u.profile_picture AS sender_pic

        FROM messages m

        INNER JOIN users u
            ON m.sender_id = u.id

        WHERE m.item_id = ?

        AND (
            (m.sender_id = ? AND m.receiver_id = ?)
            OR
            (m.sender_id = ? AND m.receiver_id = ?)
        )

        ORDER BY m.created_at ASC
    ";

    $logs_stmt = mysqli_prepare($conn, $logs_query);

    if ($logs_stmt) {

        mysqli_stmt_bind_param(
            $logs_stmt,
            "iiiii",
            $active_item_id,
            $user_id,
            $active_other_id,
            $active_other_id,
            $user_id
        );

        mysqli_stmt_execute($logs_stmt);

        $logs_result = mysqli_stmt_get_result($logs_stmt);

        while ($row = mysqli_fetch_assoc($logs_result)) {
            $active_messages[] = $row;
        }

        mysqli_stmt_close($logs_stmt);
    }
}

// 10. Count pending claims across found items for the sidebar.
$claims_count = get_count(
    $conn,
    "SELECT COUNT(*)
     FROM claims c
     INNER JOIN items i ON c.item_id = i.id
     WHERE i.item_type = 'Found'
       AND c.owner_response = 'Pending'",
    [],
    ""
);

// 11. Page setup
$base_path = "../";

include_once '../includes/header.php';
?>

<style>
    .staff-chat-container {
        display: grid;
        grid-template-columns: 350px minmax(0, 1fr);
        background: #fff;
        border: 1px solid var(--border-gray);
        border-radius: 12px;
        height: 700px;
        overflow: hidden;
        box-shadow: 0 4px 8px rgba(0,0,0,0.04);
    }

    .staff-chat-sidebar {
        border-right: 1px solid var(--border-gray);
        display: flex;
        flex-direction: column;
        background: #fff;
        min-height: 0;
    }

    .staff-chat-sidebar-header {
        padding: 1.25rem;
        border-bottom: 1px solid var(--border-gray);
    }

    .staff-chat-sidebar-header h4 {
        margin: 0;
        font-size: 1.1rem;
        color: var(--dark-charcoal);
    }

    .staff-chat-search {
        width: 100%;
        margin-top: 1rem;
        padding: 0.65rem 0.8rem;
        border: 1px solid var(--border-gray);
        border-radius: 8px;
        background: #f8fafc;
        outline: none;
    }

    .staff-chat-list {
        flex: 1;
        overflow-y: auto;
    }

    .staff-chat-list-item {
        display: flex;
        align-items: center;
        gap: 0.8rem;
        padding: 1rem;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        text-decoration: none;
        color: inherit;
        background: #fff;
    }

    .staff-chat-list-item:hover {
        background: #f8fafc;
    }

    .staff-chat-list-item.active {
        background: #eff6ff;
        border-left: 4px solid var(--primary-blue);
    }

    .staff-chat-avatar {
        width: 46px;
        height: 46px;
        border-radius: 50%;
        object-fit: cover;
        flex-shrink: 0;
        border: 1px solid #e5e7eb;
    }

    .staff-chat-info {
        flex: 1;
        min-width: 0;
    }

    .staff-chat-info-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }

    .staff-chat-info-top h5 {
        margin: 0;
        font-size: 0.9rem;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    .staff-chat-time {
        font-size: 0.7rem;
        color: var(--medium-gray);
        white-space: nowrap;
    }

    .staff-chat-item-title {
        color: var(--primary-blue);
        font-size: 0.78rem;
        font-weight: 600;
        margin: 0.2rem 0;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    .staff-chat-preview {
        color: var(--medium-gray);
        font-size: 0.8rem;
        margin: 0;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
    }

    .staff-chat-unread {
        background: var(--primary-blue);
        color: #fff;
        font-size: 0.7rem;
        padding: 0.2rem 0.5rem;
        border-radius: 20px;
        font-weight: 700;
    }

    .staff-chat-empty {
        padding: 3rem 1rem;
        text-align: center;
        color: var(--medium-gray);
    }

    .staff-chat-window {
        display: flex;
        flex-direction: column;
        min-width: 0;
        min-height: 0;
        background: #f8fafc;
    }

    .staff-chat-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        padding: 1rem 1.25rem;
        background: #fff;
        border-bottom: 1px solid var(--border-gray);
    }

    .staff-chat-person {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        min-width: 0;
    }

    .staff-chat-person h4 {
        margin: 0;
        font-size: 1rem;
    }

    .staff-chat-person p {
        margin: 0.2rem 0 0;
        font-size: 0.78rem;
        color: var(--medium-gray);
    }

    .staff-chat-item-card {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        padding: 0.4rem 0.6rem;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        text-decoration: none;
        color: inherit;
        max-width: 260px;
    }

    .staff-chat-item-card img {
        width: 38px;
        height: 38px;
        object-fit: cover;
        border-radius: 5px;
    }

    .staff-chat-item-card span {
        font-size: 0.8rem;
        font-weight: 600;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .staff-chat-history {
        flex: 1;
        min-height: 0;
        overflow-y: auto;
        padding: 1.5rem;
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .staff-message-row {
        display: flex;
        gap: 0.6rem;
        max-width: 80%;
    }

    .staff-message-row.incoming {
        align-self: flex-start;
    }

    .staff-message-row.outgoing {
        align-self: flex-end;
        flex-direction: row-reverse;
    }

    .staff-message-avatar {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        object-fit: cover;
        align-self: flex-end;
    }

    .staff-message-bubble {
        padding: 0.75rem 1rem;
        border-radius: 15px;
        font-size: 0.9rem;
        line-height: 1.5;
        overflow-wrap: anywhere;
        box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    }

    .incoming .staff-message-bubble {
        background: #fff;
        color: var(--dark-charcoal);
        border: 1px solid #e2e8f0;
        border-bottom-left-radius: 4px;
    }

    .outgoing .staff-message-bubble {
        background: var(--primary-blue);
        color: #fff;
        border-bottom-right-radius: 4px;
    }

    .staff-message-meta {
        display: block;
        font-size: 0.7rem;
        margin-top: 0.3rem;
        text-align: right;
        opacity: 0.75;
    }

    .staff-chat-input-panel {
        padding: 1rem 1.25rem;
        background: #fff;
        border-top: 1px solid var(--border-gray);
    }

    .staff-chat-form {
        display: flex;
        gap: 0.75rem;
        align-items: center;
    }

    .staff-chat-input {
        flex: 1;
        min-width: 0;
        padding: 0.75rem 1rem;
        border: 1px solid var(--border-gray);
        border-radius: 25px;
        outline: none;
        background: #f8fafc;
    }

    .staff-chat-input:focus {
        border-color: var(--primary-blue);
        background: #fff;
    }

    .staff-chat-send {
        width: 44px;
        height: 44px;
        border: none;
        border-radius: 50%;
        background: var(--primary-blue);
        color: #fff;
        cursor: pointer;
        flex-shrink: 0;
    }

    .staff-chat-send:hover {
        opacity: 0.9;
    }

    .staff-chat-window-empty {
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        text-align: center;
        height: 100%;
        padding: 2rem;
        color: var(--medium-gray);
    }

    .staff-chat-window-empty i {
        font-size: 3rem;
        margin-bottom: 1rem;
        color: #cbd5e1;
    }

    .staff-chat-window-empty h4 {
        color: var(--dark-charcoal);
    }

    .staff-chat-alert {
        margin: 1rem;
        padding: 0.8rem 1rem;
        border-radius: 8px;
    }

    .staff-chat-alert.error {
        background: #fee2e2;
        color: #991b1b;
    }

    .staff-chat-back {
        display: none;
    }

    @media (max-width: 900px) {
        .staff-chat-container {
            grid-template-columns: 300px minmax(0, 1fr);
        }
    }

    @media (max-width: 700px) {
        .staff-chat-container {
            grid-template-columns: 1fr;
            height: 650px;
        }

        .staff-chat-sidebar {
            display: <?php echo $active_conv ? 'none' : 'flex'; ?>;
        }

        .staff-chat-window {
            display: <?php echo $active_conv ? 'flex' : 'none'; ?>;
        }

        .staff-chat-back {
            display: inline-block;
            margin-right: 0.4rem;
            color: var(--primary-blue);
            text-decoration: none;
        }

        .staff-chat-header {
            padding: 0.75rem;
        }

        .staff-chat-item-card {
            max-width: 130px;
        }

        .staff-chat-history {
            padding: 1rem;
        }

        .staff-message-row {
            max-width: 90%;
        }
    }
</style>

<div class="dashboard-layout">

    <!-- STAFF SIDEBAR -->
    <aside class="dash-sidebar">

        <div class="sidebar-profile">

            <img
                src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($user['avatar'] ?? 'default_avatar.png'); ?>"
                alt="Staff Avatar"
                class="sidebar-avatar"
                onerror="this.src='../assets/images/default_profile.jpg'"
            >

            <h4><?php echo htmlspecialchars($user['name']); ?></h4>

            <p><?php echo htmlspecialchars($user['id_card']); ?></p>

            <span class="badge-role mt-1">Staff</span>

        </div>

        <nav class="sidebar-menu">

            <a href="dashboard.php" class="sidebar-link">
                <i class="fas fa-th-large"></i>
                Dashboard
            </a>

            <a href="found_items.php" class="sidebar-link">
                <i class="fas fa-box-open"></i>
                Found Items
            </a>

            <a href="claims.php" class="sidebar-link">
                <i class="fas fa-clipboard-check"></i>
                Student Claims
                <?php if ($claims_count > 0): ?>
                    <span class="text-green">(<?php echo $claims_count; ?>)</span>
                <?php endif; ?>
            </a>

            <a href="messages.php" class="sidebar-link active">
                <i class="fas fa-envelope"></i>
                Messages
                <?php if ($unread_msg_count > 0): ?>
                    <span class="text-blue">(<?php echo $unread_msg_count; ?>)</span>
                <?php endif; ?>
            </a>

        </nav>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="dash-main" style="max-width:100%; padding:0;">

        <?php if ($error_msg !== ''): ?>
            <div class="staff-chat-alert error">
                <?php echo htmlspecialchars($error_msg); ?>
            </div>
        <?php endif; ?>

        <div class="staff-chat-container">

            <!-- CONVERSATION LIST -->
            <div class="staff-chat-sidebar">

                <div class="staff-chat-sidebar-header">

                    <h4>
                        <i class="far fa-comments text-blue"></i>
                        Staff Messages
                    </h4>

                    <input
                        type="text"
                        id="staffChatSearch"
                        class="staff-chat-search"
                        placeholder="Search conversations..."
                        onkeyup="filterStaffChats()"
                    >

                </div>

                <div class="staff-chat-list" id="staffChatList">

                    <?php if (count($conversations) > 0): ?>

                        <?php foreach ($conversations as $conv): ?>

                            <?php
                            $is_active = (
                                (int) $conv['item_id'] === $active_item_id &&
                                (int) $conv['other_id'] === $active_other_id
                            );

                            $item_type_label = ucfirst(strtolower($conv['item_type']));
                            ?>

                            <a
                                href="messages.php?chat_user_id=<?php echo (int) $conv['other_id']; ?>&item_id=<?php echo (int) $conv['item_id']; ?>"
                                class="staff-chat-list-item <?php echo $is_active ? 'active' : ''; ?>"
                            >

                                <img
                                    src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($conv['other_pic'] ?? 'default_avatar.png'); ?>"
                                    alt="User"
                                    class="staff-chat-avatar"
                                    onerror="this.src='../assets/images/default_profile.jpg'"
                                >

                                <div class="staff-chat-info">

                                    <div class="staff-chat-info-top">

                                        <h5>
                                            <?php echo htmlspecialchars($conv['other_name']); ?>
                                        </h5>

                                        <span class="staff-chat-time">
                                            <?php echo date('H:i', strtotime($conv['last_message_time'])); ?>
                                        </span>

                                    </div>

                                    <p class="staff-chat-item-title">
                                        [<?php echo htmlspecialchars($item_type_label); ?>]
                                        <?php echo htmlspecialchars($conv['item_title']); ?>
                                    </p>

                                    <p class="staff-chat-preview">
                                        <?php
                                        echo htmlspecialchars(
                                            decryptMessage($conv['last_message'])
                                        );
                                        ?>
                                    </p>

                                </div>

                                <?php if ($conv['unread_count'] > 0): ?>

                                    <span class="staff-chat-unread">
                                        <?php echo (int) $conv['unread_count']; ?>
                                    </span>

                                <?php endif; ?>

                            </a>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="staff-chat-empty">

                            <i class="far fa-envelope-open fa-2x"></i>

                            <p><strong>No messages yet.</strong></p>

                            <p style="font-size:0.82rem;">
                                Messages sent to your staff account by students
                                or other users will appear here.
                            </p>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

            <!-- ACTIVE CONVERSATION -->
            <div class="staff-chat-window">

                <?php if ($active_conv): ?>

                    <!-- CHAT HEADER -->
                    <div class="staff-chat-header">

                        <div class="staff-chat-person">

                            <a href="messages.php" class="staff-chat-back">
                                <i class="fas fa-arrow-left"></i>
                            </a>

                            <img
                                src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($active_conv['other_pic'] ?? 'default_avatar.png'); ?>"
                                alt="User"
                                class="staff-chat-avatar"
                                onerror="this.src='../assets/images/default_profile.jpg'"
                            >

                            <div>

                                <h4>
                                    <?php echo htmlspecialchars($active_conv['other_name']); ?>
                                </h4>

                                <p>
                                    <?php echo htmlspecialchars(ucfirst($active_conv['other_role'])); ?>
                                </p>

                            </div>

                        </div>

                        <a
                            href="<?php echo $base_path; ?>item.php?id=<?php echo (int) $active_conv['item_id']; ?>"
                            class="staff-chat-item-card"
                            title="View associated item"
                        >

                            <img
                                src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($active_conv['item_pic'] ?? 'default-item.png'); ?>"
                                alt="Item"
                                onerror="this.src='../assets/images/default-item.png'"
                            >

                            <span>
                                <?php echo htmlspecialchars($active_conv['item_title']); ?>
                            </span>

                        </a>

                    </div>

                    <!-- CHAT HISTORY -->
                    <div class="staff-chat-history" id="staffChatHistory">

                        <?php foreach ($active_messages as $message): ?>

                            <?php
                            $is_mine = (
                                (int) $message['sender_id'] === $user_id
                            );

                            $message_class = $is_mine
                                ? 'outgoing'
                                : 'incoming';
                            ?>

                            <div class="staff-message-row <?php echo $message_class; ?>">

                                <img
                                    src="<?php echo $base_path; ?>assets/uploads/<?php echo htmlspecialchars($message['sender_pic'] ?? 'default_avatar.png'); ?>"
                                    alt="Sender"
                                    class="staff-message-avatar"
                                    onerror="this.src='../assets/images/default_profile.jpg'"
                                >

                                <div class="staff-message-bubble">

                                    <div>
                                        <?php
                                        echo nl2br(
                                            htmlspecialchars(
                                                decryptMessage($message['message'])
                                            )
                                        );
                                        ?>
                                    </div>

                                    <span class="staff-message-meta">
                                        <?php
                                        echo date(
                                            'M d, H:i',
                                            strtotime($message['created_at'])
                                        );
                                        ?>
                                    </span>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                    <!-- REPLY FORM -->
                    <div class="staff-chat-input-panel">

                        <form
                            action="messages.php?chat_user_id=<?php echo $active_other_id; ?>&item_id=<?php echo $active_item_id; ?>"
                            method="POST"
                            class="staff-chat-form"
                        >

                            <input
                                type="hidden"
                                name="send_reply"
                                value="1"
                            >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?php echo htmlspecialchars($_SESSION['staff_message_csrf']); ?>"
                            >

                            <input
                                type="hidden"
                                name="item_id"
                                value="<?php echo $active_item_id; ?>"
                            >

                            <input
                                type="hidden"
                                name="receiver_id"
                                value="<?php echo $active_other_id; ?>"
                            >

                            <input
                                type="text"
                                name="reply_message"
                                class="staff-chat-input"
                                placeholder="Write your reply..."
                                maxlength="5000"
                                required
                                autocomplete="off"
                            >

                            <button
                                type="submit"
                                class="staff-chat-send"
                                title="Send message"
                            >
                                <i class="fas fa-paper-plane"></i>
                            </button>

                        </form>

                    </div>

                <?php else: ?>

                    <div class="staff-chat-window-empty">

                        <i class="far fa-comments"></i>

                        <h4>Staff Message Centre</h4>

                        <p style="max-width:400px; line-height:1.6;">
                            Select a conversation from the left to read
                            messages and reply to the sender.
                        </p>

                    </div>

                <?php endif; ?>

            </div>

        </div>

    </main>

</div>

<script>
    // Automatically scroll to the latest message.
    window.addEventListener('DOMContentLoaded', function () {

        const chatHistory = document.getElementById('staffChatHistory');

        if (chatHistory) {
            chatHistory.scrollTop = chatHistory.scrollHeight;
        }

    });

    // Search/filter conversations.
    function filterStaffChats() {

        const input = document.getElementById('staffChatSearch');
        const filter = input.value.toLowerCase();

        const list = document.getElementById('staffChatList');

        const conversations = list.getElementsByClassName(
            'staff-chat-list-item'
        );

        for (let i = 0; i < conversations.length; i++) {

            const text = conversations[i].textContent.toLowerCase();

            conversations[i].style.display =
                text.includes(filter) ? '' : 'none';

        }
    }
</script>

<?php
mysqli_close($conn);

include_once '../includes/footer.php';
?>
