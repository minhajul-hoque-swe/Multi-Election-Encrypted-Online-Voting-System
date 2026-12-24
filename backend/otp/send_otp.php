<?php
session_start();
require_once __DIR__ . '/../config.php';

// ✅ Include PHPMailer manually
require_once __DIR__ . '/../../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../../PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../../PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!isset($_SESSION['voter_id'])) {
    http_response_code(401);
    exit('unauthorized');
}

$db = Database::getInstance()->getConnection();
$voter_id = $_SESSION['voter_id'];

// Get voter info
$stmt = $db->prepare("SELECT email, full_name FROM voters WHERE id = ?");
$stmt->execute([$voter_id]);
$voter = $stmt->fetch();

if (!$voter)
    exit('not_found');

// 🔐 Generate OTP
$otp = random_int(100000, 999999);
$expiry = date("Y-m-d H:i:s", strtotime("+2 minutes"));

// Save OTP
$stmt = $db->prepare("
    UPDATE voters 
    SET otp_code=?, otp_expires_at=?, otp_attempts=0 
    WHERE id=?
");
$stmt->execute([$otp, $expiry, $voter_id]);

// 📧 Send Email
$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $mail->Username = MAIL_USER;
    $mail->Password = MAIL_PASS;
    $mail->SMTPSecure = 'tls';
    $mail->Port = 587;

    $mail->setFrom(MAIL_USER, 'Secure Voting System');
    $mail->addAddress($voter['email'], $voter['full_name']);

    $mail->isHTML(true);
    $mail->Subject = 'Secure Voting - Your OTP Code';

    $mail->Body = "
        <div style='font-family:Arial; background:#f5f5f5; padding:20px;'>
            <div style='background:white; padding:30px; border-radius:8px; max-width:500px; margin:0 auto;'>
                <h2 style='color:#667eea; margin-bottom:20px;'>Secure Voting System</h2>
                <p>Hello <b>{$voter['full_name']}</b>,</p>
                <p>Your OTP is:</p>
                <div style='background:#f0f9ff; border-left:4px solid #667eea; padding:20px; margin:20px 0; border-radius:4px;'>
                    <h1 style='letter-spacing:10px; color:#667eea; margin:0; text-align:center;'>$otp</h1>
                </div>
                <p style='color:#666; font-size:14px;'>This OTP will expire in <b>2 minutes</b>.</p>
                <hr style='border:none; border-top:1px solid #ddd; margin:20px 0;'>
                <p style='color:#999; font-size:12px; margin:0;'>Secure Voting System | Do not reply to this email</p>
            </div>
        </div>
    ";

    $mail->send();

    echo "sent";

} catch (Exception $e) {
    echo "mail_error: " . $mail->ErrorInfo;
}