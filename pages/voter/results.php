<?php
require_once __DIR__ . '/../../backend/config.php';
require_once __DIR__ . '/../../backend/auth/Auth.php';
Auth::requireVoterLogin();
$db   = Database::getInstance()->getConnection();
$stmt = $db->prepare('SELECT * FROM voters WHERE id = ?');
$stmt->execute([$_SESSION['voter_id']]);
$voter = $stmt->fetch();
$init  = strtoupper(mb_substr($voter['full_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Election Results — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <link rel="stylesheet" href="../../public/css/voter.css">
    <style>
        .results-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        .result-election-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            cursor: pointer;
            transition: box-shadow .2s;
        }
        .result-election-card:hover { box-shadow: 0 4px 16px rgba(0,0,0,.08); }
        .result-election-card h4 { margin: 8px 0 4px; font-size: 16px; }
        .result-election-card p  { font-size: 13px; color: var(--muted); margin: 0; }
        .etype {
            font-size: 11px; font-weight: 600; text-transform: uppercase;
            color: var(--primary); letter-spacing: .5px;
        }

        /* result modal */
        .candidate-result {
            display: flex; align-items: center; gap: 14px;
            padding: 12px 0; border-bottom: 1px solid var(--border);
        }
        .candidate-result:last-child { border-bottom: none; }
        .cand-rank {
            width: 28px; height: 28px; border-radius: 50%;
            background: var(--primary); color: #fff;
            display: flex; align-items: center; justify-content: center;
            font-size: 12px; font-weight: 700; flex-shrink: 0;
        }
        .cand-rank.gold   { background: #f59e0b; }
        .cand-rank.silver { background: #94a3b8; }
        .cand-rank.bronze { background: #b45309; }
        .cand-result-info { flex: 1; }
        .cand-result-info h5 { margin: 0 0 2px; font-size: 14px; }
        .cand-result-info p  { margin: 0; font-size: 12px; color: var(--muted); }
        .vote-bar-wrap {
            background: var(--border); border-radius: 99px;
            height: 6px; margin-top: 6px; overflow: hidden;
        }
        .vote-bar { background: var(--primary); height: 100%; border-radius: 99px; transition: width .6s ease; }
        .vote-count { font-weight: 700; font-size: 14px; white-space: nowrap; }

        .winner-banner {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border: 1px solid #f59e0b;
            border-radius: 10px;
            padding: 16px;
            text-align: center;
            margin-bottom: 20px;
        }
        .winner-banner .trophy { font-size: 32px; }
        .winner-banner h4 { margin: 6px 0 2px; font-size: 16px; }
        .winner-banner p  { margin: 0; font-size: 13px; color: #92400e; }
        .total-votes-tag {
            font-size: 12px; color: var(--muted);
            text-align: right; margin-bottom: 12px;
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
        <div class="voter-badge-nav">
            <div class="avatar"><?= $init ?></div>
            <span class="voter-name"><?= htmlspecialchars($voter['full_name']) ?></span>
        </div>
        <a href="dashboard.php" class="btn btn-secondary btn-sm">← Dashboard</a>
        <a href="../../backend/auth/logout.php" class="btn btn-secondary btn-sm">Logout</a>
    </div>
</nav>

<main class="voter-main">
    <div class="section-hdr">
        <h3>📊 Published Results</h3>
        <span id="resultCount"></span>
    </div>

    <div class="results-grid" id="resultsGrid">
        <div class="empty-state">
            <div class="empty-icon">⏳</div>
            <p>Loading results…</p>
        </div>
    </div>
</main>

<!-- Result Detail Modal -->
<div class="modal-overlay" id="resultModal">
    <div class="modal-box" style="max-width:560px">
        <h3 id="resultModalTitle">Election Results</h3>
        <p class="modal-sub" id="resultModalSub"></p>
        <div id="resultModalBody"></div>
        <div class="modal-actions">
            <button class="btn btn-secondary btn-full" onclick="closeResultModal()">Close</button>
        </div>
    </div>
</div>

<script>
window.BASE_URL = "<?= rtrim(APP_URL, '/') ?>";

function esc(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}
function fmtDate(dt) {
    return new Date(dt).toLocaleDateString('en-GB', { day:'numeric', month:'short', year:'numeric' });
}

async function loadPublishedResults() {
    const grid = document.getElementById('resultsGrid');
    try {
        const data = await fetch(window.BASE_URL + '/backend/api/results.php?action=published_elections').then(r => r.json());

        if (!data.length) {
            grid.innerHTML = '<div class="empty-state"><div class="empty-icon">📊</div><p>No results published yet.</p></div>';
            document.getElementById('resultCount').textContent = '';
            return;
        }

        document.getElementById('resultCount').textContent = `(${data.length} published)`;
        grid.innerHTML = data.map(e => `
            <div class="result-election-card" onclick="openResultModal(${e.id}, '${esc(e.title)}')">
                <div class="etype">${esc(e.election_type.replace(/_/g,' '))}</div>
                <h4>${esc(e.title)}</h4>
                <p>Ended: ${fmtDate(e.end_datetime)}</p>
                <button class="btn btn-primary btn-sm" style="margin-top:12px;width:100%">View Results →</button>
            </div>
        `).join('');
    } catch(err) {
        grid.innerHTML = '<div class="empty-state"><p>Failed to load results.</p></div>';
    }
}

async function openResultModal(id, title) {
    document.getElementById('resultModalTitle').textContent = title;
    document.getElementById('resultModalBody').innerHTML    = '<p style="text-align:center;padding:20px;color:var(--muted)">Loading…</p>';
    document.getElementById('resultModal').classList.add('open');

    const data = await fetch(`${window.BASE_URL}/backend/api/results.php?action=election_result&election_id=${id}`).then(r => r.json());

    if (!data.success) {
        document.getElementById('resultModalBody').innerHTML = `<p style="color:var(--danger)">${esc(data.message)}</p>`;
        return;
    }

    const e          = data.election;
    const candidates = data.candidates;
    const total      = parseInt(e.total_votes) || 0;
    const winner     = candidates[0];
    const rankClass  = ['gold','silver','bronze'];

    document.getElementById('resultModalSub').textContent = `${e.election_type.replace(/_/g,' ')} · Ended ${fmtDate(e.end_datetime)}`;

    document.getElementById('resultModalBody').innerHTML = `
        ${winner && winner.vote_count > 0 ? `
        <div class="winner-banner">
            <div class="trophy">🏆</div>
            <h4>${esc(winner.full_name)}</h4>
            <p>${esc(winner.party || 'Independent')} · ${winner.vote_count} votes</p>
        </div>` : ''}

        <div class="total-votes-tag">Total votes cast: <strong>${total}</strong></div>

        ${candidates.map((c, i) => {
            const pct = total > 0 ? Math.round((c.vote_count / total) * 100) : 0;
            return `
            <div class="candidate-result">
                <div class="cand-rank ${rankClass[i] || ''}">${i + 1}</div>
                <div class="cand-result-info">
                    <h5>${esc(c.full_name)} ${c.symbol ? esc(c.symbol) : ''}</h5>
                    <p>${esc(c.party || 'Independent')}</p>
                    <div class="vote-bar-wrap">
                        <div class="vote-bar" style="width:${pct}%"></div>
                    </div>
                </div>
                <div class="vote-count">${c.vote_count} <span style="font-size:11px;color:var(--muted)">(${pct}%)</span></div>
            </div>`;
        }).join('')}
    `;
}

function closeResultModal() {
    document.getElementById('resultModal').classList.remove('open');
}

document.getElementById('resultModal').addEventListener('click', function(e) {
    if (e.target === this) closeResultModal();
});

loadPublishedResults();
</script>
</body>
</html>