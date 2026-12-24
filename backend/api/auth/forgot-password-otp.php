<?php
header('Content-Type: application/json');
session_start();

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config.php';

// Include PHPMailer
require_once __DIR__ . '/../../../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../../../PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../../../PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$db = Database::getInstance()->getConnection();
$action = $_POST['action'] ?? '';

// Generate secure token
function generateToken()
{
    return bin2hex(random_bytes(32));
}

// Verify token
function verifyToken($token, $storedHash)
{
    return hash_equals($storedHash, hash('sha256', $token));
}

try {
    if ($action === 'send_otp') {
        $email = trim($_POST['email'] ?? '');

        if (empty($email)) {
            echo json_encode(['success' => false, 'message' => 'Email is required.']);
            exit;
        }

        // Find voter by email
        $stmt = $db->prepare("SELECT id, full_name, email FROM voters WHERE email = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$email]);
        $voter = $stmt->fetch();

        if (!$voter) {
            echo json_encode(['success' => false, 'message' => 'No account found with this email address.']);
            exit;
        }

        // Generate OTP
        $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiry = date("Y-m-d H:i:s", strtotime("+2 minutes"));
        $token = generateToken();
        $tokenHash = hash('sha256', $token);

        // Store OTP and token in database
        $stmt = $db->prepare("
        UPDATE voters 
        SET otp_code = ?, otp_expires_at = ?, otp_attempts = 0 
        WHERE id = ?
    ");
        $stmt->execute([$otp, $expiry, $voter['id']]);

        // Store token in session with hash for security
        $_SESSION['forgot_password_token_hash'] = $tokenHash;
        $_SESSION['forgot_password_email'] = $email;
        $_SESSION['forgot_password_token_time'] = time();

        // Send OTP via email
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
            $mail->Subject = 'Secure Voting - Password Reset OTP';

            $mail->Body = "
            <div style='font-family:Arial; background:#f5f5f5; padding:20px;'>
                <div style='background:white; padding:30px; border-radius:8px; max-width:500px; margin:0 auto;'>
                    <h2 style='color:#667eea; margin-bottom:20px;'>🔐 Password Reset Request</h2>
                    <p>Hello <b>{$voter['full_name']}</b>,</p>
                    <p>You requested to reset your password. Here's your OTP code:</p>
                    <div style='background:#f0f9ff; border-left:4px solid #667eea; padding:20px; margin:20px 0; border-radius:4px;'>
                        <h1 style='letter-spacing:10px; color:#667eea; margin:0; text-align:center;'>$otp</h1>
                    </div>
                    <p style='color:#666; font-size:14px;'>This OTP will expire in <b>2 minutes</b>.</p>
                    <p style='color:#666; font-size:14px; margin-top:20px;'>If you didn't request this, please ignore this email and your password will remain unchanged.</p>
                    <hr style='border:none; border-top:1px solid #ddd; margin:20px 0;'>
                    <p style='color:#999; font-size:12px; margin:0;'>Secure Voting System | Do not reply to this email</p>
                </div>
            </div>
        ";

            $mail->send();

            echo json_encode([
                'success' => true,
                'message' => 'OTP sent successfully.',
                'token' => $token
            ]);

        } catch (Exception $e) {
            echo json_encode([
                'success' => false,
                'message' => 'Failed to send OTP. Please try again later.'
            ]);
        }

    } elseif ($action === 'verify_otp') {
        $email = trim($_POST['email'] ?? '');
        $otp = trim($_POST['otp'] ?? '');
        $token = $_POST['token'] ?? '';

        if (empty($email) || empty($otp)) {
            echo json_encode(['success' => false, 'message' => 'Email and OTP are required.']);
            exit;
        }

        // Verify token from session
        if (
            empty($_SESSION['forgot_password_token_hash']) ||
            !verifyToken($token, $_SESSION['forgot_password_token_hash'])
        ) {
            echo json_encode(['success' => false, 'message' => 'Invalid or expired session. Please start over.']);
            exit;
        }

        // Check token expiry (15 minutes)
        if (
            empty($_SESSION['forgot_password_token_time']) ||
            (time() - $_SESSION['forgot_password_token_time']) > 900
        ) {
            echo json_encode(['success' => false, 'message' => 'Session expired. Please start over.']);
            exit;
        }

        // Verify email matches
        if ($_SESSION['forgot_password_email'] !== $email) {
            echo json_encode(['success' => false, 'message' => 'Email mismatch. Please start over.']);
            exit;
        }

        // Get voter and check OTP
        $stmt = $db->prepare("
        SELECT id, otp_code, otp_expires_at, otp_attempts 
        FROM voters 
        WHERE email = ? AND is_active = 1 
        LIMIT 1
    ");
        $stmt->execute([$email]);
        $voter = $stmt->fetch();

        if (!$voter) {
            echo json_encode(['success' => false, 'message' => 'Voter not found.']);
            exit;
        }

        // Check if OTP is expired
        if (empty($voter['otp_expires_at']) || strtotime($voter['otp_expires_at']) < time()) {
            echo json_encode(['success' => false, 'message' => 'OTP has expired. Request a new one.']);
            exit;
        }

        // Check if OTP matches
        if ($otp !== $voter['otp_code']) {
            $attempts = $voter['otp_attempts'] + 1;
            $stmt = $db->prepare("UPDATE voters SET otp_attempts = ? WHERE id = ?");
            $stmt->execute([$attempts, $voter['id']]);

            if ($attempts >= 5) {
                echo json_encode(['success' => false, 'message' => 'Too many failed attempts. Request a new OTP.']);
                exit;
            }

            echo json_encode(['success' => false, 'message' => 'Invalid OTP. Please try again.']);
            exit;
        }

        // OTP verified - set flag in session
        $_SESSION['forgot_password_verified'] = true;
        $_SESSION['forgot_password_voter_id'] = $voter['id'];

        // Generate new verification token for password reset step
        $newToken = generateToken();
        $_SESSION['forgot_password_reset_token_hash'] = hash('sha256', $newToken);

        echo json_encode([
            'success' => true,
            'message' => 'OTP verified successfully.',
            'token' => $newToken
        ]);

    } elseif ($action === 'reset_password') {
        $email = trim($_POST['email'] ?? '');
        $newPassword = trim($_POST['new_password'] ?? '');
        $token = $_POST['token'] ?? '';

        if (empty($email) || empty($newPassword)) {
            echo json_encode(['success' => false, 'message' => 'Email and password are required.']);
            exit;
        }

        // Verify OTP was verified in session
        if (empty($_SESSION['forgot_password_verified'])) {
            echo json_encode(['success' => false, 'message' => 'OTP verification required. Please start over.']);
            exit;
        }

        // Verify reset token
        if (
            empty($_SESSION['forgot_password_reset_token_hash']) ||
            !verifyToken($token, $_SESSION['forgot_password_reset_token_hash'])
        ) {
            echo json_encode(['success' => false, 'message' => 'Invalid session. Please start over.']);
            exit;
        }

        // Validate email matches
        if ($_SESSION['forgot_password_email'] !== $email) {
            echo json_encode(['success' => false, 'message' => 'Email mismatch. Please start over.']);
            exit;
        }

        // Validate password
        if (strlen($newPassword) < 8) {
            echo json_encode(['success' => false, 'message' => 'Password must be at least 8 characters long.']);
            exit;
        }

        $voterId = $_SESSION['forgot_password_voter_id'];

        // Hash new password
        $passwordHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        // Update password and clear OTP
        $stmt = $db->prepare("
        UPDATE voters 
        SET password_hash = ?, otp_code = NULL, otp_expires_at = NULL, otp_attempts = 0
        WHERE id = ? AND email = ?
    ");

        if (!$stmt->execute([$passwordHash, $voterId, $email])) {
            echo json_encode(['success' => false, 'message' => 'Failed to update password. Please try again.']);
            exit;
        }

        // Log the event (if Auth class exists)
        if (class_exists('Auth')) {
            $auth = new Auth();
            $auth->logEvent('password_reset', 'voter', $voterId, $email, null, 'Password reset via forgot password');
        }

        // Clear forgot password session data
        unset($_SESSION['forgot_password_token_hash']);
        unset($_SESSION['forgot_password_email']);
        unset($_SESSION['forgot_password_token_time']);
        unset($_SESSION['forgot_password_verified']);
        unset($_SESSION['forgot_password_voter_id']);
        unset($_SESSION['forgot_password_reset_token_hash']);

        echo json_encode([
            'success' => true,
            'message' => 'Password reset successfully. Redirecting to login...'
        ]);

    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action.']);
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
}
?>