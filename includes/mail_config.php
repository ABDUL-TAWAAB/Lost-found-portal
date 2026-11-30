
<?php
// Mailjet SMTP Configuration

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

// SMTP credentials
define('SMTP_HOST', 'in-v3.mailjet.com');
define('SMTP_PORT', 587);

// Replace these placeholders on your computer.
// Never share your actual keys publicly.
define('SMTP_USERNAME', '');
define('SMTP_PASSWORD', '');

// Sender details
define('MAIL_FROM_EMAIL', 'lostandfoundportal2027@gmail.com');
define('MAIL_FROM_NAME', 'School Lost & Found Portal');

function sendOTPEmail($recipientEmail, $recipientName, $otp)
{
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;

        $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
        $mail->addAddress($recipientEmail, $recipientName);

        $mail->isHTML(true);
        $mail->Subject = 'Your School Lost & Found Portal Login Code';

        $mail->Body = '
            <div style="font-family: Arial, sans-serif; padding: 20px;">
                <h2>School Lost & Found Portal</h2>
                <p>Hello ' . htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8') . ',</p>
                <p>Your login verification code is:</p>
                <h1 style="letter-spacing: 8px;">' .
                    htmlspecialchars($otp, ENT_QUOTES, 'UTF-8') .
                '</h1>
                <p>This code expires in 5 minutes.</p>
                <p>If you did not request this code, you can ignore this email.</p>
            </div>
        ';

        $mail->AltBody = "Your login verification code is: $otp. It expires in 5 minutes.";

        $mail->send();

        return true;

    } catch (Exception $e) {
        error_log('OTP email sending failed: ' . $mail->ErrorInfo);
        return false;
    }
}
