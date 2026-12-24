let selectedElectionId = null;
let selectedCandidateId = null;

function esc(str) {
  const d = document.createElement("div");
  d.appendChild(document.createTextNode(str || ""));
  return d.innerHTML;
}

function fmtDate(dt) {
  return new Date(dt).toLocaleDateString("en-GB", {
    day: "numeric",
    month: "short",
    year: "numeric",
  });
}

// ── Flagged / pending-approval banner ──────────────────────────────────────
function showFlaggedWarning() {
  if (document.getElementById("flaggedBanner")) return; // avoid duplicates

  const banner = document.createElement("div");
  banner.id = "flaggedBanner";
  banner.style.cssText = `
        background:#fff8e1;
        border:1px solid #f9a825;
        border-radius:10px;
        padding:16px 20px;
        margin-bottom:20px;
        display:flex;
        align-items:flex-start;
        gap:12px;
    `;
  banner.innerHTML = `
        <span style="font-size:22px;line-height:1">⚠️</span>
        <div>
            <p style="margin:0;font-weight:600;color:#e65100">Account Pending Admin Approval</p>
            <p style="margin:4px 0 0;font-size:13px;color:#795548">
                Your account has been flagged for review. You can browse elections but
                <strong>cannot cast a vote until an admin approves your account.</strong>
            </p>
        </div>
    `;

  const main = document.querySelector(".voter-main");
  const welcomeBanner = main.querySelector(".welcome-banner");
  main.insertBefore(banner, welcomeBanner.nextSibling);
}

// ── Elections ──────────────────────────────────────────────────────────────
async function loadElections() {
  const grid = document.getElementById("electionsGrid");
  grid.innerHTML =
    '<div class="empty-state"><div class="empty-icon">⏳</div><p>Loading elections…</p></div>';

  try {
    const res = await fetch(
      window.BASE_URL + "/backend/api/vote.php?action=elections",
    );
    const data = await res.json();

    if (!data.length) {
      grid.innerHTML =
        '<div class="empty-state"><div class="empty-icon">🗳️</div><p>No active elections at the moment.</p></div>';
      document.getElementById("electionCount").textContent = "";
      return;
    }

    const now = new Date();
    const active = data.filter((e) => new Date(e.start_datetime) <= now);

    document.getElementById("electionCount").textContent = active.length
      ? `(${active.length} active)`
      : "";

    grid.innerHTML = data
      .map((e) => {
        const isSoon = new Date(e.start_datetime) > now;

        // Only fully approved voters can vote in active elections
        const canVote =
          !isSoon &&
          !e.has_voted &&
          window.IS_VERIFIED &&
          window.IS_ADMIN_APPROVED;

        return `
            <div class="election-card"
                 onclick="${canVote ? `openVoteModal(${e.id},'${esc(e.title)}','${esc(e.election_type)}',${e.has_voted})` : ""}">

                <div class="etype">${esc(e.election_type.replace(/_/g, " "))}</div>
                ${isSoon ? '<span class="badge-soon">🕐 Coming Soon</span>' : ""}
                <h4>${esc(e.title)}</h4>
                <p>${esc(e.description || "Cast your vote in this election.")}</p>

                <div class="card-meta">
                    <div class="meta-item"><strong>${e.candidate_count}</strong><span>Candidates</span></div>
                    <div class="meta-item">
                        <strong>${isSoon ? fmtDate(e.start_datetime) : fmtDate(e.end_datetime)}</strong>
                        <span>${isSoon ? "Opens" : "Closes"}</span>
                    </div>
                    <div class="meta-item"><strong>${e.votes_cast}</strong><span>Votes Cast</span></div>
                </div>

                <button class="btn ${canVote ? "btn-primary" : "btn-secondary"} btn-full" style="margin-top:14px"
                    ${canVote ? "" : "disabled"}>
                    ${
                      isSoon
                        ? "🕐 Coming Soon"
                        : e.has_voted
                          ? "✓ Already Voted"
                          : !window.IS_ADMIN_APPROVED
                            ? "🔒 Awaiting Approval"
                            : "Vote Now →"
                    }
                </button>
            </div>`;
      })
      .join("");
  } catch {
    grid.innerHTML =
      '<div class="empty-state"><p>Failed to load elections. Please refresh.</p></div>';
  }
}

// ── Vote Modal ─────────────────────────────────────────────────────────────
async function openVoteModal(electionId, title, type, hasVoted) {
  if (hasVoted) {
    alert("You have already voted in this election.");
    return;
  }

  if (!window.IS_VERIFIED) {
    document.getElementById("otpModal").classList.add("open");
    sendOtp();
    startOtpTimer();
    return;
  }

  // Block flagged / unapproved voters from voting
  if (!window.IS_ADMIN_APPROVED) {
    showFlaggedWarning();
    alert("Your account is pending admin approval. You cannot vote yet.");
    return;
  }

  selectedElectionId = electionId;
  selectedCandidateId = null;

  document.getElementById("modalTitle").textContent = title;
  document.getElementById("modalSubtitle").textContent =
    type.replace(/_/g, " ") + " · Select one candidate";
  document.getElementById("candidatesList").innerHTML =
    '<p style="text-align:center;color:var(--muted);padding:20px">Loading candidates…</p>';
  document.getElementById("voteReceipt").style.display = "none";
  document.getElementById("voteReceipt").innerHTML = "";
  document.getElementById("modalFooter").style.display = "flex";
  document.getElementById("voteModal").classList.add("open");

  try {
    const res = await fetch(
      `${window.BASE_URL}/backend/api/vote.php?action=candidates&election_id=${electionId}`,
    );
    const data = await res.json();

    if (!data || !data.length) {
      document.getElementById("candidatesList").innerHTML =
        '<p style="text-align:center;color:var(--muted);padding:20px">No candidates found.</p>';
      return;
    }

    document.getElementById("candidatesList").innerHTML = data
      .map(
        (c) => `
            <div class="candidate-item" id="cand_${c.id}" onclick="selectCandidate(${c.id})">
                <div class="cand-avatar">${esc(c.full_name.charAt(0))}</div>
                <div class="cand-info">
                    <h5>${esc(c.full_name)}</h5>
                    <p>${esc(c.party || "Independent")}</p>
                </div>
                <div class="cand-radio"></div>
            </div>
        `,
      )
      .join("");
  } catch {
    document.getElementById("candidatesList").innerHTML =
      '<p style="color:var(--danger);text-align:center;padding:16px">Failed to load candidates.</p>';
  }
}

function selectCandidate(id) {
  document
    .querySelectorAll(".candidate-item")
    .forEach((c) => c.classList.remove("selected"));
  document.getElementById("cand_" + id).classList.add("selected");
  selectedCandidateId = id;
}

function closeVoteModal() {
  document.getElementById("voteModal").classList.remove("open");
  selectedElectionId = null;
  selectedCandidateId = null;
  document.getElementById("candidatesList").style.display = "block";
}

// ── Submit Vote ────────────────────────────────────────────────────────────
async function submitVote() {
  if (!selectedCandidateId) {
    alert("Please select a candidate first.");
    return;
  }
  if (!confirm("Are you sure? Your vote is final and cannot be changed."))
    return;

  const btn = document.getElementById("confirmVoteBtn");
  btn.disabled = true;
  btn.innerHTML = '<span class="spinner"></span>Casting vote…';

  try {
    const res = await fetch(window.BASE_URL + "/backend/api/vote.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "cast_vote",
        election_id: selectedElectionId,
        candidate_id: selectedCandidateId,
      }),
    });
    const data = await res.json();

    if (data.success) {
      document.getElementById("candidatesList").style.display = "none";
      document.getElementById("modalFooter").style.display = "none";
      document.getElementById("voteReceipt").style.display = "block";
      document.getElementById("voteReceipt").innerHTML = `
                <div class="receipt-box">
                    <div class="receipt-icon">✅</div>
                    <h4>Vote Cast Successfully!</h4>
                    <p>Your encrypted vote has been recorded securely.</p>
                    <div class="receipt-hash">Receipt: ${esc(data.receipt)}</div>
                </div>
                <button class="btn btn-primary btn-full" style="margin-top:16px"
                    onclick="window.location.reload()">Return to Dashboard</button>
            `;
    } else {
      alert(data.message);
      btn.disabled = false;
      btn.innerHTML = "Cast My Vote →";
    }
  } catch {
    alert("Network error. Please try again.");
    btn.disabled = false;
    btn.innerHTML = "Cast My Vote →";
  }
}

// ── Init ───────────────────────────────────────────────────────────────────
document.addEventListener("DOMContentLoaded", () => {
  document.getElementById("voteModal").addEventListener("click", function (e) {
    if (e.target === this) closeVoteModal();
  });

  // Show flagged warning immediately if voter is verified but not yet admin-approved
  if (window.IS_VERIFIED && !window.IS_ADMIN_APPROVED) {
    showFlaggedWarning();
  }

  loadElections();
});

// ── OTP ────────────────────────────────────────────────────────────────────
function openOtpModal() {
  document.getElementById("otpModal").classList.add("open");
  sendOtp();
  startOtpTimer();
}

function closeOtpModal() {
  document.getElementById("otpModal").classList.remove("open");
}

function sendOtp() {
  fetch(window.BASE_URL + "/backend/otp/send_otp.php");
}

function getOtp() {
  return [...document.querySelectorAll(".otp-inputs input")]
    .map((i) => i.value)
    .join("");
}

function verifyOtp() {
  const otp = getOtp();

  fetch(window.BASE_URL + "/backend/otp/verify_otp.php", {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body: "otp=" + otp,
  })
    .then((res) => res.text())
    .then((result) => {
      if (result === "success") {
        // Auto-approved (no flags) — voter can vote right away
        window.IS_VERIFIED = true;
        window.IS_ADMIN_APPROVED = true;
        document.getElementById("otpModal").classList.remove("open");
        const verifyBox = document.querySelector(".verify-box");
        if (verifyBox) verifyBox.style.display = "none";

        alert("Email verified! Your account is now active. You can vote.");
        loadElections();
      } else if (result === "flagged") {
        // Email verified but flagged — awaiting admin approval
        window.IS_VERIFIED = true;
        window.IS_ADMIN_APPROVED = false;
        document.getElementById("otpModal").classList.remove("open");
        showFlaggedWarning();
        alert(
          "Email verified! However your account has been flagged and requires admin approval before you can vote.",
        );
        loadElections(); // refresh cards to show 🔒 state
      } else if (result === "expired") {
        alert("OTP has expired. Please request a new one.");
      } else if (result === "invalid") {
        alert("Invalid OTP. Please check and try again.");
      } else {
        alert("Verification failed. Please try again.");
      }
    });
}

function startOtpTimer() {
  let time = 120;
  const el = document.getElementById("otpTimer");

  const t = setInterval(() => {
    time--;
    el.innerText = time;
    if (time <= 0) clearInterval(t);
  }, 1000);
}
