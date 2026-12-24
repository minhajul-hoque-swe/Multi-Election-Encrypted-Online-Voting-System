<?php
session_start();
require_once __DIR__ . '/../config.php';

header('Content-Type: text/plain');

if (!isset($_SESSION['voter_id'])) {
    http_response_code(401);
    exit('unauthorized');
}

$db = Database::getInstance()->getConnection();
$voter_id = $_SESSION['voter_id'];
$otp = trim($_POST['otp'] ?? '');

// Fetch OTP data + suspicious flag count
$stmt = $db->prepare("SELECT otp_code, otp_expires_at, suspicious_flags FROM voters WHERE id = ?");
$stmt->execute([$voter_id]);
$data = $stmt->fetch();

if (!$data)
    exit("fail");

// Expired check
if (strtotime($data['otp_expires_at']) < time()) {
    exit("expired");
}

// OTP match
if ($otp === $data['otp_code']) {

    if ((int) $data['suspicious_flags'] === 0) {
        // ✅ Clean voter — auto-approve immediately on email verification
        $stmt = $db->prepare("
    UPDATE voters
    SET email_verified     = 1,
        is_verified        = 1,
        otp_code           = NULL,
        is_admin_approved  = 1,
        verification_status = 'approved'
    WHERE id = ?
");
        $stmt->execute([$voter_id]);
        echo "success";

    } else {
        $stmt = $db->prepare("
    UPDATE voters
    SET email_verified = 1,
        otp_code       = NULL
    WHERE id = ?
");
        $stmt->execute([$voter_id]);
        echo "flagged";
    }

} else {
    echo "invalid";
}