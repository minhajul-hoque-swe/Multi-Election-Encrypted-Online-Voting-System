<?php
// ============================================================
// candidate_portal.php — Candidate Portal API
// Auth: email + passcode → OTP via Gmail → session
// ============================================================
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE)
    session_start();

// PHPMailer
require_once __DIR__ . '/../../PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../../PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../../PHPMailer/src/Exception.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$db = Database::getInstance()->getConnection();
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? ($_POST['action'] ?? '');

// ── Helper: send OTP email ────────────────────────────────────────────────
function sendCandidateOtp(string $toEmail, string $toName, string $otp): bool
{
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
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = 'Candidate Portal — Your Login OTP';
        $mail->Body = "
            <div style='font-family:Arial;background:#f5f5f5;padding:20px;'>
            <div style='background:white;padding:30px;border-radius:8px;max-width:500px;margin:0 auto;'>
                <h2 style='color:#0f2744;'>🎖️ Candidate Portal Login</h2>
                <p>Hello <b>{$toName}</b>,</p>
                <p>Your one-time login code:</p>
                <div style='background:#eff8ff;border-left:4px solid #1e5fa8;padding:20px;margin:20px 0;border-radius:4px;text-align:center;'>
                    <h1 style='letter-spacing:10px;color:#0f2744;margin:0;'>{$otp}</h1>
                </div>
                <p style='color:#666;font-size:14px;'>Expires in <b>2 minutes</b>. Do not share this code.</p>
                <hr style='border:none;border-top:1px solid #ddd;margin:20px 0;'>
                <p style='color:#999;font-size:12px;'>Secure Voting System | Do not reply</p>
            </div></div>
        ";
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('[CandidateOTP] Mail error: ' . $mail->ErrorInfo);
        return false;
    }
}

// ── Public: posts for index page ─────────────────────────────────────────
if ($action === 'public_posts') {
    $stmt = $db->query('
        SELECT cp.id, cp.content, cp.image_path, cp.created_at,
               c.full_name, c.party, c.profile_picture,
               e.title AS election_title
        FROM   candidate_posts cp
        JOIN   candidates c ON c.id = cp.candidate_id
        JOIN   elections  e ON e.id = c.election_id
        WHERE  c.is_active = 1
        ORDER  BY cp.created_at DESC
        LIMIT  20
    ');
    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

// ── Step 1: verify email + passcode, send OTP ────────────────────────────
if ($action === 'login' && $method === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $passcode = trim($_POST['passcode'] ?? '');

    if (!$email || !$passcode) {
        echo json_encode(['success' => false, 'message' => 'Email and passcode required.']);
        exit;
    }

    $stmt = $db->prepare('
        SELECT id, full_name, email, passcode, is_active
        FROM candidates
        WHERE email = ? AND passcode = ? AND is_active = 1
        LIMIT 1
    ');
    $stmt->execute([$email, $passcode]);
    $candidate = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$candidate) {
        echo json_encode(['success' => false, 'message' => 'Invalid email or passcode.']);
        exit;
    }

    // Generate OTP
    $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expiry = date('Y-m-d H:i:s', strtotime('+2 minutes'));

    $db->prepare('UPDATE candidates SET portal_otp=?, portal_otp_expires_at=?, portal_otp_attempts=0 WHERE id=?')
        ->execute([$otp, $expiry, $candidate['id']]);

    // Store partial auth in session (not fully logged in yet)
    $_SESSION['candidate_pending_id'] = $candidate['id'];
    $_SESSION['candidate_pending_name'] = $candidate['full_name'];
    $_SESSION['candidate_pending_time'] = time();

    $sent = sendCandidateOtp($candidate['email'], $candidate['full_name'], $otp);

    if (!$sent) {
        echo json_encode(['success' => false, 'message' => 'Failed to send OTP. Check mail config.']);
        exit;
    }

    echo json_encode(['success' => true, 'message' => 'OTP sent to your registered email.']);
    exit;
}

// ── Step 2: verify OTP → complete login ──────────────────────────────────
if ($action === 'verify_otp' && $method === 'POST') {
    $otp = trim($_POST['otp'] ?? '');

    if (empty($_SESSION['candidate_pending_id'])) {
        echo json_encode(['success' => false, 'message' => 'Session expired. Start over.']);
        exit;
    }
    // Pending session timeout: 10 minutes
    if (time() - ($_SESSION['candidate_pending_time'] ?? 0) > 600) {
        unset($_SESSION['candidate_pending_id'], $_SESSION['candidate_pending_name'], $_SESSION['candidate_pending_time']);
        echo json_encode(['success' => false, 'message' => 'Session expired. Start over.']);
        exit;
    }

    $id = (int) $_SESSION['candidate_pending_id'];

    $stmt = $db->prepare('SELECT portal_otp, portal_otp_expires_at, portal_otp_attempts FROM candidates WHERE id=? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['success' => false, 'message' => 'Candidate not found.']);
        exit;
    }

    if (strtotime($row['portal_otp_expires_at']) < time()) {
        echo json_encode(['success' => false, 'message' => 'OTP expired. Request a new one.']);
        exit;
    }

    if ($otp !== $row['portal_otp']) {
        $attempts = $row['portal_otp_attempts'] + 1;
        $db->prepare('UPDATE candidates SET portal_otp_attempts=? WHERE id=?')->execute([$attempts, $id]);
        if ($attempts >= 5) {
            // Clear OTP
            $db->prepare('UPDATE candidates SET portal_otp=NULL, portal_otp_expires_at=NULL WHERE id=?')->execute([$id]);
            echo json_encode(['success' => false, 'message' => 'Too many attempts. Request a new OTP.']);
            exit;
        }
        echo json_encode(['success' => false, 'message' => "Invalid OTP. " . (5 - $attempts) . " attempt(s) left."]);
        exit;
    }

    // OTP valid — complete login, clear OTP
    $db->prepare('UPDATE candidates SET portal_otp=NULL, portal_otp_expires_at=NULL, portal_otp_attempts=0 WHERE id=?')
        ->execute([$id]);

    $_SESSION['candidate_id'] = $id;
    $_SESSION['candidate_name'] = $_SESSION['candidate_pending_name'];
    unset($_SESSION['candidate_pending_id'], $_SESSION['candidate_pending_name'], $_SESSION['candidate_pending_time']);

    echo json_encode(['success' => true, 'message' => 'Login successful.']);
    exit;
}

// ── Resend OTP ────────────────────────────────────────────────────────────
if ($action === 'resend_otp' && $method === 'POST') {
    if (empty($_SESSION['candidate_pending_id'])) {
        echo json_encode(['success' => false, 'message' => 'No pending login. Start over.']);
        exit;
    }
    $id = (int) $_SESSION['candidate_pending_id'];
    $stmt = $db->prepare('SELECT full_name, email FROM candidates WHERE id=? AND is_active=1 LIMIT 1');
    $stmt->execute([$id]);
    $c = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$c) {
        echo json_encode(['success' => false, 'message' => 'Candidate not found.']);
        exit;
    }

    $otp = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expiry = date('Y-m-d H:i:s', strtotime('+2 minutes'));
    $db->prepare('UPDATE candidates SET portal_otp=?, portal_otp_expires_at=?, portal_otp_attempts=0 WHERE id=?')
        ->execute([$otp, $expiry, $id]);

    $_SESSION['candidate_pending_time'] = time();

    $sent = sendCandidateOtp($c['email'], $c['full_name'], $otp);
    echo json_encode(['success' => $sent, 'message' => $sent ? 'New OTP sent.' : 'Failed to send OTP.']);
    exit;
}

// ── Require full candidate session for everything below ───────────────────
if (empty($_SESSION['candidate_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized. Please login.']);
    exit;
}
$candidateId = (int) $_SESSION['candidate_id'];

// ── Get own profile + posts ───────────────────────────────────────────────
if ($action === 'me' && $method === 'GET') {
    $stmt = $db->prepare('SELECT id, full_name, party, symbol, bio, profile_picture FROM candidates WHERE id=?');
    $stmt->execute([$candidateId]);
    $me = $stmt->fetch(PDO::FETCH_ASSOC);

    $stmt = $db->prepare('SELECT id, content, image_path, created_at FROM candidate_posts WHERE candidate_id=? ORDER BY created_at DESC');
    $stmt->execute([$candidateId]);
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['success' => true, 'candidate' => $me, 'posts' => $posts]);
    exit;
}

// ── Create post ───────────────────────────────────────────────────────────
if ($action === 'create_post' && $method === 'POST') {
    $content = trim($_POST['content'] ?? '');
    if (!$content) {
        echo json_encode(['success' => false, 'message' => 'Post content required.']);
        exit;
    }

    $imagePath = null;
    if (!empty($_FILES['image']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowed)) {
            echo json_encode(['success' => false, 'message' => 'Invalid image type.']);
            exit;
        }
        $dir = __DIR__ . '/../../public/uploads/posts/';
        if (!is_dir($dir))
            mkdir($dir, 0755, true);
        $filename = 'post_' . $candidateId . '_' . time() . '.' . $ext;
        if (!move_uploaded_file($_FILES['image']['tmp_name'], $dir . $filename)) {
            echo json_encode(['success' => false, 'message' => 'Unable to save post image.']);
            exit;
        }
        $imagePath = 'public/uploads/posts/' . $filename;
    }

    $stmt = $db->prepare('INSERT INTO candidate_posts (candidate_id, content, image_path) VALUES (?, ?, ?)');
    $stmt->execute([$candidateId, $content, $imagePath]);
    echo json_encode(['success' => true, 'message' => 'Post published!']);
    exit;
}

// ── Upload profile picture ────────────────────────────────────────────────
if ($action === 'upload_profile' && $method === 'POST') {
    if (empty($_FILES['photo']['tmp_name'])) {
        echo json_encode(['success' => false, 'message' => 'No file uploaded.']);
        exit;
    }
    $ext = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    if (!in_array($ext, $allowed)) {
        echo json_encode(['success' => false, 'message' => 'Invalid image type.']);
        exit;
    }
    $dir = __DIR__ . '/../../public/uploads/candidates/';
    if (!is_dir($dir))
        mkdir($dir, 0755, true);
    $filename = 'candidate_' . $candidateId . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $filename)) {
        echo json_encode(['success' => false, 'message' => 'Unable to save profile image.']);
        exit;
    }
    $path = 'public/uploads/candidates/' . $filename;
    $db->prepare('UPDATE candidates SET profile_picture=? WHERE id=?')->execute([$path, $candidateId]);
    echo json_encode(['success' => true, 'path' => $path]);
    exit;
}

// ── Logout ────────────────────────────────────────────────────────────────
if ($action === 'logout') {
    unset($_SESSION['candidate_id'], $_SESSION['candidate_name']);
    echo json_encode(['success' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown action.']);