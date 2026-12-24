<?php

// Vote API — Cast vote, list elections, list candidates

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth/Auth.php';

header('Content-Type: application/json');
Auth::requireVoterLogin();

class VotingService
{
    private PDO $db;
    private Auth $auth;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->auth = new Auth();
    }

    //  Active elections list 
    public function getActiveElections(): array
    {
        $voterId = $_SESSION['voter_id'];

        $stmt = $this->db->prepare('
        SELECT e.id, e.title, e.description, e.election_type,
               e.start_datetime, e.end_datetime, e.votes_cast,
               COUNT(DISTINCT c.id) AS candidate_count,
               EXISTS (
                   SELECT 1
                   FROM votes v
                   WHERE v.election_id = e.id
                   AND v.voter_token = SHA2(CONCAT(?, e.id, ?), 256)
               ) AS has_voted
        FROM elections e
        LEFT JOIN candidates c ON c.election_id = e.id AND c.is_active = 1
        WHERE e.status = "active"
          AND e.end_datetime >= NOW()
        GROUP BY e.id
        ORDER BY e.start_datetime ASC
    ');

        $stmt->execute([$voterId, ENCRYPTION_KEY]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    //  Candidates for an election 
    public function getCandidates(int $electionId): array
    {
        $stmt = $this->db->prepare('
            SELECT id, full_name, party, symbol, bio, photo_path
            FROM   candidates
            WHERE  election_id = ? AND is_active = 1
            ORDER  BY position ASC, id ASC
        ');
        $stmt->execute([$electionId]);
        return $stmt->fetchAll();
    }

    //  Cast a vote 
    public function castVote(int $voterId, int $electionId, int $candidateId): array
    {
        // 0. Verify voter eligibility on the server (never trust the browser check alone)
        $stmt = $this->db->prepare('
            SELECT id FROM voters
            WHERE  id = ? AND is_active = 1
              AND  is_verified = 1 AND is_admin_approved = 1
              AND  is_banned = 0 AND is_rejected = 0
        ');
        $stmt->execute([$voterId]);
        if (!$stmt->fetch()) {
            $this->auth->logEvent(
                'ineligible_vote_attempt',
                'voter',
                $voterId,
                null,
                $electionId,
                'Vote blocked: voter not eligible'
            );
            http_response_code(403);
            return ['success' => false, 'message' => 'Your account is not approved to vote. Please verify your email or contact an admin.'];
        }

        // 1. Verify election is active
        $stmt = $this->db->prepare('
            SELECT id FROM elections
            WHERE  id = ? AND status = \'active\'
              AND  start_datetime <= NOW() AND end_datetime >= NOW()
        ');
        $stmt->execute([$electionId]);
        if (!$stmt->fetch()) {
            return ['success' => false, 'message' => 'This election is not currently active.'];
        }

        // 2. Check voter hasn't already voted in this election
        $deterministicToken = hash('sha256', $voterId . $electionId . ENCRYPTION_KEY);

        $stmt = $this->db->prepare('
    SELECT id FROM votes
    WHERE election_id = ? AND voter_token = ?
    LIMIT 1
');
        $stmt->execute([$electionId, $deterministicToken]);

        if ($stmt->fetch()) {
            $this->auth->logEvent(
                'duplicate_vote_attempt',
                'voter',
                $voterId,
                null,
                $electionId,
                'Duplicate vote blocked'
            );
            return ['success' => false, 'message' => 'You have already voted in this election.'];
        }

        // 3. Validate candidate belongs to election
        $stmt = $this->db->prepare('SELECT id FROM candidates WHERE id = ? AND election_id = ? AND is_active = 1');
        $stmt->execute([$candidateId, $electionId]);
        if (!$stmt->fetch()) {
            return ['success' => false, 'message' => 'Invalid candidate selection.'];
        }

        // 4. Encrypt vote (AES-256-CBC)
        $voteData = json_encode(['election_id' => $electionId, 'candidate_id' => $candidateId, 'ts' => time()]);
        $encryptedVote = $this->encryptVote($voteData);

        // 5. Anonymous voter token — one-way, cannot reverse to voter_id
        $voterToken = hash('sha256', $voterId . $electionId . ENCRYPTION_KEY);

        // 6. Integrity hash
        $voteHash = hash('sha256', $encryptedVote . $voterToken . microtime(true));

        // 7. Atomic transaction
        $this->db->beginTransaction();
        try {
            // Insert encrypted vote (voter identity NOT stored)
            $this->db->prepare('
                INSERT INTO votes (election_id, voter_token, encrypted_vote, vote_hash, ip_address)
                VALUES (?, ?, ?, ?, ?)
            ')->execute([
                        $electionId,
                        $voterToken,
                        $encryptedVote,
                        $voteHash,
                        $_SERVER['REMOTE_ADDR'] ?? null
                    ]);

            // Increment tally
            $this->db->prepare('
                INSERT INTO vote_tallies (election_id, candidate_id, vote_count)
                VALUES (?, ?, 1)
                ON DUPLICATE KEY UPDATE vote_count = vote_count + 1
            ')->execute([$electionId, $candidateId]);



            // Update election counter
            $this->db->prepare('UPDATE elections SET votes_cast = votes_cast + 1 WHERE id = ?')->execute([$electionId]);

            $this->db->commit();
        } catch (Exception $e) {
            $this->db->rollBack();
            error_log('[Vote] Transaction failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to record vote. Please try again.'];
        }

        $this->auth->logEvent('vote_cast', 'voter', $voterId, null, $electionId, 'Vote cast successfully');

        return [
            'success' => true,
            'message' => 'Your vote has been cast successfully!',
            'receipt' => substr($voteHash, 0, 16) . '...',
        ];
    }

    // Published results 
    public function getResults(int $electionId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM elections WHERE id = ? AND is_result_published = 1');
        $stmt->execute([$electionId]);
        $election = $stmt->fetch();
        if (!$election) {
            return ['success' => false, 'message' => 'Results are not yet published.'];
        }

        $stmt = $this->db->prepare('
            SELECT c.full_name, c.party, c.symbol,
                   COALESCE(t.vote_count, 0) AS vote_count
            FROM   candidates c
            LEFT JOIN vote_tallies t ON t.candidate_id = c.id AND t.election_id = ?
            WHERE  c.election_id = ? AND c.is_active = 1
            ORDER  BY vote_count DESC
        ');
        $stmt->execute([$electionId, $electionId]);
        $candidates = $stmt->fetchAll();
        $totalVotes = array_sum(array_column($candidates, 'vote_count'));

        return ['success' => true, 'election' => $election, 'candidates' => $candidates, 'total_votes' => $totalVotes];
    }

    private function encryptVote(string $data): string
    {
        $iv = random_bytes(16);
        $key = hash('sha256', ENCRYPTION_KEY, true);
        $encrypted = openssl_encrypt($data, 'AES-256-CBC', $key, 0, $iv);
        return base64_encode(bin2hex($iv) . '::' . $encrypted);
    }
}

//  Router 
$service = new VotingService();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $action = $_GET['action'] ?? '';
    switch ($action) {
        case 'elections':
            echo json_encode($service->getActiveElections());
            break;
        case 'candidates':
            echo json_encode($service->getCandidates((int) ($_GET['election_id'] ?? 0)));
            break;
        case 'results':
            echo json_encode($service->getResults((int) ($_GET['election_id'] ?? 0)));
            break;
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    }
} elseif ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $input['action'] ?? '';
    if ($action === 'cast_vote') {
        echo json_encode($service->castVote(
            (int) $_SESSION['voter_id'],
            (int) ($input['election_id'] ?? 0),
            (int) ($input['candidate_id'] ?? 0)
        ));
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
}