<?php
require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/auth/Auth.php';
Auth::requireAdminLogin();

$adminName = htmlspecialchars($_SESSION['admin_name']);
$adminRole = $_SESSION['admin_role'];
$init = strtoupper(mb_substr($_SESSION['admin_name'], 0, 1));
$roleLabel = ucwords(str_replace('_', ' ', $adminRole));

// --- Role capability flags (used both in PHP and injected to JS) ---
$isSuperAdmin = $adminRole === 'super_admin';
$isElectionAdmin = $adminRole === 'election_admin';
$isElectionManager = $adminRole === 'election_manager';
$isObserver = $adminRole === 'observer';

$canViewElections = $isSuperAdmin || $isElectionAdmin;
$canManageElections = $canViewElections;
$canViewAuditLogs = $isSuperAdmin || $isElectionAdmin || $isElectionManager || $isObserver;
$canManageUsers = $isSuperAdmin || $isElectionAdmin;
$canManageObservers = $isElectionManager;     // election_manager sees observer list
$canRemoveUnverified = !$isObserver;           // hide delete workflow from observer dashboard
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <link rel="stylesheet" href="../../public/css/admin.css">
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
            <a class="nav-item active" data-section="dashboard" onclick="showSection('dashboard',this);closeSidebar()">
                <span class="nav-icon">📊</span><span class="nav-label-text">Dashboard</span>
            </a>

            <div class="nav-section-label">Account</div>
            <a class="nav-item" href="profile.php" id="sidebarProfileLink">
                <span class="nav-icon">👤</span><span class="nav-label-text">My Profile</span>
            </a>

            <?php if ($canViewElections): ?>
                <div class="nav-section-label">Elections</div>
                <a class="nav-item" data-section="elections" onclick="showSection('elections',this);closeSidebar()">
                    <span class="nav-icon">🗳️</span>
                    <span class="nav-label-text">Manage Elections</span>
                </a>
            <?php endif; ?>

            <div class="nav-section-label">System</div>
            <a class="nav-item" data-section="voters" onclick="showSection('voters',this);closeSidebar()">
                <span class="nav-icon">👥</span><span class="nav-label-text">Voters</span>
            </a>
            <?php if ($canViewAuditLogs && !$isObserver): ?>
                <a class="nav-item" data-section="audit" onclick="showSection('audit',this);closeSidebar()">
                    <span class="nav-icon">🔍</span><span class="nav-label-text">Audit Logs</span>
                </a>
            <?php endif; ?>

            <?php if ($canManageUsers): ?>
                <a class="nav-item" data-section="users" onclick="showSection('users',this);closeSidebar()">
                    <span class="nav-icon">⚙️</span><span class="nav-label-text">User Management</span>
                </a>
            <?php elseif ($canManageObservers): ?>
                <a class="nav-item" data-section="users" onclick="showSection('users',this);closeSidebar()">
                    <span class="nav-icon">👁️</span><span class="nav-label-text">Observer Status</span>
                </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer">

            <a href="../../backend/auth/logout.php" class="btn-logout-side">🚪 Logout</a>
        </div>
    </aside>

    <!-- ===== MAIN ===== -->
    <div class="admin-main">

        <div class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Toggle menu">☰</button>
                <h2 id="pageTitle">Dashboard</h2>
            </div>
            <div class="topbar-right">
                <span class="role-badge"><?= strtoupper(str_replace('_', ' ', $adminRole)) ?></span>
            </div>
        </div>

        <div class="admin-content">

            <!-- ===== DASHBOARD ===== -->
            <div id="section-dashboard" class="admin-section">
                <?php if ($isObserver): ?>
                    <div class="stats-grid">
                        <div class="stat-card" data-icon="✅">
                            <div class="stat-label">Verified Voters</div>
                            <div class="stat-val" id="stat-verified">—</div>
                        </div>
                        <div class="stat-card" data-icon="⏳">
                            <div class="stat-label">Pending Verification</div>
                            <div class="stat-val" id="stat-unverified">—</div>
                        </div>
                        <div class="stat-card" data-icon="❌">
                            <div class="stat-label">Rejected Voters</div>
                            <div class="stat-val" id="stat-rejected">—</div>
                        </div>
                        <div class="stat-card" data-icon="📡">
                            <div class="stat-label">Live Voter Count</div>
                            <div class="stat-val" id="stat-live">—</div>
                        </div>
                    </div>

                    <div class="section-hdr" style="margin-top:28px">
                        <h3>Recent Audit Activity</h3>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Event</th>
                                    <th>Actor</th>
                                    <th>Description</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody id="recentLogsBody">
                                <tr>
                                    <td colspan="4" style="text-align:center;padding:24px;color:var(--muted)">Loading…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="stats-grid">
                        <div class="stat-card" data-icon="🗳️">
                            <div class="stat-label">Total Elections</div>
                            <div class="stat-val" id="stat-elections">—</div>
                        </div>
                        <div class="stat-card" data-icon="🟢">
                            <div class="stat-label">Active Now</div>
                            <div class="stat-val" id="stat-active">—</div>
                        </div>
                        <div class="stat-card" data-icon="👥">
                            <div class="stat-label">Registered Voters</div>
                            <div class="stat-val" id="stat-voters">—</div>
                        </div>
                        <div class="stat-card" data-icon="📊">
                            <div class="stat-label">Voter Turnout</div>
                            <div class="stat-val" id="stat-turnout">—</div>
                            <div class="turnout-bar-wrap">
                                <div class="turnout-bar" id="turnoutBar" style="width:0%"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Unverified voter alert (shown to all roles) -->
                    <div id="unverifiedAlert" style="display:none;margin-bottom:20px"></div>

                    <div class="section-hdr">
                        <h3>Recent Activity</h3>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Event</th>
                                    <th>Actor</th>
                                    <th>Description</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody id="recentLogsBody">
                                <tr>
                                    <td colspan="4" style="text-align:center;padding:24px;color:var(--muted)">Loading…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- ===== ELECTIONS ===== -->
            <div id="section-elections" class="admin-section" style="display:none">
                <div class="section-hdr">
                    <h3><?= $isObserver ? 'Active Elections' : 'Manage Elections' ?></h3>
                    <?php if ($canManageElections): ?>
                        <button class="btn btn-primary btn-sm" onclick="openCreateElection()">+ New Election</button>
                    <?php endif; ?>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Votes</th>
                                <th>Ends</th>
                                <?php if (!$isObserver): ?>
                                    <th>Actions</th><?php endif; ?>
                            </tr>
                        </thead>
                        <tbody id="electionsBody">
                            <tr>
                                <td colspan="6" style="text-align:center;padding:24px;color:var(--muted)">Loading…</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ===== VOTERS ===== -->
            <div id="section-voters" class="admin-section" style="display:none">
                <div class="section-hdr">
                    <h3>Verification Queue</h3>
                    <?php if ($canRemoveUnverified): ?>
                        <button class="btn btn-danger btn-sm" onclick="removeUnverifiedVoters()" id="removeUnverifiedBtn">
                            🗑 Remove Unverified (&gt;12h)
                        </button>
                    <?php endif; ?>
                </div>
                <div id="voterActionMsg" class="alert" style="margin-bottom:12px"></div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Voter ID</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Suspicious Flags</th>
                                <th>Registered</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="votersBody">
                            <tr>
                                <td colspan="7" style="text-align:center;padding:24px;color:var(--muted)">Loading…</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ===== AUDIT LOGS ===== -->
            <div id="section-audit" class="admin-section" style="display:none">
                <div class="section-hdr">
                    <h3>Audit Logs</h3>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Actor</th>
                                <th>Description</th>
                                <th>IP</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody id="auditBody">
                            <tr>
                                <td colspan="5" style="text-align:center;padding:24px;color:var(--muted)">Loading…</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ===== USER MANAGEMENT (election_admin + super_admin) ===== -->
            <!-- ===== OBSERVER STATUS (election_manager only) ===== -->
            <?php if ($canManageUsers || $canManageObservers): ?>
                <div id="section-users" class="admin-section" style="display:none">
                    <div class="section-hdr">
                        <h3><?= $canManageObservers ? 'Observer Status' : 'User Management' ?></h3>
                        <?php if ($canManageUsers): ?>
                            <button class="btn btn-primary btn-sm" onclick="openCreateAdmin()">+ New Admin</button>
                        <?php endif; ?>
                    </div>

                    <?php if ($canManageObservers): ?>
                        <div class="alert alert-info" style="margin-bottom:16px">
                            You can monitor and toggle observer activity status below.
                        </div>
                    <?php endif; ?>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Last Login</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="adminsBody">
                                <tr>
                                    <td colspan="7" style="text-align:center;padding:24px;color:var(--muted)">Loading…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

        </div><!-- end admin-content -->
    </div><!-- end admin-main -->

    <!-- ============================================================ MODALS ============================================================ -->

    <!-- Create Election Modal -->
    <?php if ($canManageElections): ?>
        <div class="modal-overlay" id="createElModal">
            <div class="modal-box">
                <h3>Create New Election</h3>
                <p class="modal-sub">Fill in the details to set up a new election.</p>
                <div id="createElAlert" class="alert"></div>
                <div class="field">
                    <label>Election Title *</label>
                    <input type="text" id="elTitle" placeholder="e.g. 2024 Parliamentary Election">
                </div>
                <div class="field">
                    <label>Description</label>
                    <textarea id="elDesc" placeholder="Brief description…"></textarea>
                </div>
                <div class="field">
                    <label>Type *</label>
                    <select id="elType">
                        <option value="general">General</option>
                        <option value="parliamentary">Parliamentary</option>
                        <option value="university">University</option>
                        <option value="local">Local Government</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="grid-2">
                    <div class="field"><label>Start Date & Time *</label><input type="datetime-local" id="elStart"></div>
                    <div class="field"><label>End Date & Time *</label><input type="datetime-local" id="elEnd"></div>
                </div>
                <div class="modal-actions">
                    <button class="btn btn-secondary" style="flex:1" onclick="closeModal('createElModal')">Cancel</button>
                    <button class="btn btn-primary" style="flex:2" onclick="submitCreateElection()">Create Election</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Candidates Manager Modal -->
    <div class="modal-overlay" id="candidatesModal">
        <div class="modal-box" style="max-width:680px">
            <h3 id="candModalTitle">Candidates</h3>
            <p class="modal-sub">
                <?= $isObserver ? 'Viewing candidates for this election.' : 'Add or remove candidates for this election.' ?>
            </p>
            <div id="candAlert" class="alert"></div>

            <?php if ($canManageElections): ?>
                <div class="card" style="margin-bottom:20px">
                    <p style="font-weight:600;margin-bottom:14px;font-size:14px">➕ Add New Candidate</p>
                    <div class="grid-2">
                        <div class="field"><label>Full Name *</label><input type="text" id="candName"
                                placeholder="Candidate name"></div>
                        <div class="field"><label>Party</label><input type="text" id="candParty" placeholder="Party name">
                        </div>
                    </div>
                    <div class="grid-2">
                        <div class="field"><label>Symbol</label><input type="text" id="candSymbol"
                                placeholder="e.g. 🌿 Tree"></div>
                        <div class="field"><label>Bio</label><input type="text" id="candBio"
                                placeholder="Short description"></div>
                    </div>
                    <div class="grid-2">
                        <div class="field">
                            <label>Email Address *
                                <span style="color:var(--muted);font-weight:400;font-size:11px">(candidate uses to
                                    login)</span>
                            </label>
                            <input type="email" id="candEmail" placeholder="candidate@email.com">
                        </div>
                        <div class="field">
                            <label>Passcode *
                                <span style="color:var(--muted);font-weight:400;font-size:11px">(unique secret key)</span>
                            </label>
                            <input type="text" id="candPasscode" placeholder="e.g. AHMED2024">
                        </div>
                    </div>
                    <button class="btn btn-primary btn-sm" onclick="submitAddCandidate()">Add Candidate</button>
                </div>
            <?php endif; ?>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Party</th>
                            <th>Symbol</th>
                            <th>Status</th>
                            <?php if ($canManageUsers || $isElectionAdmin): ?>
                                <th>Action</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody id="candidatesBody"></tbody>
                </table>
            </div>
            <div class="modal-actions">
                <button class="btn btn-secondary btn-full" onclick="closeModal('candidatesModal')">Close</button>
            </div>
        </div>
    </div>

    <!-- Create Admin Modal -->
    <?php if ($canManageUsers): ?>
        <div class="modal-overlay" id="createAdminModal">
            <div class="modal-box">
                <h3>Create Admin Account</h3>
                <p class="modal-sub">New user will be able to log in to the admin portal.</p>
                <div id="createAdminAlert" class="alert"></div>
                <div class="grid-2">
                    <div class="field"><label>Full Name *</label><input type="text" id="newAdminName"
                            placeholder="Full name"></div>
                    <div class="field"><label>Username *</label><input type="text" id="newAdminUser" placeholder="username">
                    </div>
                </div>
                <div class="field"><label>Email *</label><input type="email" id="newAdminEmail"
                        placeholder="email@example.com"></div>
                <div class="field"><label>Password *</label><input type="password" id="newAdminPass"
                        placeholder="min 8 characters"></div>
                <div class="field"><label>Role *</label><select id="newAdminRole"></select></div>
                <div class="modal-actions">
                    <button class="btn btn-secondary" style="flex:1"
                        onclick="closeModal('createAdminModal')">Cancel</button>
                    <button class="btn btn-primary" style="flex:2" onclick="submitCreateAdmin()">Create Account</button>
                </div>
            </div>
        </div>

        <!-- Assign Role Modal -->
        <div class="modal-overlay" id="assignRoleModal">
            <div class="modal-box" style="max-width:420px">
                <h3>Assign Role</h3>
                <p class="modal-sub" id="assignRoleUser"></p>
                <div id="assignRoleAlert" class="alert"></div>
                <div class="field"><label>New Role</label><select id="assignRoleSelect"></select></div>
                <div class="modal-actions">
                    <button class="btn btn-secondary" style="flex:1" onclick="closeModal('assignRoleModal')">Cancel</button>
                    <button class="btn btn-primary" style="flex:2" onclick="submitAssignRole()">Save Role</button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <script>
        window.BASE_URL = "<?= rtrim(APP_URL, '/') ?>";
        window.ADMIN_ROLE = "<?= $adminRole ?>";
        window.CAN_MANAGE_ELECTIONS = <?= $canManageElections ? 'true' : 'false' ?>;
        window.CAN_MANAGE_USERS = <?= $canManageUsers ? 'true' : 'false' ?>;
        window.CAN_MANAGE_OBSERVERS = <?= $canManageObservers ? 'true' : 'false' ?>;
        window.CAN_VIEW_AUDIT_LOGS = <?= $canViewAuditLogs ? 'true' : 'false' ?>;
        // Note: Voters must be OTP-verified before approval. This permission allows initiating approval.
        window.CAN_APPROVE_VOTERS = <?= $isSuperAdmin || $isElectionAdmin || $isElectionManager ? 'true' : 'false' ?>;
        window.CAN_FLAG_VOTERS =
            <?= $isObserver || $isSuperAdmin || $isElectionAdmin || $isElectionManager ? 'true' : 'false' ?>;
        window.CAN_BAN_VOTERS = <?= ($isSuperAdmin || $isElectionAdmin) ? 'true' : 'false' ?>;
        window.CAN_PAUSE_ELECTIONS = <?= $isSuperAdmin ? 'true' : 'false' ?>;
        // election_admin and super_admin can delete candidates
        window.CAN_DELETE_CANDIDATES = <?= ($isSuperAdmin || $isElectionAdmin) ? 'true' : 'false' ?>;
    </script>
    <script src="../../public/js/admin.js"></script>

    <script>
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
        // On load, open section from URL hash (e.g. dashboard.php#elections)
        (function () {
            const hash = window.location.hash.replace('#', '');
            const valid = ['dashboard', 'elections', 'voters', 'audit', 'users'];
            if (hash && valid.includes(hash)) {
                const navItem = [...document.querySelectorAll('.nav-item')]
                    .find(el => el.dataset.section === hash || el.getAttribute('onclick')?.includes(`'${hash}'`));
                showSection(hash, navItem);
                return;
            }

            const initialPage = window.ADMIN_ROLE === 'observer' ? 'voters' : 'dashboard';
            const defaultNavItem = [...document.querySelectorAll('.nav-item')]
                .find(el => el.dataset.section === initialPage || el.getAttribute('onclick')?.includes(
                    `'${initialPage}'`));
            showSection(initialPage, defaultNavItem);
        })();

        window.addEventListener('hashchange', () => {
            const hash = window.location.hash.replace('#', '');
            const valid = ['dashboard', 'elections', 'voters', 'audit', 'users'];
            if (!hash || !valid.includes(hash)) return;
            const navItem = [...document.querySelectorAll('.nav-item')]
                .find(el => el.dataset.section === hash || el.getAttribute('onclick')?.includes(`'${hash}'`));
            showSection(hash, navItem);
        });
    </script>
</body>

</html>