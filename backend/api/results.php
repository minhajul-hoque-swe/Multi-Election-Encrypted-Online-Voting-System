<?php
// ============================================================
// Results API — Published election results
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth/Auth.php';

header('Content-Type: application/json');
Auth::requireVoterLogin();

$db = Database::getInstance()->getConnection();
$action = $_GET['action'] ?? '';

// ---- List all published elections ----
if ($action === 'published_elections') {
    $rows = $db->query("
        SELECT id, title, election_type, end_datetime
        FROM   elections
        WHERE  is_result_published = 1
        ORDER  BY end_datetime DESC
    ")->fetchAll();
    echo json_encode($rows);

    // ---- Full result breakdown for one election ----
} elseif ($action === 'election_result') {
    $id = (int) ($_GET['election_id'] ?? 0);

    // Fetch election header
    $stmt = $db->prepare("
        SELECT title, election_type, end_datetime, votes_cast AS total_votes
        FROM   elections
        WHERE  id = ? AND is_result_published = 1
    ");
    $stmt->execute([$id]);
    $election = $stmt->fetch();

    if (!$election) {
        echo json_encode(['success' => false, 'message' => 'Results not available.']);
        exit;
    }

    // Fetch candidates with vote tallies  (vote_tallies table, NOT votes table)
    $stmt = $db->prepare("
        SELECT c.id, c.full_name, c.party, c.symbol,
               COALESCE(t.vote_count, 0) AS vote_count
        FROM   candidates c
        LEFT JOIN vote_tallies t
               ON t.candidate_id = c.id AND t.election_id = ?
        WHERE  c.election_id = ? AND c.is_active = 1
        ORDER  BY vote_count DESC
    ");
    $stmt->execute([$id, $id]);
    $candidates = $stmt->fetchAll();

    echo json_encode([
        'success' => true,
        'election' => $election,
        'candidates' => $candidates,
    ]);

} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}