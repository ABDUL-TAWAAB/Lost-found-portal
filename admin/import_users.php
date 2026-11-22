
<?php

require_once '../includes/auth.php';
require_once '../includes/db.php';

check_admin();

require_once '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

$error_msg = '';
$success_msg = '';
$preview = [];

$selected_account_type = '';

if (
    isset($_POST['account_type']) &&
    is_string($_POST['account_type'])
) {
    $selected_account_type = $_POST['account_type'];
}

// Create CSRF token.
if (empty($_SESSION['import_csrf'])) {
    $_SESSION['import_csrf'] = bin2hex(random_bytes(32));
}


// --------------------------------------------------
// HELPER: READ EXCEL CELL
// --------------------------------------------------

function getImportCellValue($sheet, $column, $row) {

    $cell = $sheet->getCell($column . $row);

    if ($cell->isFormula()) {
        throw new Exception(
            "Formula cells are not allowed. Row: " . $row
        );
    }

    return trim((string) $cell->getValue());
}


// --------------------------------------------------
// HELPER: VALIDATE IMPORT RECORD
// --------------------------------------------------

function prepareImportRecord(
    $conn,
    $full_name,
    $identifier,
    $email,
    $phone,
    $role
) {

    $full_name = trim($full_name);
    $identifier = trim($identifier);
    $email = trim($email);
    $phone = trim($phone);

    if (
        $full_name === '' ||
        $identifier === '' ||
        $email === '' ||
        $phone === ''
    ) {
        return "One or more fields are empty.";
    }

    if (strlen($full_name) > 100) {
        return "Full name is too long.";
    }

    if (strlen($identifier) > 30) {
        return "ID number is too long.";
    }

    if (
        strlen($email) > 100 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        return "Invalid email address.";
    }

    if (strlen($phone) > 20) {
        return "Phone number is too long.";
    }

    if (!in_array($role, ['student', 'staff'], true)) {
        return "Invalid account role.";
    }

    // Student index number: exactly 10 digits, starting with 5.
    if (
        $role === 'student' &&
        !preg_match('/^5[0-9]{9}$/D', $identifier)
    ) {
        return "Student index number must contain exactly 10 digits and start with 5.";
    }

    // Check existing email or ID.
    $query = "
        SELECT id
        FROM users
        WHERE email = ? OR student_staff_id = ?
        LIMIT 1
    ";

    $stmt = mysqli_prepare($conn, $query);

    if (!$stmt) {
        return "Unable to check existing accounts.";
    }

    mysqli_stmt_bind_param(
        $stmt,
        "ss",
        $email,
        $identifier
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    $existing = mysqli_fetch_assoc($result);

    mysqli_stmt_close($stmt);

    if ($existing) {
        return "Email or ID number already exists.";
    }

    return [
        'full_name' => $full_name,
        'student_staff_id' => $identifier,
        'email' => $email,
        'phone' => $phone,
        'role' => $role
    ];
}


// --------------------------------------------------
// HELPER: GENERATE TEMPORARY PASSWORD
// --------------------------------------------------

function generateTemporaryPassword($full_name, $identifier) {

    // Use the first name from the user's full name.
    $name_parts = preg_split('/\\s+/', trim($full_name));
    $first_name = $name_parts[0] ?? 'User';

    // Keep only letters and numbers in the first name.
    $first_name = preg_replace('/[^a-zA-Z0-9]/', '', $first_name);

    if ($first_name === '') {
        $first_name = 'User';
    }

    // Extract the last three digits from the student/staff ID.
    $id_digits = preg_replace('/\\D/', '', $identifier);
    $last_three_digits = substr($id_digits, -3);

    // Pad IDs with fewer than three digits so the format stays consistent.
    $last_three_digits = str_pad(
        $last_three_digits,
        3,
        '0',
        STR_PAD_LEFT
    );

    // Add three random characters to make the password less predictable.
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
    $random_suffix = '';

    for ($i = 0; $i < 3; $i++) {
        $random_suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }

    return $first_name . $last_three_digits . $random_suffix;
}


// --------------------------------------------------
// HELPER: CHECK DUPLICATES WITHIN UPLOAD
// --------------------------------------------------

function validateImportRows($conn, $rows) {

    $preview = [];

    $seen_emails = [];
    $seen_ids = [];

    foreach ($rows as $index => $row) {

        $record = prepareImportRecord(
            $conn,
            $row['full_name'],
            $row['identifier'],
            $row['email'],
            $row['phone'],
            $row['role']
        );

        $reason = '';

        if (is_string($record)) {

            $reason = $record;

        } else {

            $email_key = strtolower($record['email']);
            $id_key = strtolower($record['student_staff_id']);

            if (isset($seen_emails[$email_key])) {

                $reason = "Duplicate email within this file.";

            } elseif (isset($seen_ids[$id_key])) {

                $reason = "Duplicate ID within this file.";

            } else {

                $seen_emails[$email_key] = true;
                $seen_ids[$id_key] = true;

            }
        }

        $preview[] = [
            'number' => $index + 1,
            'name' => $row['full_name'],
            'identifier' => $row['identifier'],
            'email' => $row['email'],
            'role' => $row['role'],
            'valid' => ($reason === ''),
            'reason' => $reason,
            'record' => $reason === '' ? $record : null
        ];
    }

    return $preview;
}


// --------------------------------------------------
// PROCESS POST REQUESTS
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submitted_token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submitted_token) ||
        !hash_equals($_SESSION['import_csrf'], $submitted_token)
    ) {

        $error_msg = "Invalid request. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? 'preview';


        // ==========================================
        // ACTION 1: IMPORT VALID ACCOUNTS
        // ==========================================

        if ($action === 'import') {

            $stored_preview = $_SESSION['import_preview'] ?? [];

            if (empty($stored_preview) || !is_array($stored_preview)) {

                $error_msg = "No import preview was found. Please upload your file again.";

            } else {

                $valid_records = [];

                $seen_emails = [];
                $seen_ids = [];

                // Revalidate everything before inserting.
                foreach ($stored_preview as $item) {

                    if (
                        !isset($item['valid']) ||
                        $item['valid'] !== true ||
                        !isset($item['record']) ||
                        !is_array($item['record'])
                    ) {
                        continue;
                    }

                    $record = $item['record'];

                    $checked = prepareImportRecord(
                        $conn,
                        $record['full_name'],
                        $record['student_staff_id'],
                        $record['email'],
                        $record['phone'],
                        $record['role']
                    );

                    if (is_string($checked)) {

                        $error_msg = "An account changed after preview. Please upload and preview the file again.";

                        break;
                    }

                    $email_key = strtolower($checked['email']);
                    $id_key = strtolower($checked['student_staff_id']);

                    if (
                        isset($seen_emails[$email_key]) ||
                        isset($seen_ids[$id_key])
                    ) {

                        $error_msg = "Duplicate records were detected during final validation. Please preview the file again.";

                        break;
                    }

                    $seen_emails[$email_key] = true;
                    $seen_ids[$id_key] = true;

                    $valid_records[] = $checked;
                }


                if ($error_msg === '' && empty($valid_records)) {

                    $error_msg = "There are no valid records to import.";

                }


                if ($error_msg === '') {

                    $credentials = [];

                    try {

                        mysqli_begin_transaction($conn);

                        $insert_query = "
                            INSERT INTO users (
                                full_name,
                                student_staff_id,
                                email,
                                phone,
                                password,
                                role,
                                must_change_password,
                                account_status
                            )
                            VALUES (?, ?, ?, ?, ?, ?, 1, 'active')
                        ";

                        $stmt = mysqli_prepare(
                            $conn,
                            $insert_query
                        );

                        if (!$stmt) {
                            throw new Exception(
                                "Unable to prepare account insertion."
                            );
                        }


                        foreach ($valid_records as $record) {

                            $temporary_password = generateTemporaryPassword(
                                $record['full_name'],
                                $record['student_staff_id']
                            );

                            $hashed_password = password_hash(
                                $temporary_password,
                                PASSWORD_DEFAULT
                            );

                            if ($hashed_password === false) {
                                throw new Exception(
                                    "Unable to secure a temporary password."
                                );
                            }

                            mysqli_stmt_bind_param(
                                $stmt,
                                "ssssss",
                                $record['full_name'],
                                $record['student_staff_id'],
                                $record['email'],
                                $record['phone'],
                                $hashed_password,
                                $record['role']
                            );

                            if (!mysqli_stmt_execute($stmt)) {
                                throw new Exception(
                                    "Unable to create account: " .
                                    mysqli_stmt_error($stmt)
                                );
                            }

                            // Keep plaintext only for the download.
                            $credentials[] = [
                                'full_name' => $record['full_name'],
                                'student_staff_id' => $record['student_staff_id'],
                                'email' => $record['email'],
                                'role' => $record['role'],
                                'temporary_password' => $temporary_password
                            ];
                        }

                        mysqli_stmt_close($stmt);

                        mysqli_commit($conn);

                        // Store credentials temporarily in the session.
                        $_SESSION['import_credentials'] = $credentials;

                        // Remove preview after successful import.
                        unset($_SESSION['import_preview']);

                        $success_msg =
                            count($credentials) .
                            " accounts were imported successfully.";

                        $preview = [];

                    } catch (Throwable $e) {

                        mysqli_rollback($conn);

                        error_log(
                            "User import error: " . $e->getMessage()
                        );

                        unset($_SESSION['import_credentials']);

                        $error_msg =
                            "Import failed. No accounts were saved. Please check the server error log.";

                    }

                }

            }


        // ==========================================
        // ACTION 2: UPLOAD AND PREVIEW
        // ==========================================

        } elseif ($action === 'preview') {

            $selected_account_type = $_POST['account_type'] ?? '';

            if (!in_array(
                $selected_account_type,
                ['student', 'staff', 'both'],
                true
            )) {

                $error_msg = "Please select a valid account type.";

            } elseif (
                !isset($_FILES['import_file']) ||
                $_FILES['import_file']['error'] !== UPLOAD_ERR_OK
            ) {

                $error_msg = "Please select a valid file to upload.";

            } elseif (
                $_FILES['import_file']['size'] > 5 * 1024 * 1024
            ) {

                $error_msg = "File size must not exceed 5 MB.";

            } else {

                $file_name = $_FILES['import_file']['name'];

                $extension = strtolower(
                    pathinfo($file_name, PATHINFO_EXTENSION)
                );

                if (!in_array($extension, ['xlsx', 'csv'], true)) {

                    $error_msg =
                        "Only Excel (.xlsx) and CSV files are allowed.";

                } elseif (
                    $extension === 'csv' &&
                    $selected_account_type === 'both'
                ) {

                    $error_msg =
                        "CSV files support only one account type. Use Excel to import both.";

                } else {

                    try {

                        $rows = [];


                        // ----------------------------------
                        // EXCEL PROCESSING
                        // ----------------------------------

                        if ($extension === 'xlsx') {

                            $reader = IOFactory::createReader('Xlsx');

                            $reader->setReadDataOnly(true);

                            $spreadsheet = $reader->load(
                                $_FILES['import_file']['tmp_name']
                            );

                            if ($selected_account_type === 'student') {

                                $sheets_to_process = ['Students'];

                            } elseif ($selected_account_type === 'staff') {

                                $sheets_to_process = ['Staff'];

                            } else {

                                $sheets_to_process = [
                                    'Students',
                                    'Staff'
                                ];

                            }


                            foreach ($sheets_to_process as $sheet_name) {

                                $sheet = $spreadsheet->getSheetByName(
                                    $sheet_name
                                );

                                if (!$sheet) {
                                    throw new Exception(
                                        "Missing worksheet: " . $sheet_name
                                    );
                                }

                                $expected_headers = [
                                    'A' => 'Full Name',
                                    'B' => $sheet_name === 'Students'
                                        ? 'Index Number'
                                        : 'Staff ID',
                                    'C' => 'Email',
                                    'D' => 'Phone'
                                ];

                                foreach (
                                    $expected_headers as $column => $header
                                ) {

                                    $actual = getImportCellValue(
                                        $sheet,
                                        $column,
                                        1
                                    );

                                    if (
                                        strcasecmp($actual, $header) !== 0
                                    ) {
                                        throw new Exception(
                                            "Incorrect heading in " .
                                            $sheet_name .
                                            " worksheet."
                                        );
                                    }
                                }

                                $last_row = $sheet->getHighestDataRow();

                                if ($last_row > 2001) {
                                    throw new Exception(
                                        "Maximum import size is 2,000 records per workbook."
                                    );
                                }

                                for ($r = 2; $r <= $last_row; $r++) {

                                    $full_name = getImportCellValue(
                                        $sheet, 'A', $r
                                    );

                                    $identifier = getImportCellValue(
                                        $sheet, 'B', $r
                                    );

                                    $email = getImportCellValue(
                                        $sheet, 'C', $r
                                    );

                                    $phone = getImportCellValue(
                                        $sheet, 'D', $r
                                    );

                                    if (
                                        $full_name === '' &&
                                        $identifier === '' &&
                                        $email === '' &&
                                        $phone === ''
                                    ) {
                                        continue;
                                    }

                                    $rows[] = [
                                        'full_name' => $full_name,
                                        'identifier' => $identifier,
                                        'email' => $email,
                                        'phone' => $phone,
                                        'role' => $sheet_name === 'Students'
                                            ? 'student'
                                            : 'staff'
                                    ];
                                }
                            }

                            $spreadsheet->disconnectWorksheets();

                            unset($spreadsheet);


                        // ----------------------------------
                        // CSV PROCESSING
                        // ----------------------------------

                        } else {

                            $role = $selected_account_type;

                            $handle = fopen(
                                $_FILES['import_file']['tmp_name'],
                                'r'
                            );

                            if (!$handle) {
                                throw new Exception(
                                    "Unable to read CSV file."
                                );
                            }

                            $headers = fgetcsv($handle);

                            if ($headers === false) {
                                fclose($handle);

                                throw new Exception(
                                    "The CSV file is empty."
                                );
                            }

                            $headers[0] = preg_replace(
                                '/^\xEF\xBB\xBF/',
                                '',
                                $headers[0]
                            );

                            $expected = [
                                'Full Name',
                                $role === 'student'
                                    ? 'Index Number'
                                    : 'Staff ID',
                                'Email',
                                'Phone'
                            ];

                            if ($headers !== $expected) {
                                fclose($handle);

                                throw new Exception(
                                    "Incorrect CSV headings. Please check the template."
                                );
                            }

                            $line = 1;

                            while (
                                ($data = fgetcsv(
                                    $handle,
                                    10000,
                                    ','
                                )) !== false
                            ) {

                                $line++;

                                if ($line > 2001) {
                                    fclose($handle);

                                    throw new Exception(
                                        "Maximum import size is 2,000 records."
                                    );
                                }

                                $data = array_pad($data, 4, '');

                                if (
                                    trim($data[0]) === '' &&
                                    trim($data[1]) === '' &&
                                    trim($data[2]) === '' &&
                                    trim($data[3]) === ''
                                ) {
                                    continue;
                                }

                                $rows[] = [
                                    'full_name' => trim($data[0]),
                                    'identifier' => trim($data[1]),
                                    'email' => trim($data[2]),
                                    'phone' => trim($data[3]),
                                    'role' => $role
                                ];
                            }

                            fclose($handle);
                        }


                        if (count($rows) > 2000) {
                            throw new Exception(
                                "Maximum import size is 2,000 records."
                            );
                        }


                        // Build preview.
                        $preview = validateImportRows(
                            $conn,
                            $rows
                        );

                        $_SESSION['import_preview'] = $preview;

                        // Clear old credentials when a new preview is made.
                        unset($_SESSION['import_credentials']);

                    } catch (Throwable $e) {

                        error_log(
                            "Import preview error: " . $e->getMessage()
                        );

                        $error_msg =
                            "Unable to process file: " .
                            $e->getMessage();

                        $preview = [];

                        unset($_SESSION['import_preview']);
                    }
                }
            }

        } else {

            $error_msg = "Invalid request action.";

        }
    }
}


// --------------------------------------------------
// DISPLAY COUNTS
// --------------------------------------------------

if (
    empty($preview) &&
    isset($_SESSION['import_preview']) &&
    is_array($_SESSION['import_preview'])
) {
    $preview = $_SESSION['import_preview'];
}

$valid_count = count(array_filter(
    $preview,
    fn($item) => !empty($item['valid'])
));

$invalid_count = count($preview) - $valid_count;

?>


<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Import Users</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>


<body>

<div class="container" style="max-width:1100px;margin:40px auto;">

    <h2>Import Students and Staff</h2>

    <p>
        Upload an Excel workbook or CSV file to preview
        and import student and staff records.
    </p>

    <p>
        <a href="users.php">← Back to Manage Users</a>
    </p>


    <?php if ($error_msg !== ''): ?>

        <div class="alert alert-danger">
            <?php echo htmlspecialchars(
                $error_msg,
                ENT_QUOTES,
                'UTF-8'
            ); ?>
        </div>

    <?php endif; ?>


    <?php if ($success_msg !== ''): ?>

        <div class="alert alert-success">
            <?php echo htmlspecialchars(
                $success_msg,
                ENT_QUOTES,
                'UTF-8'
            ); ?>
        </div>

    <?php endif; ?>


    <!-- UPLOAD FORM -->

    <form method="POST" enctype="multipart/form-data">

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars(
                $_SESSION['import_csrf'],
                ENT_QUOTES,
                'UTF-8'
            ); ?>"
        >

        <input type="hidden" name="action" value="preview">


        <div class="form-group">

            <label>Select Account Type</label>

            <select name="account_type" required>

                <option value="">Select account type</option>

                <option
                    value="student"
                    <?php echo $selected_account_type === 'student'
                        ? 'selected'
                        : ''; ?>
                >
                    Students Only
                </option>

                <option
                    value="staff"
                    <?php echo $selected_account_type === 'staff'
                        ? 'selected'
                        : ''; ?>
                >
                    Staff Only
                </option>

                <option
                    value="both"
                    <?php echo $selected_account_type === 'both'
                        ? 'selected'
                        : ''; ?>
                >
                    Both Students and Staff (Excel only)
                </option>

            </select>

        </div>


        <div class="form-group">

            <label>Select Excel or CSV File</label>

            <input
                type="file"
                name="import_file"
                accept=".xlsx,.csv"
                required
            >

            <small>Maximum file size: 5 MB.</small>

        </div>


        <button type="submit" class="btn btn-primary">
            Upload and Preview
        </button>

    </form>


    <!-- PREVIEW TABLE -->

    <?php if (!empty($preview)): ?>

        <hr>

        <h3>Import Preview</h3>

        <p>
            Total records: <?php echo count($preview); ?><br>

            Valid records:
            <span style="color:green;">
                <?php echo $valid_count; ?>
            </span>
            <br>

            Invalid records:
            <span style="color:red;">
                <?php echo $invalid_count; ?>
            </span>
        </p>


        <div style="overflow-x:auto;">

            <table class="table table-bordered">

                <thead>

                    <tr>
                        <th>No.</th>
                        <th>Full Name</th>
                        <th>ID Number</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($preview as $item): ?>

                        <tr>

                            <td>
                                <?php echo (int)$item['number']; ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars(
                                    $item['name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars(
                                    $item['identifier'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars(
                                    $item['email'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars(
                                    $item['role'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>
                            </td>

                            <td>

                                <?php if ($item['valid']): ?>

                                    <span style="color:green;">
                                        Valid
                                    </span>

                                <?php else: ?>

                                    <span style="color:red;">
                                        <?php echo htmlspecialchars(
                                            $item['reason'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ); ?>
                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>


        <p>
            Only valid records will be imported.
        </p>


        <?php if ($valid_count > 0): ?>

            <!-- IMPORT BUTTON FORM -->

            <form
                method="POST"
                onsubmit="return confirm('Are you sure you want to import <?php echo $valid_count; ?> accounts?');"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars(
                        $_SESSION['import_csrf'],
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="import"
                >

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Import <?php echo $valid_count; ?> Valid Records
                </button>

            </form>

        <?php else: ?>

            <p style="color:red;">
                There are no valid records available to import.
            </p>

        <?php endif; ?>

    <?php endif; ?>


    <p>
        <small>
            Imported accounts will require users to change
            their temporary passwords when they first log in.
        </small>
    </p>


    <!-- DOWNLOAD CREDENTIALS -->

    <?php if (!empty($_SESSION['import_credentials'])): ?>

        <hr>

        <h3>Account Import Completed</h3>

        <p>
            Your accounts have been created successfully.
            Download the temporary login credentials now.
        </p>

        <form
            method="POST"
            action="download_import_credentials.php"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars(
                    $_SESSION['import_csrf'],
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <button
                type="submit"
                class="btn btn-primary"
            >
                Download Account Credentials
            </button>

        </form>

        <p style="color:#b45309;">
            Important: This credentials download is available only once.
            Save the downloaded file securely.
        </p>

    <?php endif; ?>


</div>

</body>
</html>
