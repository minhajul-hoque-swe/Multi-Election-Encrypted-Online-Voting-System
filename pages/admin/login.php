<?php
require_once __DIR__ . '/../../backend/config.php';
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!empty($_SESSION['admin_login'])) {
    header('Location: dashboard.php');
    exit;
}
$error = htmlspecialchars($_GET['error'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <link rel="stylesheet" href="../../public/css/auth.css">
</head>

<body>
    <div class="admin-login-wrap">
        <div class="admin-card">
            <div class="admin-card-top">
                <div class="icon">⚙️</div>
                <h1>Admin Portal</h1>
                <p class="text-muted text-sm">Election Administration Access</p>
            </div>

            <div id="adminAlert" class="alert <?= $error ? 'alert-err' : '' ?>">
                <?= $error ? '⚠ ' . $error : '' ?>
            </div>

            <div class="field">
                <label for="uname">Username</label>
                <input type="text" id="uname" placeholder="admin" autocomplete="username">
            </div>
            <div class="field">
                <label for="upass">Password</label>
                <input type="password" id="upass" placeholder="••••••••" autocomplete="current-password">
            </div>

            <button class="btn btn-primary btn-full" id="adminBtn" onclick="doAdminLogin()">
                Access Admin Panel →
            </button>
            <a href="../../index.php" class="back-link">← Back to Voter Portal</a>
        </div>
    </div>

    <script>
    window.BASE_URL = "<?= rtrim(APP_URL, "/") ?>";
    </script>
    <script src="../../public/js/auth.js"></script>
</body>

</html>