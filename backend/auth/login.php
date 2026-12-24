<?php

// Login API Endpoint
// POST body (JSON)

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/Auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $input['action'] ?? '';
$auth = new Auth();

switch ($action) {
    case 'voter':
        echo json_encode($auth->loginVoter(
            $input['email'] ?? '',
            $input['password'] ?? ''
        ));
        break;

    case 'admin':
        echo json_encode($auth->loginAdmin(
            $input['username'] ?? '',
            $input['password'] ?? ''
        ));
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}