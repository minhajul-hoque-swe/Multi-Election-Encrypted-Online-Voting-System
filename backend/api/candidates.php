<?php
// ============================================================
// Candidates API — with email + passcode for portal 2FA
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth/Auth.php';

header('Content-Type: application/json');
Auth::requireAdminLogin();

class CandidateService
{
    private PDO $db;
    private Auth $auth;
    private string $role;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->auth = new Auth();
        $this->role = $_SESSION['admin_role'];
    }

    private function canManage(): bool
    {
        return in_array($this->role, ['super_admin', 'election_admin', 'election_manager'], true);
    }
    private function canDelete(): bool
    {
        return in_array($this->role, ['super_admin', 'election_admin'], true);
    }

    // ---- List ----
    public function list(int $electionId): array
    {
        $stmt = $this->db->prepare('
            SELECT id, full_name, party, symbol, bio, photo_path, position,
                   is_active, created_at,
                   CASE WHEN email IS NOT NULL THEN 1 ELSE 0 END AS has_portal_access
            FROM   candidates
            WHERE  election_id = ?
            ORDER  BY position ASC, id ASC
        ');
        $stmt->execute([$electionId]);
        return ['success' => true, 'candidates' => $stmt->fetchAll()];
    }

    // ---- Get single ----
    public function get(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM candidates WHERE id=?');
        $stmt->execute([$id]);
        $c = $stmt->fetch();
        if (!$c)
            return ['success' => false, 'message' => 'Candidate not found.'];
        unset($c['passcode']); // never expose passcode
        return ['success' => true, 'candidate' => $c];
    }

    // ---- Add ----
    public function add(array $d): array
    {
        if (!$this->canManage())
            return ['success' => false, 'message' => 'Permission denied.'];

        $name = trim($d['full_name'] ?? '');
        $email = strtolower(trim($d['email'] ?? ''));
        $passcode = trim($d['passcode'] ?? '');

        if (empty($d['election_id']) || empty($name)) {
            return ['success' => false, 'message' => 'election_id and full_name are required.'];
        }
        if (empty($email)) {
            return ['success' => false, 'message' => 'Email address is required for candidate portal access.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid email address.'];
        }
        if (empty($passcode)) {
            return ['success' => false, 'message' => 'Passcode is required for candidate portal access.'];
        }

        // Verify election exists + not active
        $stmt = $this->db->prepare('SELECT id, status FROM elections WHERE id=?');
        $stmt->execute([(int) $d['election_id']]);
        $election = $stmt->fetch();
        if (!$election)
            return ['success' => false, 'message' => 'Election not found.'];
        if ($election['status'] === 'active') {
            return ['success' => false, 'message' => 'Cannot add candidates to an already active election.'];
        }

        // Check duplicate email across candidates
        $stmt = $this->db->prepare('SELECT id FROM candidates WHERE email=? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'This email is already assigned to another candidate.'];
        }

        // Check duplicate passcode
        $stmt = $this->db->prepare('SELECT id FROM candidates WHERE passcode=? LIMIT 1');
        $stmt->execute([$passcode]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'This passcode is already in use. Choose a unique one.'];
        }

        $stmt = $this->db->prepare('
            INSERT INTO candidates (election_id, full_name, party, symbol, bio, email, passcode, position)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            (int) $d['election_id'],
            htmlspecialchars($name),
            htmlspecialchars(trim($d['party'] ?? '')),
            htmlspecialchars(trim($d['symbol'] ?? '')),
            trim($d['bio'] ?? ''),
            $email,
            $passcode,
            (int) ($d['position'] ?? 0),
        ]);
        $newId = (int) $this->db->lastInsertId();

        $this->auth->logEvent(
            'candidate_added',
            'admin',
            $_SESSION['admin_id'],
            null,
            (int) $d['election_id'],
            "Candidate '$name' added"
        );

        return ['success' => true, 'candidate_id' => $newId, 'message' => 'Candidate added successfully.'];
    }

    // ---- Update ----
    public function update(int $id, array $d): array
    {
        if (!$this->canManage())
            return ['success' => false, 'message' => 'Permission denied.'];

        $stmt = $this->db->prepare('SELECT * FROM candidates WHERE id=?');
        $stmt->execute([$id]);
        $existing = $stmt->fetch();
        if (!$existing)
            return ['success' => false, 'message' => 'Candidate not found.'];

        // Email uniqueness check if changing
        if (!empty($d['email'])) {
            $newEmail = strtolower(trim($d['email']));
            if ($newEmail !== $existing['email']) {
                $stmt = $this->db->prepare('SELECT id FROM candidates WHERE email=? AND id!=? LIMIT 1');
                $stmt->execute([$newEmail, $id]);
                if ($stmt->fetch())
                    return ['success' => false, 'message' => 'Email already used by another candidate.'];
            }
        }

        $stmt = $this->db->prepare('
            UPDATE candidates
            SET    full_name = ?, party = ?, symbol = ?, bio = ?,
                   position = ?, is_active = ?,
                   email    = ?,
                   passcode = COALESCE(NULLIF(?, \'\'), passcode)
            WHERE  id = ?
        ');
        $stmt->execute([
            htmlspecialchars(trim($d['full_name'] ?? $existing['full_name'])),
            htmlspecialchars(trim($d['party'] ?? $existing['party'])),
            htmlspecialchars(trim($d['symbol'] ?? $existing['symbol'])),
            trim($d['bio'] ?? $existing['bio']),
            (int) ($d['position'] ?? $existing['position']),
            isset($d['is_active']) ? (int) $d['is_active'] : $existing['is_active'],
            !empty($d['email']) ? strtolower(trim($d['email'])) : $existing['email'],
            $d['passcode'] ?? '',
            $id,
        ]);

        $this->auth->logEvent(
            'candidate_updated',
            'admin',
            $_SESSION['admin_id'],
            null,
            $existing['election_id'],
            "Candidate ID $id updated"
        );

        return ['success' => true, 'message' => 'Candidate updated.'];
    }

    // ---- Delete ----
    public function delete(int $id): array
    {
        if (!$this->canDelete())
            return ['success' => false, 'message' => 'Only admins can delete candidates.'];

        $stmt = $this->db->prepare('SELECT election_id, full_name FROM candidates WHERE id=?');
        $stmt->execute([$id]);
        $c = $stmt->fetch();
        if (!$c)
            return ['success' => false, 'message' => 'Candidate not found.'];

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM vote_tallies WHERE candidate_id=?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() > 0) {
            $this->db->prepare('UPDATE candidates SET is_active=0 WHERE id=?')->execute([$id]);
            $msg = 'Candidate deactivated (votes exist — hard delete blocked).';
        } else {
            $this->db->prepare('DELETE FROM candidates WHERE id=?')->execute([$id]);
            $msg = 'Candidate deleted successfully.';
        }

        $this->auth->logEvent(
            'candidate_deleted',
            'admin',
            $_SESSION['admin_id'],
            null,
            $c['election_id'],
            "Candidate '{$c['full_name']}' removed"
        );

        return ['success' => true, 'message' => $msg];
    }
}

// ---- Router ----
$s = new CandidateService();
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $_GET['action'] ?? $input['action'] ?? '';

switch ($method . ':' . $action) {
    case 'GET:list':
        echo json_encode($s->list((int) ($_GET['election_id'] ?? 0)));
        break;
    case 'GET:get':
        echo json_encode($s->get((int) ($_GET['id'] ?? 0)));
        break;
    case 'POST:add':
        echo json_encode($s->add($input));
        break;
    case 'POST:update':
        echo json_encode($s->update((int) ($input['id'] ?? 0), $input));
        break;
    case 'POST:delete':
        echo json_encode($s->delete((int) ($input['id'] ?? 0)));
        break;
    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}