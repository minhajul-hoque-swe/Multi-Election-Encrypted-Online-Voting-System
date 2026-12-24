<?php

// API endpoint for admin profile management

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../auth/Auth.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Check if admin is logged in
if (empty($_SESSION['admin_id'])) {
    http_response_code(401);
    die(json_encode(['success' => false, 'message' => 'Unauthorized - No session found']));
}

$db = Database::getInstance()->getConnection();
$adminId = $_SESSION['admin_id'];
$action = $_GET['action'] ?? $_POST['action'] ?? 'get';

try {
    if ($action === 'get') {
        // Get admin profile
        $stmt = $db->prepare('
            SELECT id, full_name, username, email, role, is_active, last_login, created_at
            FROM admins
            WHERE id = ?
            LIMIT 1
        ');
        $stmt->execute([$adminId]);
        $profile = $stmt->fetch();

        if (!$profile) {
            http_response_code(404);
            die(json_encode(['success' => false, 'message' => 'Admin not found']));
        }

        echo json_encode([
            'success' => true,
            'profile' => [
                'id' => (int) $profile['id'],
                'full_name' => htmlspecialchars($profile['full_name']),
                'username' => htmlspecialchars($profile['username']),
                'email' => htmlspecialchars($profile['email']),
                'role' => htmlspecialchars($profile['role']),
                'is_active' => (bool) $profile['is_active'],
                'last_login' => $profile['last_login'],
                'created_at' => $profile['created_at']
            ]
        ]);

    } elseif ($action === 'update') {
        // Update admin profile
        $fullName = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));

        // Validation
        if (empty($fullName)) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'Full name is required']));
        }

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'Valid email is required']));
        }

        // Check for duplicate email (excluding current admin)
        $stmt = $db->prepare('SELECT id FROM admins WHERE email = ? AND id != ? LIMIT 1');
        $stmt->execute([$email, $adminId]);
        if ($stmt->fetch()) {
            http_response_code(400);
            die(json_encode(['success' => false, 'message' => 'Email already in use']));
        }

        // Update profile
        $stmt = $db->prepare('
            UPDATE admins
            SET full_name = ?, email = ?
            WHERE id = ?
        ');
        $result = $stmt->execute([
            htmlspecialchars($fullName),
            $email,
            $adminId
        ]);

        if ($result) {
            // Update session
            $_SESSION['admin_name'] = htmlspecialchars($fullName);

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
        $stmt = $db->prepare('SELECT password_hash FROM admins WHERE id = ? LIMIT 1');
        $stmt->execute([$adminId]);
        $admin = $stmt->fetch();

        if (!$admin) {
            http_response_code(404);
            die(json_encode(['success' => false, 'message' => 'Admin not found']));
        }

        // Verify current password
        if (!password_verify($currentPassword, $admin['password_hash'])) {
            http_response_code(401);
            die(json_encode(['success' => false, 'message' => 'Current password is incorrect']));
        }

        // Hash new password
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        // Update password
        $stmt = $db->prepare('UPDATE admins SET password_hash = ? WHERE id = ?');
        $result = $stmt->execute([$newHash, $adminId]);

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
    error_log('[Admin Profile API] Error: ' . $e->getMessage());
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'Server error']));
}
