<?php
// ============================================================
// Admin Election Management API
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth/Auth.php';

header('Content-Type: application/json');
Auth::requireAdminLogin();

class ElectionAdmin
{
    private PDO $db;
    private Auth $auth;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->auth = new Auth();
        $this->ensureVoterSchema();
    }


    private function ensureVoterSchema(): void
    {
        $hasRejected = $this->db->query("SHOW COLUMNS FROM voters LIKE 'is_rejected'")->fetch();
        $hasSuspiciousFlag = $this->db->query("SHOW COLUMNS FROM voters LIKE 'suspicious_flags'")->fetch();
        $hasBanned = $this->db->query("SHOW COLUMNS FROM voters LIKE 'is_banned'")->fetch();
        $hasEmailVerified = $this->db->query("SHOW COLUMNS FROM voters LIKE 'email_verified'")->fetch();

        if (!$hasRejected) {
            $this->db->exec("ALTER TABLE voters ADD COLUMN is_rejected TINYINT(1) NOT NULL DEFAULT 0");
        }
        if (!$hasSuspiciousFlag) {
            $this->db->exec("ALTER TABLE voters ADD COLUMN suspicious_flags INT NOT NULL DEFAULT 0");
        }
        if (!$hasBanned) {
            $this->db->exec("ALTER TABLE voters ADD COLUMN is_banned TINYINT(1) NOT NULL DEFAULT 0");
        }
        if (!$hasEmailVerified) {
            $this->db->exec("ALTER TABLE voters ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Set to 1 when voter completes OTP verification'");
        }
    }

    // ---- Dashboard stats ----
    public function getDashboardStats(): array
    {
        return [
            'total_elections' => (int) $this->db->query("SELECT COUNT(*) FROM elections")->fetchColumn(),
            'active_elections' => (int) $this->db->query("SELECT COUNT(*) FROM elections WHERE start_datetime <= NOW() AND end_datetime >= NOW()")->fetchColumn(),
            'total_voters' => (int) $this->db->query("SELECT COUNT(*) FROM voters WHERE is_active = 1 AND is_banned = 0")->fetchColumn(),
            'voted_count' => (int) $this->db->query("SELECT COUNT(DISTINCT voter_token) FROM votes")->fetchColumn(),
            'verified_count' => (int) $this->db->query("SELECT COUNT(*) FROM voters WHERE is_verified = 1 AND is_active = 1 AND is_banned = 0")->fetchColumn(),
            'unverified_count' => (int) $this->db->query("SELECT COUNT(*) FROM voters WHERE is_verified = 0 AND is_rejected = 0 AND is_active = 1 AND is_banned = 0")->fetchColumn(),
            'rejected_count' => (int) $this->db->query("SELECT COUNT(*) FROM voters WHERE is_rejected = 1 AND is_active = 1 AND is_banned = 0")->fetchColumn(),
            'live_voter_count' => (int) $this->db->query("SELECT COUNT(*) FROM voters WHERE is_active = 1 AND is_rejected = 0 AND is_banned = 0")->fetchColumn(),
            'unverified_old' => (int) $this->db->query("SELECT COUNT(*) FROM voters WHERE is_verified = 0 AND is_banned = 0 AND created_at <= DATE_SUB(NOW(), INTERVAL 12 HOUR)")->fetchColumn(),
            'recent_logs' => $this->db->query("SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 10")->fetchAll(),
        ];
    }

    // ---- All elections ----
    public function getAllElections(): array
    {
        return $this->db->query("
            SELECT e.*, a.full_name AS created_by_name,
                   COUNT(c.id) AS candidate_count
            FROM   elections e
            LEFT JOIN admins a ON a.id = e.created_by
            LEFT JOIN candidates c ON c.election_id = e.id
            GROUP  BY e.id
            ORDER  BY e.created_at DESC
        ")->fetchAll();
    }

    // ---- Create election ----
    public function createElection(array $d): array
    {
        if (empty($d['title']) || empty($d['start_datetime']) || empty($d['end_datetime'])) {
            return ['success' => false, 'message' => 'Title, start and end date are required.'];
        }
        if (strtotime($d['end_datetime']) <= strtotime($d['start_datetime'])) {
            return ['success' => false, 'message' => 'End date must be after start date.'];
        }
        $stmt = $this->db->prepare("
            INSERT INTO elections (title, description, election_type, start_datetime, end_datetime, created_by)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            htmlspecialchars(trim($d['title'])),
            trim($d['description'] ?? ''),
            $d['election_type'] ?? 'general',
            $d['start_datetime'],
            $d['end_datetime'],
            $_SESSION['admin_id'],
        ]);
        $id = (int) $this->db->lastInsertId();
        $this->auth->logEvent('election_created', 'admin', $_SESSION['admin_id'], null, $id, "Election '{$d['title']}' created");
        return ['success' => true, 'election_id' => $id, 'message' => 'Election created.'];
    }

    // ---- Add candidate ----
    public function addCandidate(array $d): array
    {
        if (empty($d['election_id']) || empty($d['full_name'])) {
            return ['success' => false, 'message' => 'election_id and full_name are required.'];
        }
        $stmt = $this->db->prepare("
            INSERT INTO candidates (election_id, full_name, party, symbol, bio, position)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            (int) $d['election_id'],
            htmlspecialchars(trim($d['full_name'])),
            htmlspecialchars(trim($d['party'] ?? '')),
            htmlspecialchars(trim($d['symbol'] ?? '')),
            trim($d['bio'] ?? ''),
            (int) ($d['position'] ?? 0),
        ]);
        return ['success' => true, 'candidate_id' => (int) $this->db->lastInsertId()];
    }

    // ---- Update election status ----
    public function updateStatus(int $id, string $status): array
    {
        $allowed = ['draft', 'active', 'paused', 'closed'];
        if (!in_array($status, $allowed, true)) {
            return ['success' => false, 'message' => 'Invalid status.'];
        }

        if ($status === 'paused' && Auth::getRole() !== 'super_admin') {
            return ['success' => false, 'message' => 'Only super admins can pause elections.'];
        }

        $this->db->prepare("UPDATE elections SET status=? WHERE id=?")->execute([$status, $id]);
        $this->auth->logEvent('election_status_changed', 'admin', $_SESSION['admin_id'], null, $id, "Status → $status");
        return ['success' => true, 'message' => "Status updated to '$status'."];
    }

    // ---- Publish results ----
    public function publishResults(int $id): array
    {
        $stmt = $this->db->prepare("SELECT status FROM elections WHERE id=?");
        $stmt->execute([$id]);
        $e = $stmt->fetch();
        if (!$e || $e['status'] !== 'closed') {
            return ['success' => false, 'message' => 'Election must be closed before publishing results.'];
        }
        $this->db->prepare("UPDATE elections SET is_result_published=1 WHERE id=?")->execute([$id]);
        $this->auth->logEvent('results_published', 'admin', $_SESSION['admin_id'], null, $id, 'Results published');
        return ['success' => true, 'message' => 'Results published.'];
    }

    // ---- Voters list ----
    public function getVoters(): array
    {
        return $this->db->query("
            SELECT 
    v.id,
    v.full_name,
    v.voter_id,
    v.email,
    v.is_verified,
    v.email_verified,  -- ✅ ADD THIS
    v.is_rejected,
    v.is_banned,
    v.is_active,
    v.suspicious_flags,

                CASE 
                    WHEN EXISTS (
                        SELECT 1 
                        FROM votes vt 
                        WHERE vt.voter_token LIKE CONCAT(v.id, '%')
                    )
                    THEN 1 ELSE 0 
                END AS has_voted,

                v.created_at,
                TIMESTAMPDIFF(HOUR, v.created_at, NOW()) AS hours_registered

            FROM voters v
            ORDER BY v.created_at DESC
            LIMIT 200
        ")->fetchAll();
    }

    public function approveVoter(int $id): array
    {
        // Only super_admin, election_admin, and election_manager can approve voters
        $role = $_SESSION['admin_role'] ?? '';
        if (!in_array($role, ['super_admin', 'election_admin', 'election_manager'], true)) {
            return ['success' => false, 'message' => 'You do not have permission to approve voters.'];
        }

        $stmt = $this->db->prepare('SELECT full_name, email, is_active, email_verified FROM voters WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $v = $stmt->fetch();
        if (!$v || !$v['is_active']) {
            return ['success' => false, 'message' => 'Voter not found or inactive.'];
        }

        if (empty($v['email_verified'])) {
            return ['success' => false, 'message' => 'This voter has not completed OTP email verification. They must verify their email first.'];
        }
        $this->db->prepare('UPDATE voters 
        SET is_verified = 1, 
        is_rejected = 0,
        is_admin_approved = 1
        WHERE id = ?')->execute([$id]);
        $this->auth->logEvent(
            'voter_approved',
            'admin',
            $_SESSION['admin_id'],
            null,
            $id,
            "Voter '{$v['full_name']}' approved"
        );
        return ['success' => true, 'message' => 'Voter approved.'];
    }

    public function rejectVoter(int $id): array
    {
        $stmt = $this->db->prepare('SELECT full_name, email, is_active FROM voters WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $v = $stmt->fetch();
        if (!$v || !$v['is_active']) {
            return ['success' => false, 'message' => 'Voter not found or inactive.'];
        }
        $this->db->prepare('UPDATE voters SET is_verified = 0, is_rejected = 1 WHERE id = ?')->execute([$id]);
        $this->auth->logEvent(
            'voter_rejected',
            'admin',
            $_SESSION['admin_id'],
            null,
            $id,
            "Voter '{$v['full_name']}' rejected"
        );
        return ['success' => true, 'message' => 'Voter rejected.'];
    }

    public function flagVoter(int $id): array
    {
        $stmt = $this->db->prepare('SELECT full_name, email, is_active FROM voters WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $v = $stmt->fetch();
        if (!$v || !$v['is_active']) {
            return ['success' => false, 'message' => 'Voter not found or inactive.'];
        }
        $this->db->prepare('UPDATE voters SET suspicious_flags = suspicious_flags + 1 WHERE id = ?')->execute([$id]);
        $this->auth->logEvent(
            'voter_flagged',
            'admin',
            $_SESSION['admin_id'],
            null,
            $id,
            "Voter '{$v['full_name']}' flagged suspicious"
        );
        return ['success' => true, 'message' => 'Voter flagged as suspicious.'];
    }

    public function banVoter(int $id): array
    {
        $stmt = $this->db->prepare('SELECT full_name, email, is_active FROM voters WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $v = $stmt->fetch();
        if (!$v || !$v['is_active']) {
            return ['success' => false, 'message' => 'Voter not found or inactive.'];
        }
        $this->db->prepare('UPDATE voters SET is_banned = 1 WHERE id = ?')->execute([$id]);
        $this->auth->logEvent(
            'voter_banned',
            'admin',
            $_SESSION['admin_id'],
            null,
            $id,
            "Voter '{$v['full_name']}' banned"
        );
        return ['success' => true, 'message' => 'Voter banned.'];
    }

    public function unbanVoter(int $id): array
    {
        $stmt = $this->db->prepare('SELECT full_name, email, is_active FROM voters WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $v = $stmt->fetch();
        if (!$v || !$v['is_active']) {
            return ['success' => false, 'message' => 'Voter not found or inactive.'];
        }
        $this->db->prepare('UPDATE voters SET is_banned = 0 WHERE id = ?')->execute([$id]);
        $this->auth->logEvent(
            'voter_unbanned',
            'admin',
            $_SESSION['admin_id'],
            null,
            $id,
            "Voter '{$v['full_name']}' unbanned"
        );
        return ['success' => true, 'message' => 'Voter unbanned.'];
    }

    // ---- Remove unverified voters older than 12 hours ----
    // Accessible to: super_admin, election_admin, election_manager, observer
    public function removeUnverifiedVoters(): array
    {
        // Preview count first
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM voters
            WHERE  is_verified = 0
            AND    created_at <= DATE_SUB(NOW(), INTERVAL 12 HOUR)
        ");
        $stmt->execute();
        $count = (int) $stmt->fetchColumn();

        if ($count === 0) {
            return ['success' => true, 'removed' => 0, 'message' => 'No unverified voters found older than 12 hours.'];
        }

        $this->db->prepare("
            DELETE FROM voters
            WHERE  is_verified = 0
            AND    created_at <= DATE_SUB(NOW(), INTERVAL 12 HOUR)
        ")->execute();

        $this->auth->logEvent(
            'unverified_voters_removed',
            'admin',
            $_SESSION['admin_id'],
            null,
            null,
            "Removed $count unverified voter(s) registered over 12 hours ago"
        );

        return ['success' => true, 'removed' => $count, 'message' => "Removed $count unverified voter(s) registered over 12 hours ago."];
    }

    // ---- Audit logs ----
    public function getAuditLogs(): array
    {
        return $this->db->query("SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 100")->fetchAll();
    }
}

try {
    $s = new ElectionAdmin();
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $_GET['action'] ?? $input['action'] ?? '';

    switch ($action) {
        case 'dashboard_stats':
            echo json_encode($s->getDashboardStats());
            break;
        case 'get_elections':
            echo json_encode($s->getAllElections());
            break;
        case 'create_election':
            echo json_encode($s->createElection($input));
            break;
        case 'add_candidate':
            echo json_encode($s->addCandidate($input));
            break;
        case 'update_status':
            echo json_encode($s->updateStatus((int) ($input['election_id'] ?? 0), $input['status'] ?? ''));
            break;
        case 'publish_results':
            echo json_encode($s->publishResults((int) ($input['election_id'] ?? 0)));
            break;
        case 'get_voters':
            echo json_encode($s->getVoters());
            break;
        case 'approve_voter':
            echo json_encode($s->approveVoter((int) ($input['voter_id'] ?? 0)));
            break;
        case 'reject_voter':
            echo json_encode($s->rejectVoter((int) ($input['voter_id'] ?? 0)));
            break;
        case 'flag_voter':
            echo json_encode($s->flagVoter((int) ($input['voter_id'] ?? 0)));
            break;
        case 'ban_voter':
            echo json_encode($s->banVoter((int) ($input['voter_id'] ?? 0)));
            break;
        case 'unban_voter':
            echo json_encode($s->unbanVoter((int) ($input['voter_id'] ?? 0)));
            break;
        case 'remove_unverified':
            echo json_encode($s->removeUnverifiedVoters());
            break;
        case 'get_audit_logs':
            echo json_encode($s->getAuditLogs());
            break;
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Admin API error',
        'error' => $e->getMessage(),
    ]);
}