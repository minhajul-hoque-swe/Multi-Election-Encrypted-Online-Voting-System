<?php

// Auth Class — Registration, Login, Session, Audit Log

require_once __DIR__ . '/../config.php';

class Auth
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
    }

    // VOTER REGISTRATION

    public function registerVoter(array $data): array
    {
        $required = ['full_name', 'voter_id', 'email', 'password', 'national_id'];
        foreach ($required as $field) {
            if (empty(trim($data[$field] ?? ''))) {
                return ['success' => false, 'message' => "Field '$field' is required."];
            }
        }

        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid email address.'];
        }

        if (strlen($data['password']) < 8) {
            return ['success' => false, 'message' => 'Password must be at least 8 characters.'];
        }

        // Check duplicates
        $stmt = $this->db->prepare(
            'SELECT id FROM voters WHERE email = ? OR voter_id = ? OR national_id = ? LIMIT 1'
        );
        $stmt->execute([$data['email'], $data['voter_id'], $data['national_id']]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'Email, Voter ID, or National ID is already registered.'];
        }

        $hash = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $this->db->prepare('
            INSERT INTO voters
                (full_name, voter_id, email, password_hash, national_id, phone, date_of_birth, address, is_verified)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)
        ');
        $stmt->execute([
            htmlspecialchars(trim($data['full_name'])),
            htmlspecialchars(trim($data['voter_id'])),
            strtolower(trim($data['email'])),
            $hash,
            htmlspecialchars(trim($data['national_id'])),
            trim($data['phone'] ?? ''),
            $data['date_of_birth'] ?? null,
            trim($data['address'] ?? ''),
        ]);

        $newId = (int) $this->db->lastInsertId();
        $this->logEvent('voter_registered', 'voter', $newId, $data['email'], null, 'New voter registered');

        return ['success' => true, 'message' => 'Registration successful! You can now log in.'];
    }


    // VOTER LOGIN

    public function loginVoter(string $email, string $password): array
    {
        $email = strtolower(trim($email));

        $stmt = $this->db->prepare('SELECT * FROM voters WHERE email = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$email]);
        $voter = $stmt->fetch();

        if (!$voter || !password_verify($password, $voter['password_hash'])) {
            $this->logEvent('login_failed', 'voter', null, $email, null, 'Invalid credentials');
            return ['success' => false, 'message' => 'Invalid email or password.'];
        }

        if (!empty($voter['is_banned'])) {
            $this->logEvent('login_failed', 'voter', $voter['id'], $email, null, 'Banned account login attempt');
            return ['success' => false, 'message' => 'Your account has been banned. Contact support.'];
        }

        // if (!$voter['is_verified']) {
        //return ['success' => false, 'message' => 'Your account is not yet verified. Contact admin.';}
        //}

        $this->startSession();
        $_SESSION['voter_id'] = $voter['id'];
        $_SESSION['voter_email'] = $voter['email'];
        $_SESSION['voter_name'] = $voter['full_name'];
        $_SESSION['logged_in'] = true;
        $_SESSION['login_time'] = time();

        $this->logEvent('voter_login', 'voter', $voter['id'], $email, null, 'Voter logged in');

        return [
            'success' => true,
            'redirect' => APP_URL . '/pages/voter/dashboard.php',
        ];
    }


    // ADMIN LOGIN

    public function loginAdmin(string $username, string $password): array
    {
        $username = trim($username);

        $stmt = $this->db->prepare('SELECT * FROM admins WHERE username = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if (!$admin || !password_verify($password, $admin['password_hash'])) {
            $this->logEvent('admin_login_failed', 'admin', null, $username, null, 'Invalid admin credentials');
            return ['success' => false, 'message' => 'Invalid username or password.'];
        }

        $this->startSession();
        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_name'] = $admin['full_name'];
        $_SESSION['admin_role'] = $admin['role'];
        $_SESSION['admin_login'] = true;
        $_SESSION['login_time'] = time();

        $this->db->prepare('UPDATE admins SET last_login = NOW() WHERE id = ?')->execute([$admin['id']]);
        $this->logEvent('admin_login', 'admin', $admin['id'], $admin['email'], null, 'Admin logged in');

        return [
            'success' => true,
            'redirect' => APP_URL . '/pages/admin/dashboard.php',
        ];
    }


    // SESSION GUARDS

    public static function requireVoterLogin(): void
    {
        if (session_status() === PHP_SESSION_NONE)
            session_start();
        if (empty($_SESSION['voter_id']) || empty($_SESSION['logged_in'])) {
            header('Location: ' . APP_URL . '/index.php?error=Please+login+first');
            exit;
        }
        if (time() - ($_SESSION['login_time'] ?? 0) > SESSION_LIFETIME) {
            self::logout();
        }
    }

    public static function requireAdminLogin(): void
    {
        if (session_status() === PHP_SESSION_NONE)
            session_start();
        if (empty($_SESSION['admin_id']) || empty($_SESSION['admin_login'])) {
            header('Location: ' . APP_URL . '/pages/admin/login.php?error=Please+login');
            exit;
        }
        if (time() - ($_SESSION['login_time'] ?? 0) > SESSION_LIFETIME) {
            self::logout();
        }
    }

    public static function logout(): void
    {
        if (session_status() === PHP_SESSION_NONE)
            session_start();
        $isAdmin = !empty($_SESSION['admin_login']);
        session_unset();
        session_destroy();
        header('Location: ' . APP_URL . ($isAdmin ? '/pages/admin/login.php' : '/index.php'));
        exit;
    }


    // AUDIT LOG

    public function logEvent(
        string $eventType,
        string $actorType,
        ?int $actorId,
        ?string $actorEmail,
        ?int $electionId,
        string $description,
        array $metadata = []
    ): void {
        try {
            $prev = $this->db->query('SELECT log_hash FROM audit_logs ORDER BY id DESC LIMIT 1')->fetch();
            $prevHash = $prev ? $prev['log_hash'] : str_repeat('0', 64);

            $raw = $eventType . $actorType . ($actorId ?? '') . ($actorEmail ?? '')
                . $description . microtime(true) . $prevHash;
            $logHash = hash('sha256', $raw);

            $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
            $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

            $stmt = $this->db->prepare('
                INSERT INTO audit_logs
                    (event_type, actor_type, actor_id, actor_email, election_id,
                     description, metadata, ip_address, user_agent, log_hash, previous_hash)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                $eventType,
                $actorType,
                $actorId,
                $actorEmail,
                $electionId,
                $description,
                $metadata ? json_encode($metadata) : null,
                $ip,
                substr($userAgent, 0, 500),
                $logHash,
                $prevHash,
            ]);
        } catch (PDOException $e) {
            error_log('[AuditLog] Failed: ' . $e->getMessage());
        }
    }



    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => SESSION_LIFETIME,
                'path' => '/',
                'secure' => false,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_start();
        }
    }




    public static function requireRole(array $allowedRoles): void
    {
        if (session_status() === PHP_SESSION_NONE)
            session_start();
        $role = $_SESSION['admin_role'] ?? '';
        if (!in_array($role, $allowedRoles, true)) {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Access denied. Insufficient role.']);
            exit;
        }
    }


    // GET CURRENT ADMIN ROLE

    public static function getRole(): string
    {
        if (session_status() === PHP_SESSION_NONE)
            session_start();
        return $_SESSION['admin_role'] ?? '';
    }
}