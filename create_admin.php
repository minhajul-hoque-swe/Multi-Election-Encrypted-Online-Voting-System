<?php
require_once __DIR__ . '/backend/config.php';
require_once __DIR__ . '/backend/auth/Auth.php';

$db = Database::getInstance()->getConnection();

$username = 'admin';
$password = ADMIN_PASS;
$email = 'admin@votingsystem.bd';

// Generate hash password
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

try {
    $stmt = $db->prepare("INSERT INTO admins (full_name, username, email, password_hash, role, is_active) VALUES (?, ?, ?, ?, 'super_admin', 1)");
    $stmt->execute(['System Admin', $username, $email, $hash]);
    echo "Admin created successfully! You can now login with: <br>User: $username <br>Password: the ADMIN_PASS value from backend/secrets.php";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>