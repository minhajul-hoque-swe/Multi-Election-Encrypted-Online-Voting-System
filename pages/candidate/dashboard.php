<?php
require_once __DIR__ . '/../../backend/config.php';
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (empty($_SESSION['candidate_id'])) {
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Candidate Dashboard — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <style>
        body {
            min-height: 100vh;
            background: var(--bg);
        }

        .cand-nav {
            background: #fff;
            border-bottom: 1px solid var(--border);
            height: 62px;
            padding: 0 32px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .06);
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-family: 'Playfair Display', serif;
            font-size: 17px;
            font-weight: 700;
        }

        .nav-right {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .nav-name {
            font-size: 13px;
            color: var(--muted);
        }

        .btn-logout {
            padding: 7px 16px;
            background: rgba(197, 48, 48, .1);
            border: 1px solid rgba(197, 48, 48, .3);
            border-radius: 7px;
            color: #e53e3e;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
            transition: background .2s;
            text-decoration: none;
        }

        .btn-logout:hover {
            background: rgba(197, 48, 48, .22);
        }

        .main {
            max-width: 900px;
            margin: 0 auto;
            padding: 32px 24px;
        }

        /* Profile Header */
        .profile-header {
            background: linear-gradient(135deg, var(--deep), var(--mid));
            border-radius: 16px;
            padding: 32px;
            display: flex;
            align-items: center;
            gap: 24px;
            margin-bottom: 32px;
            flex-wrap: wrap;
        }

        .profile-pic-wrap {
            position: relative;
            flex-shrink: 0;
        }

        .profile-pic {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            border: 3px solid rgba(255, 255, 255, .4);
            background: rgba(255, 255, 255, .2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 36px;
            font-weight: 700;
            color: #fff;
            overflow: hidden;
        }

        .profile-pic img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
        }

        .upload-overlay {
            position: absolute;
            bottom: 0;
            right: 0;
            background: var(--gold);
            border-radius: 50%;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 14px;
            border: 2px solid #fff;
        }

        .profile-info h2 {
            color: #fff;
            font-size: 22px;
            margin-bottom: 4px;
        }

        .profile-info p {
            color: rgba(255, 255, 255, .7);
            font-size: 14px;
        }

        /* Section */
        .section-hdr {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .section-hdr h3 {
            font-size: 18px;
        }

        /* Post form */
        .post-form {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 28px;
        }

        .post-form textarea {
            width: 100%;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 14px;
            font-size: 14px;
            font-family: inherit;
            resize: vertical;
            min-height: 100px;
            transition: border-color .2s, box-shadow .2s;
        }

        .post-form textarea:focus {
            outline: none;
            border-color: var(--mid);
            box-shadow: 0 0 0 3px rgba(102, 126, 234, .12);
        }

        .form-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 12px;
            flex-wrap: wrap;
        }

        .file-label {
            padding: 8px 16px;
            border: 1px dashed var(--border);
            border-radius: 7px;
            font-size: 13px;
            color: var(--muted);
            cursor: pointer;
            transition: border-color .2s, color .2s;
        }

        .file-label:hover {
            border-color: var(--mid);
            color: var(--mid);
        }

        #imgPreview {
            max-height: 60px;
            border-radius: 6px;
            display: none;
        }

        .btn-post {
            margin-left: auto;
            padding: 9px 22px;
            background: var(--deep);
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
            transition: background .2s, transform .15s;
        }

        .btn-post:hover {
            background: var(--mid);
            transform: translateY(-1px);
        }

        /* Posts */
        .posts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 16px;
        }

        .post-card {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
        }

        .post-card img {
            width: 100%;
            height: 160px;
            object-fit: cover;
        }

        .post-card-body {
            padding: 16px;
        }

        .post-card-body p {
            font-size: 14px;
            color: var(--ink);
            line-height: 1.6;
            margin-bottom: 10px;
        }

        .post-card-date {
            font-size: 11px;
            color: var(--muted);
        }

        .empty-posts {
            text-align: center;
            padding: 48px 20px;
            color: var(--muted);
            font-size: 14px;
        }

        .alert-success {
            background: #f0fff4;
            border: 1px solid #c6f6d5;
            color: #276749;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .alert-error {
            background: #fff5f5;
            border: 1px solid #fed7d7;
            color: #c53030;
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 12px;
        }

        @media(max-width:640px) {
            .cand-nav {
                padding: 0 16px;
            }

            .main {
                padding: 20px 14px;
            }

            .profile-header {
                padding: 22px;
                gap: 16px;
            }

            .posts-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

    <nav class="cand-nav">
        <div class="nav-brand">🎖️ Candidate Portal</div>
        <div class="nav-right">
            <span class="nav-name" id="navName"></span>
            <a class="btn-logout" onclick="logout()">🚪 Logout</a>
        </div>
    </nav>

    <main class="main">

        <div class="profile-header">
            <div class="profile-pic-wrap">
                <div class="profile-pic" id="avatarCircle">
                    <span id="avatarInitial"></span>
                </div>
                <div class="upload-overlay" onclick="document.getElementById('photoInput').click()"
                    title="Change photo">📷</div>
                <input type="file" id="photoInput" accept="image/*" style="display:none" onchange="uploadPhoto(this)">
            </div>
            <div class="profile-info">
                <h2 id="candName">Loading…</h2>
                <p id="candParty"></p>
            </div>
        </div>

        <div class="section-hdr">
            <h3>📝 Create New Post</h3>
        </div>
        <div class="post-form">
            <div id="postAlert"></div>
            <textarea id="postContent" placeholder="Share your promises and plans with voters…"></textarea>
            <div class="form-row">
                <label class="file-label" for="postImage">📎 Attach Image</label>
                <input type="file" id="postImage" accept="image/*" style="display:none" onchange="previewImg(this)">
                <img id="imgPreview" alt="preview">
                <button class="btn-post" onclick="submitPost()">Publish Post →</button>
            </div>
        </div>

        <div class="section-hdr" style="margin-top:8px">
            <h3>📋 Your Posts</h3>
            <span id="postCount" style="font-size:13px;color:var(--muted)"></span>
        </div>
        <div class="posts-grid" id="postsGrid">
            <div class="empty-posts">Loading…</div>
        </div>

    </main>

    <script>
        const BASE_URL = "<?= rtrim(APP_URL, '/') ?>";

        async function loadMe() {
            try {
                const res = await fetch(BASE_URL + '/backend/api/candidate_portal.php?action=me');
                const data = await res.json();
                if (!data.success) {
                    window.location.href = 'login.php';
                    return;
                }

                const c = data.candidate;
                document.getElementById('navName').textContent = c.full_name;
                document.getElementById('candName').textContent = c.full_name;
                document.getElementById('candParty').textContent = c.party ? '🏛️ ' + c.party : '';
                document.getElementById('avatarInitial').textContent = c.full_name.charAt(0).toUpperCase();

                if (c.profile_picture) {
                    document.getElementById('avatarCircle').innerHTML =
                        `<img src="${BASE_URL}/${c.profile_picture}" alt="profile">`;
                }
                renderPosts(data.posts);
            } catch {
                window.location.href = 'login.php';
            }
        }

        function renderPosts(posts) {
            const grid = document.getElementById('postsGrid');
            document.getElementById('postCount').textContent = posts.length ? `(${posts.length})` : '';
            if (!posts.length) {
                grid.innerHTML = '<div class="empty-posts">No posts yet. Create your first post above!</div>';
                return;
            }
            grid.innerHTML = posts.map(p => `
        <div class="post-card">
            ${p.image_path ? `<img src="${BASE_URL}/${p.image_path}" alt="">` : ''}
            <div class="post-card-body">
                <p>${esc(p.content)}</p>
                <span class="post-card-date">🕐 ${new Date(p.created_at).toLocaleString()}</span>
            </div>
        </div>
    `).join('');
        }

        function esc(str) {
            const d = document.createElement('div');
            d.appendChild(document.createTextNode(str || ''));
            return d.innerHTML;
        }

        function previewImg(input) {
            const prev = document.getElementById('imgPreview');
            if (input.files && input.files[0]) {
                prev.src = URL.createObjectURL(input.files[0]);
                prev.style.display = 'block';
            }
        }

        async function submitPost() {
            const content = document.getElementById('postContent').value.trim();
            if (!content) {
                showPostAlert('Please write something before posting.', 'error');
                return;
            }

            const fd = new FormData();
            fd.append('content', content);
            const imgFile = document.getElementById('postImage').files[0];
            if (imgFile) fd.append('image', imgFile);

            const res = await fetch(BASE_URL + '/backend/api/candidate_portal.php?action=create_post', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();

            if (data.success) {
                showPostAlert('Post published successfully! ✅', 'success');
                document.getElementById('postContent').value = '';
                document.getElementById('postImage').value = '';
                document.getElementById('imgPreview').style.display = 'none';
                loadMe();
            } else {
                showPostAlert(data.message, 'error');
            }
        }

        async function uploadPhoto(input) {
            if (!input.files[0]) return;
            const fd = new FormData();
            fd.append('photo', input.files[0]);
            const res = await fetch(BASE_URL + '/backend/api/candidate_portal.php?action=upload_profile', {
                method: 'POST',
                body: fd
            });
            const data = await res.json();
            if (data.success) {
                document.getElementById('avatarCircle').innerHTML =
                    `<img src="${BASE_URL}/${data.path}?t=${Date.now()}" alt="profile">`;
            }
        }

        async function logout() {
            await fetch(BASE_URL + '/backend/api/candidate_portal.php?action=logout');
            window.location.href = 'login.php';
        }

        function showPostAlert(msg, type) {
            const el = document.getElementById('postAlert');
            el.innerHTML = `<div class="alert-${type}">${msg}</div>`;
            if (type === 'success') setTimeout(() => el.innerHTML = '', 4000);
        }

        loadMe();
    </script>
</body>

</html>