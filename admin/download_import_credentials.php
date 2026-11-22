
<?php

require_once '../includes/auth.php';
require_once '../includes/db.php';

check_admin();


// --------------------------------------------------
// VERIFY REQUEST
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}


// --------------------------------------------------
// VERIFY CSRF TOKEN
// --------------------------------------------------

$submitted_token = $_POST['csrf_token'] ?? '';

if (
    !is_string($submitted_token) ||
    empty($_SESSION['import_csrf']) ||
    !hash_equals(
        $_SESSION['import_csrf'],
        $submitted_token
    )
) {
    http_response_code(403);
    exit('Invalid request.');
}


// --------------------------------------------------
// CHECK AVAILABLE CREDENTIALS
// --------------------------------------------------

if (
    empty($_SESSION['import_credentials']) ||
    !is_array($_SESSION['import_credentials'])
) {
    exit('No credentials are available for download.');
}


$credentials = $_SESSION['import_credentials'];


// --------------------------------------------------
// PREVENT REPEATED DOWNLOADS
// --------------------------------------------------

// Remove credentials from the session before sending
// the response, so another request cannot download them.

unset($_SESSION['import_credentials']);


// --------------------------------------------------
// SEND CSV DOWNLOAD
// --------------------------------------------------

$filename = 'account_credentials_' . date('Y-m-d_H-i-s') . '.csv';

header('Content-Type: text/csv; charset=UTF-8');

header(
    'Content-Disposition: attachment; filename="' .
    $filename .
    '"'
);

header('Pragma: no-cache');

header('Expires: 0');


// Open output stream.
$output = fopen('php://output', 'w');

if (!$output) {
    exit('Unable to generate credentials file.');
}


// Add UTF-8 BOM for Excel compatibility.
fwrite($output, "\xEF\xBB\xBF");


// CSV headings.
fputcsv($output, [
    'Full Name',
    'Student/Staff ID',
    'Email',
    'Role',
    'Temporary Password'
]);


// Prevent spreadsheet formula injection in text fields.
function safeCsvValue($value) {

    $value = (string)$value;

    if (
        preg_match('/^[\s]*[=+\-@]/', $value)
    ) {
        return "'" . $value;
    }

    return $value;
}


// Write credentials.
foreach ($credentials as $item) {

    fputcsv($output, [
        safeCsvValue($item['full_name']),
        safeCsvValue($item['student_staff_id']),
        safeCsvValue($item['email']),
        safeCsvValue($item['role']),
        safeCsvValue($item['temporary_password'])
    ]);

}


fclose($output);

exit;

?>
