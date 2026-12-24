<?php

// API endpoint for voter voting history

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

try {
    // Get voting history - get elections where voter has voted
    $stmt = $db->prepare('
        SELECT DISTINCT
            e.id,
            e.title,
            e.election_type,
            e.status,
            MAX(v.cast_at) as voted_at
        FROM elections e
        INNER JOIN votes v ON e.id = v.election_id
        INNER JOIN voters vo ON 1=1
        WHERE vo.id = ? AND v.voter_token IS NOT NULL
        GROUP BY e.id
        ORDER BY voted_at DESC
    ');
    $stmt->execute([$voterId]);
    $history = $stmt->fetchAll();

    $formattedHistory = [];
    foreach ($history as $record) {
        $formattedHistory[] = [
            'election_id' => (int) $record['id'],
            'election_title' => htmlspecialchars($record['title']),
            'election_type' => htmlspecialchars($record['election_type']),
            'status' => htmlspecialchars($record['status']),
            'voted_at' => $record['voted_at']
        ];
    }

    echo json_encode([
        'success' => true,
        'history' => $formattedHistory
    ]);

} catch (Exception $e) {
    error_log('[Voter Voting History API] Error: ' . $e->getMessage());
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'Server error']));
}
