<?php
require_once 'backend/config.php';
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!empty($_SESSION['logged_in'])) {
    header('Location: pages/voter/dashboard.php');
    exit;
}
if (!empty($_SESSION['admin_login'])) {
    header('Location: pages/admin/dashboard.php');
    exit;
}
$error = htmlspecialchars($_GET['error'] ?? '');
$success = htmlspecialchars($_GET['success'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Online Voting System — Bangladesh</title>
    <link rel="stylesheet" href="public/css/main.css">
    <link rel="stylesheet" href="public/css/auth.css">
    <!-- BASE_URL must be defined before any script that uses it -->
    <script>
        window.BASE_URL = "<?= rtrim(APP_URL, '/') ?>";
    </script>
</head>

<body class="auth-page">

    <div class="hero">
        <div class="hero-grid"></div>
        <div class="hero-badge">
            <div class="flag"></div>
            <span>People's Republic of Bangladesh</span>
        </div>
        <h1>Your Vote,<br>Your <em>Voice</em>,<br>Secured.</h1>
        <p>A transparent, tamper-proof digital voting platform — every vote encrypted, every result verifiable.</p>
        <div class="features">
            <div class="feat">
                <div class="feat-icon">🔐</div><span>AES-256 end-to-end vote encryption</span>
            </div>
            <div class="feat">
                <div class="feat-icon">🛡️</div><span>SHA-256 chained tamper-evident audit log</span>
            </div>
            <div class="feat">
                <div class="feat-icon">🚫</div><span>Duplicate vote prevention guaranteed</span>
            </div>
            <div class="feat">
                <div class="feat-icon">👁️</div><span>Real-time admin monitoring dashboard</span>
            </div>
            <div class="feat">
                <div class="feat-icon">📱</div><span>Vote from any device, anywhere</span>
            </div>
        </div>
    </div>

    <div class="auth-panel">
        <div class="panel-logo">
            <div class="dot">🗳️</div>
            <span>Secure Online<br>Voting System</span>
        </div>

        <div class="tabs">
            <button class="tab-btn active" data-tab="login" onclick="switchTab('login')">Login</button>
            <button class="tab-btn" data-tab="register" onclick="switchTab('register')">Register</button>
        </div>

        <div id="loginForm" class="form-section active">
            <h2 class="form-title">Welcome Back</h2>
            <p class="form-sub">Sign in with your registered email and password.</p>

            <div id="loginAlert" class="alert"></div>
            <?php if ($error): ?>
                <div class="alert alert-err">⚠ <?= $error ?></div><?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-ok">✓ <?= $success ?></div><?php endif; ?>

            <div class="field">
                <label for="loginEmail">Email Address</label>
                <input type="email" id="loginEmail" placeholder="your@email.com" autocomplete="email">
            </div>
            <div class="field">
                <label for="loginPass">Password</label>
                <input type="password" id="loginPass" placeholder="••••••••" autocomplete="current-password">
            </div>
            <button class="btn btn-primary btn-full" id="loginBtn" onclick="doLogin()">
                Login to My Account →
            </button>
            <div class="admin-link">
                Forgot Password? <a href="pages/auth/forgot-password.php">Reset now →</a>
            </div>
            <div class="divider">or</div>
            <div class="admin-link">
                Election Administrator? <a href="pages/admin/login.php">Admin Portal →</a>
            </div>
            <div class="admin-link" style="margin-top:8px">
                Are you a candidate? <a href="pages/candidate/login.php">Candidate Portal →</a>
            </div>
        </div>

        <div id="registerForm" class="form-section">
            <h2 class="form-title">Create Account</h2>
            <p class="form-sub">Register using your National ID and Voter ID.</p>

            <div id="regAlert" class="alert"></div>

            <div class="grid-2">
                <div class="field">
                    <label>Full Name *</label>
                    <input type="text" id="rName" placeholder="Md. Rahman Ali" autocomplete="name">
                </div>
                <div class="field">
                    <label>Voter ID *</label>
                    <input type="text" id="rVoterId" placeholder="VTR-2024-001">
                </div>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label>Email Address *</label>
                    <input type="email" id="rEmail" placeholder="your@email.com" autocomplete="email">
                </div>
                <div class="field">
                    <label>National ID (NID) *</label>
                    <input type="text" id="rNid" placeholder="1234567890">
                </div>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label>Date of Birth</label>
                    <input type="date" id="rDob">
                </div>
                <div class="field">
                    <label>Phone</label>
                    <input type="tel" id="rPhone" placeholder="01XXXXXXXXX">
                </div>
            </div>
            <div class="grid-2">
                <div class="field">
                    <label>Password * <small class="text-muted">(min 8 chars)</small></label>
                    <input type="password" id="rPass" placeholder="••••••••">
                </div>
                <div class="field">
                    <label>Confirm Password *</label>
                    <input type="password" id="rConfirm" placeholder="••••••••">
                </div>
            </div>
            <button class="btn btn-primary btn-full" id="regBtn" onclick="doRegister()">
                Create My Account →
            </button>
        </div>
    </div>

    <!-- ===== CANDIDATE PROMISES SECTION ===== -->
    <section style="background:#f8fafc; padding:64px 24px; border-top:1px solid #e5e7eb; width:100%;">
        <div style="max-width:1100px; margin:0 auto;">
            <h2 style="font-size:28px; font-family:'Playfair Display',serif; text-align:center; margin-bottom:8px;">
                📣 Candidate Promises
            </h2>
            <p style="text-align:center; color:#6b7280; font-size:15px; margin-bottom:36px;">
                See what candidates are pledging to voters
            </p>
            <div id="publicPostsGrid"
                style="display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:20px;">
                <p style="text-align:center; color:#888; padding:40px 0; grid-column:1/-1">Loading posts…</p>
            </div>
        </div>
    </section>

    <style>
        .pub-post-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, .05);
            transition: transform .2s, box-shadow .2s;
        }

        .pub-post-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 24px rgba(0, 0, 0, .1);
        }

        .pub-post-img {
            width: 100%;
            height: 170px;
            object-fit: cover;
        }

        .pub-post-body {
            padding: 18px;
        }

        .pub-cand-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .pub-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: #667eea;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 18px;
            font-weight: 700;
            flex-shrink: 0;
            overflow: hidden;
        }

        .pub-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 50%;
        }

        .pub-cand-info strong {
            display: block;
            font-size: 14px;
            font-weight: 600;
        }

        .pub-cand-info span {
            font-size: 12px;
            color: #6b7280;
        }

        .pub-post-text {
            font-size: 14px;
            color: #374151;
            line-height: 1.6;
        }

        .pub-post-date {
            font-size: 11px;
            color: #9ca3af;
            margin-top: 10px;
        }
    </style>

    <script>
        (async function loadPublicPosts() {
            const grid = document.getElementById('publicPostsGrid');
            try {
                const posts = await fetch(window.BASE_URL + '/backend/api/candidate_portal.php?action=public_posts')
                    .then(r => r.json());
                if (!Array.isArray(posts) || !posts.length) {
                    grid.innerHTML =
                        '<p style="text-align:center;color:#888;padding:40px 0;grid-column:1/-1">No posts from candidates yet.</p>';
                    return;
                }
                grid.innerHTML = posts.map(p => {
                    const initial = p.full_name.charAt(0).toUpperCase();
                    const avatar = p.profile_picture ?
                        `<div class="pub-avatar"><img src="${window.BASE_URL}/${p.profile_picture}" alt=""></div>` :
                        `<div class="pub-avatar">${initial}</div>`;
                    return `
            <div class="pub-post-card">
                ${p.image_path ? `<img class="pub-post-img" src="${window.BASE_URL}/${p.image_path}" alt="">` : ''}
                <div class="pub-post-body">
                    <div class="pub-cand-row">
                        ${avatar}
                        <div class="pub-cand-info">
                            <strong>${p.full_name}</strong>
                            <span>${p.party ?? 'Independent'} · ${p.election_title}</span>
                        </div>
                    </div>
                    <p class="pub-post-text">${p.content}</p>
                    <p class="pub-post-date">${new Date(p.created_at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}</p>
                </div>
            </div>`;
                }).join('');
            } catch (e) {
                grid.innerHTML =
                    '<p style="text-align:center;color:#888;padding:40px 0;grid-column:1/-1">Could not load posts.</p>';
            }
        })();
    </script>

    <script src="public/js/auth.js"></script>

</body>

</html>