<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/auth/Auth.php';

// Require voter login
if (empty($_SESSION['voter_id']) || empty($_SESSION['logged_in'])) {
    header('Location: ' . APP_URL . '/index.php');
    exit;
}

$voterId = $_SESSION['voter_id'];
$voterName = htmlspecialchars($_SESSION['voter_name'] ?? 'Voter');

// Initialize alert
$alert = ['type' => '', 'message' => ''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <link rel="stylesheet" href="../../public/css/voter.css">
    <style>
        * { box-sizing: border-box; }
        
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
            from { opacity: 0; }
            to { opacity: 1; }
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

        .profile-info-value.edit-mode {
            background: white;
            border: 2px solid #667eea;
            padding: 10px 14px;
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

        .profile-info-field textarea {
            resize: vertical;
            min-height: 100px;
            font-family: 'DM Sans', sans-serif !important;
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

        .history-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
            font-family: 'DM Sans', sans-serif;
        }

        .history-table thead {
            background: #f3f4f6;
            border-bottom: 2px solid #e5e7eb;
        }

        .history-table th {
            padding: 14px 16px;
            text-align: left;
            font-weight: 600;
            color: #374151;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .history-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #e5e7eb;
            color: #4b5563;
        }

        .history-table tbody tr:hover {
            background: #f9fafb;
        }

        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .badge-voted {
            background: #d1fae5;
            color: #065f46;
        }

        .badge-active {
            background: #cffafe;
            color: #164e63;
        }

        .badge-closed {
            background: #fee2e2;
            color: #7f1d1d;
        }

        .no-data {
            text-align: center;
            padding: 60px 20px;
            color: #9ca3af;
            font-family: 'DM Sans', sans-serif;
        }

        .no-data p {
            margin: 0;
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
<body class="voter-page">

<nav class="voter-nav">
    <div class="nav-brand">
        <div class="brand-icon">🗳️</div>
        <span>Secure Voting System</span>
    </div>
    <div class="nav-right">
        <a href="dashboard.php" class="nav-link" style="color: var(--ink); text-decoration: none; font-size: 14px; font-weight: 500;">← Back to Dashboard</a>
        <a href="../../backend/auth/logout.php" class="btn btn-secondary btn-sm">Logout</a>
    </div>
</nav>

<main class="voter-main">
    <div class="profile-container">
    <div class="profile-header">
        <h1>👤 My Profile</h1>
        <p>Manage your account information and voting history</p>
    </div>

    <div id="alertBox"></div>

    <div class="profile-tabs">
        <button class="tab-btn active" onclick="switchTab('personal')">📋 Personal Information</button>
        <button class="tab-btn" onclick="switchTab('password')">🔐 Change Password</button>
        <button class="tab-btn" onclick="switchTab('history')">📊 Voting History</button>
    </div>

    <!-- ===== PERSONAL INFORMATION TAB ===== -->
    <div id="tab-personal" class="tab-content active">
        <div class="profile-card">
            <h2>Personal Information</h2>
            <div id="personalAlert"></div>

            <div class="profile-info-grid">
                <div class="profile-info-field">
                    <label>Full Name</label>
                    <div class="profile-info-value" id="fullNameDisplay"><?= htmlspecialchars($_SESSION['voter_name'] ?? 'N/A') ?></div>
                    <input type="text" id="fullNameEdit" style="display:none;" placeholder="Full Name">
                </div>

                <div class="profile-info-field">
                    <label>Voter ID</label>
                    <div class="profile-info-value" id="voterIdDisplay">Loading...</div>
                </div>

                <div class="profile-info-field">
                    <label>Email Address</label>
                    <div class="profile-info-value" id="emailDisplay">Loading...</div>
                    <input type="email" id="emailEdit" style="display:none;" placeholder="Email Address">
                </div>

                <div class="profile-info-field">
                    <label>National ID</label>
                    <div class="profile-info-value" id="nationalIdDisplay">Loading...</div>
                    <input type="text" id="nationalIdEdit" style="display:none;" placeholder="National ID">
                </div>

                <div class="profile-info-field">
                    <label>Phone Number</label>
                    <div class="profile-info-value" id="phoneDisplay">Loading...</div>
                    <input type="tel" id="phoneEdit" style="display:none;" placeholder="Phone Number">
                </div>

                <div class="profile-info-field">
                    <label>Date of Birth</label>
                    <div class="profile-info-value" id="dobDisplay">Loading...</div>
                    <input type="date" id="dobEdit" style="display:none;">
                </div>
            </div>

            <div class="profile-info-field">
                <label>Address</label>
                <div class="profile-info-value" id="addressDisplay">Loading...</div>
                <textarea id="addressEdit" style="display:none;" placeholder="Your Address"></textarea>
            </div>

            <div class="profile-info-field">
                <label>Account Status</label>
                <div class="profile-info-value">
                    <span id="verificationStatus">Loading...</span>
                </div>
            </div>

            <div class="profile-actions">
                <button class="btn-profile btn-edit" id="editBtn" onclick="enableEditMode()">✏️ Edit Information</button>
                <button class="btn-profile btn-save" id="saveBtn" onclick="saveProfile()" style="display:none;">💾 Save Changes</button>
                <button class="btn-profile btn-cancel" id="cancelBtn" onclick="disableEditMode()" style="display:none;">✕ Cancel</button>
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
                <input type="password" id="newPassword" placeholder="Enter new password (min. 8 characters)">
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

    <!-- ===== VOTING HISTORY TAB ===== -->
    <div id="tab-history" class="tab-content">
        <div class="profile-card">
            <h2>Voting History</h2>
            <div id="historyAlert"></div>

            <div style="overflow-x: auto;">
                <table class="history-table">
                    <thead>
                        <tr>
                            <th>Election</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Voted At</th>
                            <th>Vote Status</th>
                        </tr>
                    </thead>
                    <tbody id="historyBody">
                        <tr><td colspan="5" style="text-align:center; padding:40px; color:#999;">Loading voting history...</td></tr>
                    </tbody>
                </table>
            </div>

            <div id="noHistory" style="display:none;">
                <div class="no-data">
                    <p style="font-size:16px; margin-bottom:10px;">📭 No voting history yet</p>
                    <p>You haven't voted in any elections yet.</p>
                </div>
            </div>
        </div>
    </div>
    </div>
</main>

<script>
const BASE_URL = "<?= rtrim(APP_URL, '/') ?>";
const voterId = <?= $voterId ?>;

// Load profile data on page load
document.addEventListener('DOMContentLoaded', () => {
    loadProfileData();
    loadVotingHistory();
});

function switchTab(tabName) {
    // Hide all tabs
    document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));

    // Show selected tab
    document.getElementById(`tab-${tabName}`).classList.add('active');
    event.target.classList.add('active');
}

function loadProfileData() {
    const url = `${BASE_URL}/backend/api/profile/voter-profile.php?action=get`;
    console.log('Loading profile from:', url);
    fetch(url, {
        credentials: 'include'
    })
        .then(res => {
            console.log('Response status:', res.status);
            console.log('Response headers:', res.headers);
            return res.json();
        })
        .then(data => {
            console.log('Response data:', data);
            if (data.success) {
                const profile = data.profile;
                document.getElementById('fullNameDisplay').textContent = profile.full_name;
                document.getElementById('fullNameEdit').value = profile.full_name;
                document.getElementById('voterIdDisplay').textContent = profile.voter_id;
                document.getElementById('emailDisplay').textContent = profile.email;
                document.getElementById('emailEdit').value = profile.email;
                document.getElementById('nationalIdDisplay').textContent = profile.national_id;
                document.getElementById('nationalIdEdit').value = profile.national_id;
                document.getElementById('phoneDisplay').textContent = profile.phone || 'Not provided';
                document.getElementById('phoneEdit').value = profile.phone || '';
                document.getElementById('dobDisplay').textContent = profile.date_of_birth || 'Not provided';
                document.getElementById('dobEdit').value = profile.date_of_birth || '';
                document.getElementById('addressDisplay').textContent = profile.address || 'Not provided';
                document.getElementById('addressEdit').value = profile.address || '';

                const verified = profile.is_verified ? '✅ Verified' : '⏳ Pending Verification';
                document.getElementById('verificationStatus').innerHTML = verified;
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

    document.getElementById('nationalIdDisplay').style.display = 'none';
    document.getElementById('nationalIdEdit').style.display = 'block';

    document.getElementById('phoneDisplay').style.display = 'none';
    document.getElementById('phoneEdit').style.display = 'block';

    document.getElementById('dobDisplay').style.display = 'none';
    document.getElementById('dobEdit').style.display = 'block';

    document.getElementById('addressDisplay').style.display = 'none';
    document.getElementById('addressEdit').style.display = 'block';

    document.getElementById('editBtn').style.display = 'none';
    document.getElementById('saveBtn').style.display = 'inline-block';
    document.getElementById('cancelBtn').style.display = 'inline-block';
}

function disableEditMode() {
    document.getElementById('fullNameDisplay').style.display = 'block';
    document.getElementById('fullNameEdit').style.display = 'none';

    document.getElementById('emailDisplay').style.display = 'block';
    document.getElementById('emailEdit').style.display = 'none';

    document.getElementById('nationalIdDisplay').style.display = 'block';
    document.getElementById('nationalIdEdit').style.display = 'none';

    document.getElementById('phoneDisplay').style.display = 'block';
    document.getElementById('phoneEdit').style.display = 'none';

    document.getElementById('dobDisplay').style.display = 'block';
    document.getElementById('dobEdit').style.display = 'none';

    document.getElementById('addressDisplay').style.display = 'block';
    document.getElementById('addressEdit').style.display = 'none';

    document.getElementById('editBtn').style.display = 'inline-block';
    document.getElementById('saveBtn').style.display = 'none';
    document.getElementById('cancelBtn').style.display = 'none';
}

function saveProfile() {
    const formData = new FormData();
    formData.append('action', 'update');
    formData.append('full_name', document.getElementById('fullNameEdit').value);
    formData.append('email', document.getElementById('emailEdit').value);
    formData.append('national_id', document.getElementById('nationalIdEdit').value);
    formData.append('phone', document.getElementById('phoneEdit').value);
    formData.append('date_of_birth', document.getElementById('dobEdit').value);
    formData.append('address', document.getElementById('addressEdit').value);

    fetch(`${BASE_URL}/backend/api/profile/voter-profile.php`, {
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

    fetch(`${BASE_URL}/backend/api/profile/voter-profile.php`, {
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

function loadVotingHistory() {
    fetch(`${BASE_URL}/backend/api/profile/voter-voting-history.php`, {
        credentials: 'include'
    })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const history = data.history || [];
                const historyBody = document.getElementById('historyBody');
                const noHistory = document.getElementById('noHistory');

                if (history.length === 0) {
                    historyBody.innerHTML = '';
                    noHistory.style.display = 'block';
                } else {
                    historyBody.innerHTML = history.map(vote => `
                        <tr>
                            <td><strong>${vote.election_title}</strong></td>
                            <td>${vote.election_type}</td>
                            <td><span class="badge ${vote.status === 'active' ? 'badge-active' : 'badge-closed'}">${vote.status}</span></td>
                            <td>${new Date(vote.voted_at).toLocaleString()}</td>
                            <td><span class="badge badge-voted">✓ Voted</span></td>
                        </tr>
                    `).join('');
                    noHistory.style.display = 'none';
                }
            } else {
                showAlert('historyAlert', 'Error loading voting history', 'error');
            }
        })
        .catch(err => {
            console.error(err);
            showAlert('historyAlert', 'Error loading voting history', 'error');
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
