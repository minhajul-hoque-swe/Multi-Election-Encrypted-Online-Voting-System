<?php
// ============================================================
// User Management API
//
// Role Capability Matrix (revised):
//   observer         → view pending voters, reject voter, flag suspicious
//                      CANNOT approve voters (only verified voters via OTP)
//                      cannot view audit logs, moderator activity, or manage elections
//   election_manager → view pending voters, flag suspicious, view audit logs,
//                      view moderator activity, submit reports to admin,
//                      monitor observers only
//   election_admin   → view pending voters, approve/reject voter, flag suspicious,
//                      view audit logs, view moderator activity, create elections,
//                      manage candidates, create admin accounts (manager/observer only)
//   super_admin      → full access; can manage all roles, emergency shutdown,
//                      archive audit logs, and all admin-level actions
// ============================================================
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../auth/Auth.php';

header('Content-Type: application/json');
Auth::requireAdminLogin();

class UserManagement
{
    private PDO $db;
    private Auth $auth;
    private string $role;
    private int $actorId;

    // Who can CREATE accounts and ASSIGN roles
    private const ASSIGNABLE_ROLES = [
        'super_admin' => ['election_admin', 'election_manager', 'observer'],
        'election_admin' => ['election_manager', 'observer'],
    ];

    // Who can TOGGLE active/inactive status (and by extension "remove")
    private const TOGGLEABLE_ROLES = [
        'super_admin' => ['election_admin', 'election_manager', 'observer'],
        'election_admin' => ['election_manager', 'observer'],
        'election_manager' => ['observer'],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance()->getConnection();
        $this->auth = new Auth();
        $this->role = $_SESSION['admin_role'];
        $this->actorId = (int) $_SESSION['admin_id'];
    }

    // ---- Guard: minimum access = election_manager (for toggle-only) ----
    private function guard(): ?array
    {
        $allowed = ['super_admin', 'election_admin', 'election_manager'];
        if (!in_array($this->role, $allowed, true)) {
            return ['success' => false, 'message' => 'Permission denied. Observers cannot manage users.'];
        }
        return null;
    }

    // ---- Guard: need ASSIGNABLE_ROLES entry (election_admin or super_admin) ----
    private function guardManage(): ?array
    {
        if (!isset(self::ASSIGNABLE_ROLES[$this->role])) {
            return ['success' => false, 'message' => 'Permission denied. Insufficient role to create or assign accounts.'];
        }
        return null;
    }

    // ---- List admins ----
    // election_manager sees only observers; election_admin+ sees all
    public function listAdmins(): array
    {
        if ($err = $this->guard())
            return $err;

        if ($this->role === 'election_manager') {
            // Election manager only monitors observers
            $stmt = $this->db->query("
                SELECT id, full_name, username, email, role, is_active, last_login, created_at
                FROM   admins
                WHERE  role = 'observer'
                ORDER  BY created_at DESC
            ");
        } else {
            $stmt = $this->db->query("
                SELECT id, full_name, username, email, role, is_active, last_login, created_at
                FROM   admins
                ORDER  BY created_at DESC
            ");
        }
        return ['success' => true, 'admins' => $stmt->fetchAll()];
    }

    // ---- Create a new admin ----
    public function createAdmin(array $d): array
    {
        if ($err = $this->guardManage())
            return $err;

        $required = ['full_name', 'username', 'email', 'password', 'role'];
        foreach ($required as $f) {
            if (empty(trim($d[$f] ?? ''))) {
                return ['success' => false, 'message' => "Field '$f' is required."];
            }
        }

        if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid email address.'];
        }
        if (strlen($d['password']) < 8) {
            return ['success' => false, 'message' => 'Password must be at least 8 characters.'];
        }

        $allowedRoles = self::ASSIGNABLE_ROLES[$this->role] ?? [];
        if (!in_array($d['role'], $allowedRoles, true)) {
            return ['success' => false, 'message' => "You cannot create a '{$d['role']}' account."];
        }

        $stmt = $this->db->prepare('SELECT id FROM admins WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([trim($d['username']), trim($d['email'])]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'Username or email already exists.'];
        }

        $hash = password_hash($d['password'], PASSWORD_BCRYPT, ['cost' => 12]);
        $stmt = $this->db->prepare('
            INSERT INTO admins (full_name, username, email, password_hash, role)
            VALUES (?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            htmlspecialchars(trim($d['full_name'])),
            htmlspecialchars(trim($d['username'])),
            strtolower(trim($d['email'])),
            $hash,
            $d['role'],
        ]);
        $newId = (int) $this->db->lastInsertId();

        $this->auth->logEvent(
            'admin_created',
            'admin',
            $this->actorId,
            null,
            null,
            "Admin '{$d['username']}' created with role '{$d['role']}'"
        );

        return ['success' => true, 'admin_id' => $newId, 'message' => "Account created for '{$d['username']}'."];
    }

    // ---- Assign / change role ----
    public function assignRole(int $targetId, string $newRole): array
    {
        if ($err = $this->guardManage())
            return $err;

        if ($targetId === $this->actorId) {
            return ['success' => false, 'message' => 'You cannot change your own role.'];
        }

        $stmt = $this->db->prepare('SELECT * FROM admins WHERE id = ?');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if (!$target)
            return ['success' => false, 'message' => 'Admin not found.'];

        // Can only change roles of people in your toggleable list
        $toggleable = self::TOGGLEABLE_ROLES[$this->role] ?? [];
        if (!in_array($target['role'], $toggleable, true)) {
            return ['success' => false, 'message' => "You cannot change the role of a {$target['role']}."];
        }

        // The new role must also be in your assignable list
        $assignable = self::ASSIGNABLE_ROLES[$this->role] ?? [];
        if (!in_array($newRole, $assignable, true)) {
            return ['success' => false, 'message' => "You cannot assign the '$newRole' role."];
        }

        $this->db->prepare('UPDATE admins SET role = ? WHERE id = ?')->execute([$newRole, $targetId]);

        $this->auth->logEvent(
            'role_assigned',
            'admin',
            $this->actorId,
            null,
            null,
            "Role of '{$target['username']}' changed from '{$target['role']}' to '$newRole'"
        );

        return ['success' => true, 'message' => "Role updated to '$newRole' for '{$target['username']}'."];
    }

    // ---- Toggle active / inactive ----
    public function toggleActive(int $targetId): array
    {
        if ($err = $this->guard())
            return $err;

        if ($targetId === $this->actorId) {
            return ['success' => false, 'message' => 'You cannot deactivate yourself.'];
        }

        $stmt = $this->db->prepare('SELECT username, role, is_active FROM admins WHERE id = ?');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if (!$target)
            return ['success' => false, 'message' => 'Admin not found.'];

        // Check if this role is in your toggleable list
        $toggleable = self::TOGGLEABLE_ROLES[$this->role] ?? [];
        if (!in_array($target['role'], $toggleable, true)) {
            return ['success' => false, 'message' => "You do not have permission to toggle a {$target['role']}."];
        }

        $newStatus = $target['is_active'] ? 0 : 1;
        $this->db->prepare('UPDATE admins SET is_active = ? WHERE id = ?')->execute([$newStatus, $targetId]);

        $action = $newStatus ? 'activated' : 'deactivated';
        $this->auth->logEvent(
            "admin_$action",
            'admin',
            $this->actorId,
            null,
            null,
            "Admin '{$target['username']}' $action"
        );

        return ['success' => true, 'message' => "Admin '{$target['username']}' has been $action."];
    }

    // ---- Reset password (super_admin only) ----
    public function resetPassword(int $targetId, string $newPassword): array
    {
        if ($this->role !== 'super_admin') {
            return ['success' => false, 'message' => 'Only super_admin can reset passwords.'];
        }
        if (strlen($newPassword) < 8) {
            return ['success' => false, 'message' => 'Password must be at least 8 characters.'];
        }

        $stmt = $this->db->prepare('SELECT username FROM admins WHERE id = ?');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if (!$target)
            return ['success' => false, 'message' => 'Admin not found.'];

        $hash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->db->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([$hash, $targetId]);

        $this->auth->logEvent(
            'password_reset',
            'admin',
            $this->actorId,
            null,
            null,
            "Password reset for admin '{$target['username']}'"
        );

        return ['success' => true, 'message' => "Password reset for '{$target['username']}'."];
    }

    // ---- Return assignable roles for current actor (for frontend dropdowns) ----
    public function getAssignableRoles(): array
    {
        return [
            'success' => true,
            'roles' => self::ASSIGNABLE_ROLES[$this->role] ?? [],
        ];
    }
}

// ---- Router ----
$s = new UserManagement();
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $_GET['action'] ?? $input['action'] ?? '';

switch ($action) {
    case 'list_admins':
        echo json_encode($s->listAdmins());
        break;
    case 'create_admin':
        echo json_encode($s->createAdmin($input));
        break;
    case 'assign_role':
        echo json_encode($s->assignRole((int) ($input['admin_id'] ?? 0), $input['role'] ?? ''));
        break;
    case 'toggle_active':
        echo json_encode($s->toggleActive((int) ($input['admin_id'] ?? 0)));
        break;
    case 'reset_password':
        echo json_encode($s->resetPassword((int) ($input['admin_id'] ?? 0), $input['password'] ?? ''));
        break;
    case 'assignable_roles':
        echo json_encode($s->getAssignableRoles());
        break;
    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unknown action.']);
}