<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/Auth.php';

// Headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');          // Allow requests from any origin (optional)
header('Access-Control-Allow-Methods: POST');     // Only POST allowed
header('Access-Control-Allow-Headers: Content-Type');

// Ensure POST request
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); // Method Not Allowed
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Read JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON or empty request.']);
    exit;
}

// Call Auth class
$auth = new Auth();
$result = $auth->registerVoter($input);

// Return JSON
echo json_encode($result);