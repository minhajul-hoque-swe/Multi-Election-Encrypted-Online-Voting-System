<?php

// API endpoint for voter profile management

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Check if voter is logged in
if (empty($_SESSION['voter_id'])) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Unauthorized - No session found']));
}

$db = Database::getInstance()->getConnection();
$voterId = $_SESSION['voter_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? 'get';

try {
    if ($action === 'get') {
        // Get voter profile
        $stmt = $db->prepare('
            SELECT id, full_name, voter_id, email, national_id, phone, date_of_birth, address, is_verified, created_at
            FROM voters
            WHERE id = ? AND is_active = 1
            LIMIT 1
        ');
        $stmt->execute([$voterId]);
        $profile = $stmt->fetch();

        if (!$profile) {
            http_response_code(404);
            die(json_encode(['success' => false, 'message' => 'Voter not found']));
        }

        echo json_encode([
            'success' => true,
            'profile' => [
                'id' => (int) $profile['id'],
                'full_name' => htmlspecialchars($profile['full_name']),
                'voter_id' => htmlspecialchars($profile['voter_id']),
                'email' => htmlspecialchars($profile['email']),
                'national_id' => htmlspecialchars($profile['national_id']),
                'phone' => htmlspecialchars($profile['phone'] ?? ''),
                'date_of_birth' => $profile['date_of_birth'],
                'address' => htmlspecialchars($profile['address'] ?? ''),
                'is_verified' => (bool) $profile['is_verified'],
                'created_at' => $profile['created_at']
            ]
        ]);

    } elseif ($action === 'update') {
        // Update voter profile
        $fullName = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $nationalId = trim($_POST['national_id'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $dob = $_POST['date_of_birth'] ?? null;
        $address = trim($_POST['address'] ?? '');

        // Validation
        if (empty($fullName)) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'Full name is required']));
        }

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'Valid email is required']));
        }

        if (empty($nationalId)) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'National ID is required']));
        }

        // Check for duplicate email (excluding current voter)
        $stmt = $db->prepare('SELECT id FROM voters WHERE email = ? AND id != ? LIMIT 1');
        $stmt->execute([$email, $voterId]);
        if ($stmt->fetch()) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'Email already in use']));
        }

        // Check for duplicate national ID (excluding current voter)
        $stmt = $db->prepare('SELECT id FROM voters WHERE national_id = ? AND id != ? LIMIT 1');
        $stmt->execute([$nationalId, $voterId]);
        if ($stmt->fetch()) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'National ID already in use']));
        }

        // Update profile
        $stmt = $db->prepare('
            UPDATE voters
            SET full_name = ?, email = ?, national_id = ?, phone = ?, date_of_birth = ?, address = ?, updated_at = NOW()
            WHERE id = ?
        ');
        $result = $stmt->execute([
            htmlspecialchars($fullName),
            $email,
            htmlspecialchars($nationalId),
            htmlspecialchars($phone),
            $dob ?: null,
            htmlspecialchars($address),
            $voterId
        ]);

        if ($result) {
            // Update session
            $_SESSION['voter_name'] = htmlspecialchars($fullName);
            $_SESSION['voter_email'] = $email;

            echo json_encode(['success' => true, 'message' => 'Profile updated successfully']);
        } else {
            http_response_code(500);
            die(json_encode(['success' => false, 'message' => 'Error updating profile']));
        }

    } elseif ($action === 'change_password') {
        // Change password
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';

        if (empty($currentPassword) || empty($newPassword)) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'All fields are required']));
        }

        if (strlen($newPassword) < 8) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'Password must be at least 8 characters']));
        }

        // Get current password hash
        $stmt = $db->prepare('SELECT password_hash FROM voters WHERE id = ? LIMIT 1');
        $stmt->execute([$voterId]);
        $voter = $stmt->fetch();

        if (!$voter) {
            http_response_code(404);
            die(json_encode(['success' => false, 'message' => 'Voter not found']));
        }

        // Verify current password
        if (!password_verify($currentPassword, $voter['password_hash'])) {
            http_response_code(401);
            die(json_encode(['success' => false, 'message' => 'Current password is incorrect']));
        }

        // Hash new password
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        // Update password
        $stmt = $db->prepare('UPDATE voters SET password_hash = ?, updated_at = NOW() WHERE id = ?');
        $result = $stmt->execute([$newHash, $voterId]);

        if ($result) {
            echo json_encode(['success' => true, 'message' => 'Password changed successfully']);
        } else {
            http_response_code(500);
            die(json_encode(['success' => false, 'message' => 'Error changing password']));
        }

    } else {
        http_response_code(400);
        die(json_encode(['success' => false, 'message' => 'Invalid action']));
    }

} catch (Exception $e) {
    error_log('[Voter Profile API] Error: ' . $e->getMessage());
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'Server error']));
}
