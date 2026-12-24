<?php
require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/auth/Auth.php';
Auth::requireVoterLogin();
$db = Database::getInstance()->getConnection();
$stmt = $db->prepare('SELECT * FROM voters WHERE id = ?');
$stmt->execute([$_SESSION['voter_id']]);
$voter = $stmt->fetch();
$stmt = $db->prepare("
    SELECT COUNT(*) 
    FROM votes 
    WHERE voter_token = ?
");

$hasVoted = false;

$stmtElections = $db->query("SELECT id FROM elections");
$electionIds = $stmtElections->fetchAll(PDO::FETCH_COLUMN);

foreach ($electionIds as $electionId) {
    $token = hash('sha256', $_SESSION['voter_id'] . $electionId . ENCRYPTION_KEY);
    $stmt->execute([$token]);
    if ($stmt->fetchColumn() > 0) {
        $hasVoted = true;
        break;
    }
}
$init = strtoupper(mb_substr($voter['full_name'], 0, 1));
$firstName = htmlspecialchars(explode(' ', $voter['full_name'])[0]);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Voter Dashboard — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <link rel="stylesheet" href="../../public/css/voter.css">
</head>

<body class="voter-page">


    <nav class="voter-nav">
        <div class="nav-brand">
            <div class="brand-icon">🗳️</div>
            <span>Secure Voting System</span>
        </div>
        <div class="nav-right">
            <button class="voter-badge-nav" onclick="window.location.href='profile.php'">
                <div class="avatar"><?= $init ?></div>
                <span class="voter-name"><?= htmlspecialchars($voter['full_name']) ?></span>
            </button>
            <a href="../../backend/auth/logout.php" class="btn btn-secondary btn-sm">Logout</a>
        </div>
    </nav>


    <main class="voter-main">

        <?php if (!$voter['email_verified']): ?>
            <div class="verify-box">
                <h3>🔐 Account Not Verified</h3>
                <p>You must verify your email before voting.</p>
                <button class="btn btn-primary" onclick="openOtpModal()">
                    Verify Now
                </button>
            </div>

        <?php elseif (!$voter['is_admin_approved']): ?>
            <div class="verify-box" style="border-color:#ff9800">
                <h3>⏳ Pending Admin Review</h3>
                <p>Your email is verified. Waiting for admin approval.</p>
            </div>
        <?php endif; ?>

        <div class="welcome-banner">
            <div>
                <h2>Welcome, <?= $firstName ?>!</h2>
                <p>
                    Voter ID: <?= htmlspecialchars($voter['voter_id']) ?>
                    &nbsp;·&nbsp;
                    <?= htmlspecialchars($voter['email']) ?>
                </p>
            </div>
            <?php if ($hasVoted): ?>
                <div class="vote-status status-voted">✓ Vote Cast</div>
            <?php else: ?>
                <div class="vote-status status-not-voted">⚪ Not Voted Yet</div>
            <?php endif; ?>
        </div>


        <div class="section-hdr">
            <h3>Active Elections</h3>
            <span id="electionCount"></span>
        </div>
        <div class="elections-grid" id="electionsGrid">
            <div class="empty-state">
                <div class="empty-icon">⏳</div>
                <p>Loading elections…</p>
            </div>
        </div>

        <!-- Results Section -->
        <div class="section-hdr" style="margin-top:32px">
            <h3>📊 Election Results</h3>
        </div>
        <div id="resultsPreview" style="margin-bottom:24px">
            <p style="color:var(--muted);font-size:14px">Loading published results…</p>
        </div>

    </main>


    <div class="modal-overlay" id="voteModal">
        <div class="modal-box">
            <h3 id="modalTitle">Cast Your Vote</h3>
            <p class="modal-sub" id="modalSubtitle"></p>

            <div id="candidatesList"></div>
            <div id="voteReceipt" style="display:none"></div>

            <div class="modal-actions" id="modalFooter">
                <button class="btn btn-secondary" style="flex:1" onclick="closeVoteModal()">Cancel</button>
                <button class="btn btn-primary" style="flex:2" id="confirmVoteBtn" onclick="submitVote()">Cast My Vote
                    →</button>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="otpModal">
        <div class="modal-box">

            <h3>Verify Your Account</h3>
            <p>Enter the 6-digit OTP sent to your email</p>

            <div class="otp-inputs">
                <input maxlength="1">
                <input maxlength="1">
                <input maxlength="1">
                <input maxlength="1">
                <input maxlength="1">
                <input maxlength="1">
            </div>

            <p style="text-align:center;">
                Resend in <span id="otpTimer">120</span>s
            </p>

            <div class="modal-actions">
                <button class="btn btn-secondary" onclick="closeOtpModal()">Close</button>
                <button class="btn btn-primary" onclick="verifyOtp()">Verify</button>
            </div>

        </div>
    </div>

    <script>
        window.BASE_URL = "<?= rtrim(APP_URL, "/") ?>";
    </script>


    <script>
        window.IS_VERIFIED = <?= $voter['is_verified'] ? 'true' : 'false' ?>;
    </script>
    <script>
        window.IS_ADMIN_APPROVED = <?= $voter['is_admin_approved'] ? 'true' : 'false' ?>;
    </script>

    <script src="../../public/js/voter.js"></script>


    <script>
        async function loadResultsPreview() {
            const el = document.getElementById('resultsPreview');
            try {
                const data = await fetch(window.BASE_URL + '/backend/api/results.php?action=published_elections').then(
                    r => r.json());
                if (!data.length) {
                    el.innerHTML = '<p style="color:var(--muted);font-size:14px">No results published yet.</p>';
                    return;
                }
                el.innerHTML = `
            <div style="background:var(--card);border:1px solid var(--border);border-radius:12px;padding:20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px">
                <div>
                    <p style="margin:0;font-weight:600">${data.length} election result${data.length > 1 ? 's' : ''} published</p>
                    <p style="margin:4px 0 0;font-size:13px;color:var(--muted)">Click below to view the full breakdown</p>
                </div>
                <a href="results.php" class="btn btn-primary">View Results →</a>
            </div>
        `;
            } catch (e) {
                el.innerHTML = '';
            }
        }
        loadResultsPreview();
    </script>
</body>

</html>