<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/auth/Auth.php';

// Require admin login
Auth::requireAdminLogin();

$adminId = $_SESSION['admin_id'];
$adminName = htmlspecialchars($_SESSION['admin_name'] ?? 'Admin');
$adminRole = $_SESSION['admin_role'] ?? 'N/A';

$isSuperAdmin = $adminRole === 'super_admin';
$isElectionAdmin = $adminRole === 'election_admin';
$isElectionManager = $adminRole === 'election_manager';
$isObserver = $adminRole === 'observer';

$canViewElections = $isSuperAdmin || $isElectionAdmin;
$canViewAuditLogs = $isSuperAdmin || $isElectionAdmin || $isElectionManager || $isObserver;
$canManageUsers = $isSuperAdmin || $isElectionAdmin;
$canManageObservers = $isElectionManager;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <link rel="stylesheet" href="../../public/css/admin.css">
    <style>
        * {
            box-sizing: border-box;
        }

        .profile-container {
            max-width: 900px;
            margin: 0 auto;
            padding: 32px 0;
        }

        .profile-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 50px 40px;
            border-radius: 12px;
            margin-bottom: 40px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(102, 126, 234, 0.2);
        }

        .profile-header h1 {
            margin: 0 0 12px 0;
            font-size: 32px;
            font-family: 'Playfair Display', serif;
            font-weight: 700;
            letter-spacing: -0.5px;
        }

        .profile-header p {
            margin: 0;
            opacity: 0.95;
            font-size: 15px;
            font-family: 'DM Sans', sans-serif;
            font-weight: 400;
        }

        .profile-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 32px;
            border-bottom: 2px solid #e5e7eb;
            flex-wrap: wrap;
        }

        .profile-tabs button {
            background: none;
            border: none;
            padding: 16px 24px;
            font-size: 15px;
            cursor: pointer;
            color: #6b7280;
            border-bottom: 3px solid transparent;
            transition: all 0.25s ease;
            font-weight: 500;
            font-family: 'DM Sans', sans-serif;
        }

        .profile-tabs button:hover {
            color: #667eea;
        }

        .profile-tabs button.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        .profile-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 32px;
            margin-bottom: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }

        .profile-card h2 {
            margin: 0 0 24px 0;
            font-size: 20px;
            font-family: 'Playfair Display', serif;
            font-weight: 700;
            color: #1f2937;
        }

        .profile-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 24px;
        }

        .profile-info-field {
            margin-bottom: 0;
        }

        .profile-info-field label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #374151;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-family: 'DM Sans', sans-serif;
        }

        .profile-info-value {
            padding: 12px 16px;
            background: #f9fafb;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            color: #4b5563;
            word-break: break-word;
            font-family: 'DM Sans', sans-serif;
            font-size: 14px;
            font-weight: 400;
            transition: all 0.2s ease;
        }

        .profile-info-field input,
        .profile-info-field textarea {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-family: 'DM Sans', sans-serif !important;
            font-size: 14px;
            font-weight: 400;
            background: white;
            color: #1f2937;
            transition: all 0.2s ease;
        }

        input[type="text"],
        input[type="email"],
        input[type="tel"],
        input[type="password"],
        input[type="date"],
        textarea {
            font-family: 'DM Sans', sans-serif !important;
        }

        .profile-info-field input:focus,
        .profile-info-field textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .profile-actions {
            display: flex;
            gap: 12px;
            margin-top: 32px;
            justify-content: flex-start;
            flex-wrap: wrap;
        }

        .btn-profile {
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.25s ease;
            font-family: 'DM Sans', sans-serif;
            letter-spacing: 0.3px;
        }

        .btn-edit {
            background: #667eea;
            color: white;
            box-shadow: 0 2px 8px rgba(102, 126, 234, 0.3);
        }

        .btn-edit:hover {
            background: #5568d3;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
            transform: translateY(-2px);
        }

        .btn-save {
            background: #10b981;
            color: white;
            box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);
        }

        .btn-save:hover {
            background: #059669;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4);
            transform: translateY(-2px);
        }

        .btn-cancel {
            background: #ef4444;
            color: white;
            box-shadow: 0 2px 8px rgba(239, 68, 68, 0.3);
        }

        .btn-cancel:hover {
            background: #dc2626;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
            transform: translateY(-2px);
        }

        .alert {
            padding: 14px 16px;
            border-radius: 8px;
            margin-bottom: 24px;
            font-size: 14px;
            border-left: 4px solid;
            font-family: 'DM Sans', sans-serif;
        }

        .alert-success {
            background: #ecfdf5;
            color: #065f46;
            border-left-color: #10b981;
        }

        .alert-error {
            background: #fef2f2;
            color: #7f1d1d;
            border-left-color: #ef4444;
        }

        .badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            font-family: 'DM Sans', sans-serif;
        }

        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }

        .badge-primary {
            background: #cffafe;
            color: #164e63;
        }

        @media (max-width: 768px) {
            .profile-container {
                padding: 20px 0;
            }

            .profile-card {
                padding: 24px;
            }

            .profile-header {
                padding: 40px 24px;
                margin-bottom: 32px;
            }

            .profile-header h1 {
                font-size: 24px;
            }

            .profile-info-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }

            .profile-actions {
                flex-direction: column;
            }

            .btn-profile {
                width: 100%;
            }

            .profile-tabs {
                gap: 4px;
            }

            .profile-tabs button {
                padding: 14px 16px;
                font-size: 13px;
            }
        }
    </style>
</head>

<body class="admin-page">

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

    <!-- ===== SIDEBAR ===== -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <h1>🗳️ Secure Voting<br>System</h1>
            <p>Admin Control Panel</p>
        </div>

        <nav class="sidebar-nav">
            <div class="nav-section-label">Overview</div>
            <a class="nav-item" href="dashboard.php#dashboard"
                onclick="window.location.href='dashboard.php#dashboard'; return false;">
                <span class="nav-icon">📊</span><span class="nav-label-text">Dashboard</span>
            </a>

            <div class="nav-section-label">Account</div>
            <a class="nav-item active" href="profile.php">
                <span class="nav-icon">👤</span><span class="nav-label-text">My Profile</span>
            </a>

            <?php if ($canViewElections): ?>
                <div class="nav-section-label">Elections</div>
                <a class="nav-item" href="dashboard.php#elections">
                    <span class="nav-icon">🗳️</span><span class="nav-label-text">Manage Elections</span>
                </a>
            <?php endif; ?>

            <div class="nav-section-label">System</div>
            <a class="nav-item" href="dashboard.php#voters">
                <span class="nav-icon">👥</span><span class="nav-label-text">Voters</span>
            </a>
            <?php if ($canViewAuditLogs && !$isObserver): ?>
                <a class="nav-item" href="dashboard.php#audit">
                    <span class="nav-icon">🔍</span><span class="nav-label-text">Audit Logs</span>
                </a>
            <?php endif; ?>
            <?php if ($canManageUsers): ?>
                <a class="nav-item" href="dashboard.php#users">
                    <span class="nav-icon">⚙️</span><span class="nav-label-text">User Management</span>
                </a>
            <?php elseif ($canManageObservers): ?>
                <a class="nav-item" href="dashboard.php#users">
                    <span class="nav-icon">👁️</span><span class="nav-label-text">Observer Status</span>
                </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">
            <button class="admin-info" onclick="window.location.href='profile.php'" style="pointer-events: none;">
                <div class="admin-avatar"><?= strtoupper(mb_substr($adminName, 0, 1)) ?></div>
                <div class="admin-info-text">
                    <span><?= $adminName ?></span>
                    <small><?= ucwords(str_replace('_', ' ', $adminRole)) ?></small>
                </div>
            </button>
            <a href="../../backend/auth/logout.php" class="btn-logout-side">🚪 Logout</a>
        </div>
    </aside>

    <!-- ===== MAIN ===== -->
    <div class="admin-main">

        <div class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Toggle menu">☰</button>
                <h2 id="pageTitle">My Profile</h2>
            </div>
            <div class="topbar-right">
                <span class="role-badge"><?= strtoupper(str_replace('_', ' ', $adminRole)) ?></span>
            </div>
        </div>

        <div class="admin-content">
            <div class="profile-container">

                <div class="profile-header" style="margin-top: 0;">
                    <h1>👤 Admin Profile</h1>
                    <p>Manage your account information and settings</p>
                </div>

                <div id="alertBox"></div>

                <div class="profile-tabs">
                    <button class="tab-btn active" onclick="switchTab('personal')">📋 Personal Information</button>
                    <button class="tab-btn" onclick="switchTab('password')">🔐 Change Password</button>
                </div>

                <!-- ===== PERSONAL INFORMATION TAB ===== -->
                <div id="tab-personal" class="tab-content active">
                    <div class="profile-card">
                        <h2>Personal Information</h2>
                        <div id="personalAlert"></div>

                        <div class="profile-info-grid">
                            <div class="profile-info-field">
                                <label>Full Name</label>
                                <div class="profile-info-value" id="fullNameDisplay"><?= htmlspecialchars($adminName) ?>
                                </div>
                                <input type="text" id="fullNameEdit" style="display:none;" placeholder="Full Name">
                            </div>

                            <div class="profile-info-field">
                                <label>Username</label>
                                <div class="profile-info-value" id="usernameDisplay">Loading...</div>
                            </div>

                            <div class="profile-info-field">
                                <label>Email Address</label>
                                <div class="profile-info-value" id="emailDisplay">Loading...</div>
                                <input type="email" id="emailEdit" style="display:none;" placeholder="Email Address">
                            </div>

                            <div class="profile-info-field">
                                <label>Role</label>
                                <div class="profile-info-value">
                                    <span class="badge"><?= ucwords(str_replace('_', ' ', $adminRole)) ?></span>
                                </div>
                            </div>

                            <div class="profile-info-field">
                                <label>Account Status</label>
                                <div class="profile-info-value" id="statusDisplay">Loading...</div>
                            </div>

                            <div class="profile-info-field">
                                <label>Last Login</label>
                                <div class="profile-info-value" id="lastLoginDisplay">Loading...</div>
                            </div>

                            <div class="profile-info-field">
                                <label>Member Since</label>
                                <div class="profile-info-value" id="createdAtDisplay">Loading...</div>
                            </div>
                        </div>

                        <div class="profile-actions">
                            <button class="btn-profile btn-edit" id="editBtn" onclick="enableEditMode()">✏️ Edit
                                Information</button>
                            <button class="btn-profile btn-save" id="saveBtn" onclick="saveProfile()"
                                style="display:none;">💾 Save Changes</button>
                            <button class="btn-profile btn-cancel" id="cancelBtn" onclick="disableEditMode()"
                                style="display:none;">✕ Cancel</button>
                        </div>
                    </div>
                </div>

                <!-- ===== CHANGE PASSWORD TAB ===== -->
                <div id="tab-password" class="tab-content">
                    <div class="profile-card">
                        <h2>Change Password</h2>
                        <div id="passwordAlert"></div>

                        <div class="profile-info-field" style="margin-bottom: 20px;">
                            <label>Current Password</label>
                            <input type="password" id="currentPassword" placeholder="Enter your current password">
                        </div>

                        <div class="profile-info-field" style="margin-bottom: 20px;">
                            <label>New Password</label>
                            <input type="password" id="newPassword"
                                placeholder="Enter new password (min. 8 characters)">
                        </div>

                        <div class="profile-info-field" style="margin-bottom: 20px;">
                            <label>Confirm New Password</label>
                            <input type="password" id="confirmPassword" placeholder="Confirm new password">
                        </div>

                        <div class="profile-actions">
                            <button class="btn-profile btn-save" onclick="changePassword()">🔐 Update Password</button>
                        </div>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <script>
        const BASE_URL = "<?= rtrim(APP_URL, '/') ?>";
        const adminId = <?= $adminId ?>;

        document.addEventListener('DOMContentLoaded', () => {
            loadProfileData();
        });

        function toggleSidebar() {
            const s = document.getElementById('sidebar');
            const o = document.getElementById('sidebarOverlay');
            s.classList.toggle('open');
            o.classList.toggle('open');
            document.body.style.overflow = s.classList.contains('open') ? 'hidden' : '';
        }

        function closeSidebar() {
            document.getElementById('sidebar').classList.remove('open');
            document.getElementById('sidebarOverlay').classList.remove('open');
            document.body.style.overflow = '';
        }

        window.addEventListener('resize', () => {
            if (window.innerWidth > 900) closeSidebar();
        });

        function switchTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));

            document.getElementById(`tab-${tabName}`).classList.add('active');
            event.target.classList.add('active');
        }

        function loadProfileData() {
            fetch(`${BASE_URL}/backend/api/profile/admin-profile.php?action=get`, {
                credentials: 'include'
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        const profile = data.profile;
                        document.getElementById('fullNameDisplay').textContent = profile.full_name;
                        document.getElementById('fullNameEdit').value = profile.full_name;
                        document.getElementById('usernameDisplay').textContent = profile.username;
                        document.getElementById('emailDisplay').textContent = profile.email;
                        document.getElementById('emailEdit').value = profile.email;

                        const status = profile.is_active ? '✅ Active' : '❌ Inactive';
                        document.getElementById('statusDisplay').textContent = status;

                        document.getElementById('lastLoginDisplay').textContent = profile.last_login ?
                            new Date(profile.last_login).toLocaleString() :
                            'Never';

                        document.getElementById('createdAtDisplay').textContent = new Date(profile.created_at)
                            .toLocaleString();
                    } else {
                        showAlert('personalAlert', 'Error loading profile: ' + data.message, 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    showAlert('personalAlert', 'Error loading profile data', 'error');
                });
        }

        function enableEditMode() {
            document.getElementById('fullNameDisplay').style.display = 'none';
            document.getElementById('fullNameEdit').style.display = 'block';

            document.getElementById('emailDisplay').style.display = 'none';
            document.getElementById('emailEdit').style.display = 'block';

            document.getElementById('editBtn').style.display = 'none';
            document.getElementById('saveBtn').style.display = 'inline-block';
            document.getElementById('cancelBtn').style.display = 'inline-block';
        }

        function disableEditMode() {
            document.getElementById('fullNameDisplay').style.display = 'block';
            document.getElementById('fullNameEdit').style.display = 'none';

            document.getElementById('emailDisplay').style.display = 'block';
            document.getElementById('emailEdit').style.display = 'none';

            document.getElementById('editBtn').style.display = 'inline-block';
            document.getElementById('saveBtn').style.display = 'none';
            document.getElementById('cancelBtn').style.display = 'none';
        }

        function saveProfile() {
            const formData = new FormData();
            formData.append('action', 'update');
            formData.append('full_name', document.getElementById('fullNameEdit').value);
            formData.append('email', document.getElementById('emailEdit').value);

            fetch(`${BASE_URL}/backend/api/profile/admin-profile.php`, {
                method: 'POST',
                body: formData,
                credentials: 'include'
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        showAlert('personalAlert', 'Profile updated successfully!', 'success');
                        disableEditMode();
                        loadProfileData();
                    } else {
                        showAlert('personalAlert', 'Error: ' + data.message, 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    showAlert('personalAlert', 'Error saving profile', 'error');
                });
        }

        function changePassword() {
            const current = document.getElementById('currentPassword').value;
            const newPass = document.getElementById('newPassword').value;
            const confirm = document.getElementById('confirmPassword').value;

            if (!current || !newPass || !confirm) {
                showAlert('passwordAlert', 'All fields are required', 'error');
                return;
            }

            if (newPass.length < 8) {
                showAlert('passwordAlert', 'New password must be at least 8 characters', 'error');
                return;
            }

            if (newPass !== confirm) {
                showAlert('passwordAlert', 'Passwords do not match', 'error');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'change_password');
            formData.append('current_password', current);
            formData.append('new_password', newPass);

            fetch(`${BASE_URL}/backend/api/profile/admin-profile.php`, {
                method: 'POST',
                body: formData,
                credentials: 'include'
            })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        showAlert('passwordAlert', 'Password changed successfully!', 'success');
                        document.getElementById('currentPassword').value = '';
                        document.getElementById('newPassword').value = '';
                        document.getElementById('confirmPassword').value = '';
                    } else {
                        showAlert('passwordAlert', 'Error: ' + data.message, 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    showAlert('passwordAlert', 'Error changing password', 'error');
                });
        }

        function showAlert(elementId, message, type) {
            const alertBox = document.getElementById(elementId);
            alertBox.innerHTML = `<div class="alert alert-${type}">${message}</div>`;
            setTimeout(() => {
                if (type === 'success') {
                    alertBox.innerHTML = '';
                }
            }, 5000);
        }
    </script>

</body>

</html>