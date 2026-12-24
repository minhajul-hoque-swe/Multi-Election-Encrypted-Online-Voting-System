/* ============================================================
   ADMIN.JS — Role-aware admin dashboard
   Roles: super_admin | election_admin | election_manager | observer
   ============================================================ */

// ---- Role flags (populated from PHP-injected window vars) ----
const ROLE = window.ADMIN_ROLE || "";
const CAN_MANAGE_EL = window.CAN_MANAGE_ELECTIONS !== false;
const CAN_VIEW_AUDIT = window.CAN_VIEW_AUDIT_LOGS !== false;
const CAN_MANAGE_USERS = window.CAN_MANAGE_USERS !== false;
const CAN_MANAGE_OBS = window.CAN_MANAGE_OBSERVERS !== false;
const CAN_DELETE_CANDS = window.CAN_DELETE_CANDIDATES !== false;
const CAN_APPROVE_VOTERS = window.CAN_APPROVE_VOTERS !== false;
const CAN_FLAG_VOTERS = window.CAN_FLAG_VOTERS !== false;
const CAN_BAN_VOTERS = window.CAN_BAN_VOTERS !== false;
const CAN_PAUSE_ELECTIONS = window.CAN_PAUSE_ELECTIONS !== false;
const IS_OBSERVER = ROLE === "observer";
const IS_EL_MANAGER = ROLE === "election_manager";

// ---- Helpers ----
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
function fmtDateTime(dt) {
  return new Date(dt).toLocaleString("en-GB");
}

async function fetchJson(url, options = {}) {
  const res = await fetch(url, {
    credentials: "same-origin",
    headers: { Accept: "application/json" },
    ...options,
  });
  if (!res.ok) {
    const body = await res.text();
    throw new Error(
      `Fetch failed ${res.status} ${res.statusText}: ${body.slice(0, 300)}`,
    );
  }
  return await res.json();
}

// ---- Section navigation ----
function showSection(name, el) {
  const fallback = window.ADMIN_ROLE === "observer" ? "voters" : "dashboard";
  if (name === "audit" && !CAN_VIEW_AUDIT) name = fallback;
  if (name === "elections" && !CAN_MANAGE_EL) name = fallback;
  if (name === "users" && !(CAN_MANAGE_USERS || CAN_MANAGE_OBS))
    name = fallback;

  const section = document.getElementById("section-" + name);
  if (!section) return;

  document
    .querySelectorAll(".admin-section")
    .forEach((s) => (s.style.display = "none"));
  document
    .querySelectorAll(".nav-item")
    .forEach((n) => n.classList.remove("active"));
  section.style.display = "block";
  if (el) el.classList.add("active");
  document.getElementById("pageTitle").textContent = el
    ? el.querySelector(".nav-label-text")?.textContent || name
    : name;

  const loaders = {
    dashboard: loadStats,
    elections: loadElections,
    voters: loadVoters,
    audit: loadAuditLogs,
    users: loadAdmins,
  };
  if (loaders[name]) {
    loaders[name]().catch((err) => {
      console.error("Dashboard loader failed:", err);
      const section = document.getElementById("section-" + name);
      if (section) {
        const errMsg = document.createElement("div");
        errMsg.className = "alert alert-err";
        errMsg.textContent =
          "Unable to load data. Refresh the page or try again.";
        section.prepend(errMsg);
      }
    });
  }
}

// ---- Modal helpers ----
function openModal(id) {
  document.getElementById(id).classList.add("open");
}
function closeModal(id) {
  document.getElementById(id).classList.remove("open");
}

// ---- Alert helpers ----
function showAlert(id, msg, type) {
  const el = document.getElementById(id);
  if (!el) return;
  el.className = `alert alert-${type}`;
  el.innerHTML = (type === "err" ? "⚠ " : "✓ ") + esc(msg);
}
function clearAlert(id) {
  const el = document.getElementById(id);
  if (el) {
    el.className = "alert";
    el.innerHTML = "";
  }
}

// ============================================================
// DASHBOARD STATS
// ============================================================
async function loadStats() {
  const data = await fetchJson(
    window.BASE_URL +
      "/backend/admin/election-admin.php?action=dashboard_stats",
  );

  if (document.getElementById("stat-verified")) {
    document.getElementById("stat-verified").textContent = data.verified_count;
    document.getElementById("stat-unverified").textContent =
      data.unverified_count;
    document.getElementById("stat-rejected").textContent = data.rejected_count;
    document.getElementById("stat-live").textContent = data.live_voter_count;
  } else {
    document.getElementById("stat-elections").textContent =
      data.total_elections;
    document.getElementById("stat-active").textContent = data.active_elections;
    document.getElementById("stat-voters").textContent = data.total_voters;

    const pct =
      data.total_voters > 0
        ? Math.round((data.voted_count / data.total_voters) * 100)
        : 0;
    document.getElementById("stat-turnout").textContent = pct + "%";
    document.getElementById("turnoutBar").style.width = pct + "%";
  }

  const alertEl = document.getElementById("unverifiedAlert");
  if (alertEl && data.unverified_old > 0) {
    alertEl.style.display = "flex";
    alertEl.className = "alert alert-warning";
    alertEl.innerHTML = `⚠ <strong>${data.unverified_old}</strong> unverified voter account(s) registered over 12 hours ago.
            <button class="btn btn-sm btn-danger" style="margin-left:auto" onclick="removeUnverifiedVoters()">Remove Now</button>`;
  } else if (alertEl) {
    alertEl.style.display = "none";
  }

  const tbody = document.getElementById("recentLogsBody");
  if (tbody) {
    tbody.innerHTML =
      (data.recent_logs || [])
        .map(
          (l) => `
            <tr>
                <td><span class="log-tag">${esc(l.event_type)}</span></td>
                <td>${esc(l.actor_email || l.actor_type)}</td>
                <td>${esc(l.description)}</td>
                <td class="text-muted text-sm">${fmtDateTime(l.created_at)}</td>
            </tr>
        `,
        )
        .join("") ||
      '<tr><td colspan="4" style="text-align:center;color:var(--muted);padding:20px">No activity yet.</td></tr>';
  }
}

// ============================================================
// ELECTIONS
// ============================================================
async function loadElections() {
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php?action=get_elections",
  );

  document.getElementById("electionsBody").innerHTML =
    data
      .map(
        (e) => `
        <tr ${!CAN_MANAGE_EL ? `onclick="openCandidatesModal(${e.id}, '${esc(e.title)}')" style="cursor:pointer"` : ""}>
            <td><strong>${esc(e.title)}</strong></td>
            <td class="text-sm">${esc(e.election_type)}</td>
            <td><span class="pill pill-${e.status}">${e.status}</span></td>
            <td>${e.votes_cast}</td>
            <td class="text-sm text-muted">${fmtDate(e.end_datetime)}</td>

            ${
              CAN_MANAGE_EL
                ? `
            <td>
                <div style="display:flex;gap:6px;flex-wrap:wrap">
                    ${e.status === "draft" ? `<button class="btn btn-sm btn-primary" onclick="changeStatus(${e.id},'active')">Activate</button>` : ""}
                    ${
                      e.status === "active"
                        ? `
                        ${CAN_PAUSE_ELECTIONS ? `<button class="btn btn-sm btn-warning" onclick="changeStatus(${e.id},'paused')">Pause</button>` : ""}
                        <button class="btn btn-sm btn-danger" onclick="changeStatus(${e.id},'closed')">Close</button>
                    `
                        : ""
                    }
                    ${e.status === "paused" ? `<button class="btn btn-sm btn-primary" onclick="changeStatus(${e.id},'active')">Resume</button>` : ""}
                    ${
                      e.status === "closed" && !e.is_result_published
                        ? `<button class="btn btn-sm btn-secondary" onclick="publishResults(${e.id})">Publish Results</button>`
                        : ""
                    }
                    ${e.is_result_published ? '<span style="color:var(--ok);font-size:12px;font-weight:600">✓ Published</span>' : ""}
                    <button class="btn btn-sm btn-secondary" onclick="openCandidatesModal(${e.id},'${esc(e.title)}')">Candidates</button>
                </div>
            </td>`
                : ""
            }
        </tr>
    `,
      )
      .join("") ||
    '<tr><td colspan="6" style="text-align:center;color:var(--muted);padding:20px">No elections found.</td></tr>';
}

async function changeStatus(id, status) {
  if (!CAN_MANAGE_EL) return;
  if (!confirm(`Change election status to "${status}"?`)) return;
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "update_status",
        election_id: id,
        status,
      }),
    },
  );
  alert(data.message);
  if (data.success) loadElections();
}

async function publishResults(id) {
  if (!CAN_MANAGE_EL) return;
  if (!confirm("Publish results? Voters will be able to see them.")) return;
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "publish_results", election_id: id }),
    },
  );
  alert(data.message);
  if (data.success) loadElections();
}

function openCreateElection() {
  if (!CAN_MANAGE_EL) return;
  clearAlert("createElAlert");
  openModal("createElModal");
}

async function submitCreateElection() {
  clearAlert("createElAlert");
  const body = {
    action: "create_election",
    title: document.getElementById("elTitle").value.trim(),
    description: document.getElementById("elDesc").value.trim(),
    election_type: document.getElementById("elType").value,
    start_datetime: document.getElementById("elStart").value,
    end_datetime: document.getElementById("elEnd").value,
  };
  if (!body.title || !body.start_datetime || !body.end_datetime) {
    showAlert(
      "createElAlert",
      "Title, start and end date are required.",
      "err",
    );
    return;
  }
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    },
  );
  if (data.success) {
    closeModal("createElModal");
    loadElections();
  } else showAlert("createElAlert", data.message, "err");
}

// ============================================================
// CANDIDATES
// ============================================================
let activeCandidateElectionId = null;

async function openCandidatesModal(electionId, title) {
  activeCandidateElectionId = electionId;
  document.getElementById("candModalTitle").textContent =
    "Candidates — " + title;
  clearAlert("candAlert");
  openModal("candidatesModal");
  await loadCandidates();
}

async function loadCandidates() {
  const data = await fetchJson(
    `${window.BASE_URL}/backend/api/candidates.php?action=list&election_id=${activeCandidateElectionId}`,
  );
  const tbody = document.getElementById("candidatesBody");
  tbody.innerHTML =
    (data.candidates || [])
      .map(
        (c) => `
        <tr>
            <td><strong>${esc(c.full_name)}</strong></td>
            <td>${esc(c.party || "—")}</td>
            <td>${esc(c.symbol || "—")}</td>
            <td><span class="pill ${c.is_active ? "pill-active" : "pill-closed"}">${c.is_active ? "Active" : "Inactive"}</span></td>
            ${
              CAN_DELETE_CANDS
                ? `
            <td><button class="btn btn-sm btn-danger" onclick="deleteCandidate(${c.id})">Remove</button></td>
            `
                : "<td>—</td>"
            }
        </tr>
    `,
      )
      .join("") ||
    '<tr><td colspan="5" style="text-align:center;color:var(--muted);padding:16px">No candidates yet.</td></tr>';
}

async function submitAddCandidate() {
  if (!CAN_MANAGE_EL) return;
  clearAlert("candAlert");

  const name = document.getElementById("candName").value.trim();
  const email = document.getElementById("candEmail").value.trim();
  const passcode = document.getElementById("candPasscode").value.trim();

  if (!name) {
    showAlert("candAlert", "Candidate name is required.", "err");
    return;
  }
  if (!email) {
    showAlert("candAlert", "Email address is required.", "err");
    return;
  }
  if (!passcode) {
    showAlert("candAlert", "Passcode is required.", "err");
    return;
  }

  const body = {
    action: "add",
    election_id: activeCandidateElectionId,
    full_name: name,
    party: document.getElementById("candParty").value.trim(),
    symbol: document.getElementById("candSymbol").value.trim(),
    bio: document.getElementById("candBio").value.trim(),
    email,
    passcode,
  };

  const data = await fetchJson(
    window.BASE_URL + "/backend/api/candidates.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    },
  );

  if (data.success) {
    showAlert("candAlert", data.message, "ok");
    [
      "candName",
      "candParty",
      "candSymbol",
      "candBio",
      "candEmail",
      "candPasscode",
    ].forEach((id) => {
      const el = document.getElementById(id);
      if (el) el.value = "";
    });
    await loadCandidates();
  } else {
    showAlert("candAlert", data.message, "err");
  }
}

async function deleteCandidate(id) {
  if (!CAN_DELETE_CANDS) {
    alert("Permission denied.");
    return;
  }
  if (!confirm("Remove this candidate?")) return;
  const data = await fetchJson(
    window.BASE_URL + "/backend/api/candidates.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "delete", id }),
    },
  );
  alert(data.message);
  if (data.success) await loadCandidates();
}

// ============================================================
// VOTERS
// ============================================================
async function loadVoters() {
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php?action=get_voters",
  );
  const visible = IS_OBSERVER
    ? data.filter((v) => !v.is_verified || v.is_rejected || v.is_banned)
    : data;

  document.getElementById("votersBody").innerHTML =
    visible
      .map((v) => {
        const isOldUnverified = !v.is_verified && v.hours_registered >= 12;

        // Flagged = OTP done + has suspicious flags + not yet admin-approved
        const isFlaggedPending =
          v.email_verified &&
          !v.is_verified &&
          !v.is_rejected &&
          !v.is_banned &&
          v.suspicious_flags > 0;

        // ── Status label ──────────────────────────────────────────
        const status = v.is_banned
          ? "🚫 Banned"
          : v.is_rejected
            ? "❌ Rejected"
            : isFlaggedPending
              ? '<span style="color:#e65100;font-weight:600">⚠️ Flagged – Pending Approval</span>'
              : v.is_admin_approved
                ? "✅ Approved"
                : v.email_verified
                  ? "📧 Email Verified"
                  : "⏳ Awaiting OTP";

        // ── Action buttons ────────────────────────────────────────
        const actions = [];

        if (
          v.email_verified &&
          !v.is_verified &&
          !v.is_rejected &&
          !v.is_banned &&
          v.suspicious_flags > 0
        ) {
          if (CAN_APPROVE_VOTERS) {
            actions.push(
              `<button class="btn btn-sm btn-ok" onclick="approveVoter(${v.id})">✓ Approve</button>`,
            );
            actions.push(
              `<button class="btn btn-sm btn-danger" onclick="rejectVoter(${v.id})">Reject</button>`,
            );
          }
        }
        if (
          !v.email_verified &&
          !v.is_verified &&
          !v.is_rejected &&
          !v.is_banned
        ) {
          actions.push(
            `<span class="text-muted" style="font-size:12px">⏳ Awaiting OTP</span>`,
          );
          actions.push(
            `<button class="btn btn-sm btn-danger" onclick="rejectVoter(${v.id})">Reject</button>`,
          );
        }

        // Observers can reject voters unverified 12+ hours
        if (
          IS_OBSERVER &&
          !v.is_verified &&
          !v.is_rejected &&
          isOldUnverified
        ) {
          actions.push(
            `<button class="btn btn-sm btn-danger" onclick="rejectVoter(${v.id})" title="Auto-reject aged unverified voter">Reject (12h+)</button>`,
          );
        }

        if (CAN_FLAG_VOTERS && !v.is_banned && !v.is_rejected) {
          actions.push(
            `<button class="btn btn-sm btn-secondary" onclick="flagVoter(${v.id})">Flag</button>`,
          );
        }
        if (v.suspicious_flags >= 2 && !v.is_banned && CAN_BAN_VOTERS) {
          actions.push(
            `<button class="btn btn-sm btn-danger" onclick="banVoter(${v.id})">Ban</button>`,
          );
        }
        if (v.is_banned && CAN_BAN_VOTERS) {
          actions.push(
            `<button class="btn btn-sm btn-ok" onclick="unbanVoter(${v.id})">Unban</button>`,
          );
        }

        return `
        <tr style="${isFlaggedPending ? "background:#fff8e1" : isOldUnverified ? "background:#fff5f5" : ""}">
            <td>
                ${esc(v.full_name)}
                ${isOldUnverified ? '<br><span style="color:var(--danger);font-size:11px">⚠ Old unverified</span>' : ""}
                ${isFlaggedPending ? '<br><span style="color:#e65100;font-size:11px">🚩 Flagged account</span>' : ""}
            </td>
            <td style="font-family:monospace;font-size:12px">${esc(v.voter_id)}</td>
            <td>${esc(v.email)}</td>
            <td>${status}</td>
            <td>${v.suspicious_flags || 0}</td>
            <td class="text-muted text-sm">${fmtDate(v.created_at)}</td>
            <td><div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">${actions.join("") || "—"}</div></td>
        </tr>`;
      })
      .join("") ||
    '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:20px">No voters in the queue.</td></tr>';
}

async function approveVoter(id) {
  if (!confirm("Approve this voter?")) return;
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "approve_voter", voter_id: id }),
    },
  );
  alert(data.message);
  if (data.success) {
    loadVoters();
    loadStats();
  }
}

async function rejectVoter(id) {
  if (!confirm("Reject this voter?")) return;
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "reject_voter", voter_id: id }),
    },
  );
  alert(data.message);
  if (data.success) {
    loadVoters();
    loadStats();
  }
}

async function flagVoter(id) {
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "flag_voter", voter_id: id }),
    },
  );
  alert(data.message);
  if (data.success) loadVoters();
}

async function banVoter(id) {
  if (!confirm("Ban this voter? They will no longer be able to log in."))
    return;
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "ban_voter", voter_id: id }),
    },
  );
  alert(data.message);
  if (data.success) loadVoters();
}

async function unbanVoter(id) {
  if (!confirm("Unban this voter? They will be allowed to log in again."))
    return;
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "unban_voter", voter_id: id }),
    },
  );
  alert(data.message);
  if (data.success) loadVoters();
}

async function removeUnverifiedVoters() {
  if (
    !confirm(
      "This will permanently delete all unverified voter accounts registered more than 12 hours ago. Continue?",
    )
  )
    return;

  const btn = document.getElementById("removeUnverifiedBtn");
  if (btn) {
    btn.disabled = true;
    btn.textContent = "Removing…";
  }

  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "remove_unverified" }),
    },
  );

  if (btn) {
    btn.disabled = false;
    btn.innerHTML = "🗑 Remove Unverified (&gt;12h)";
  }

  const msgEl = document.getElementById("voterActionMsg");
  if (msgEl) {
    msgEl.className = data.success ? "alert alert-ok" : "alert alert-err";
    msgEl.textContent = data.message;
    setTimeout(() => {
      msgEl.className = "alert";
      msgEl.textContent = "";
    }, 5000);
  } else {
    alert(data.message);
  }

  if (data.success) {
    loadVoters();
    loadStats();
  }
}

// ============================================================
// AUDIT LOGS
// ============================================================
async function loadAuditLogs() {
  const data = await fetchJson(
    window.BASE_URL + "/backend/admin/election-admin.php?action=get_audit_logs",
  );
  document.getElementById("auditBody").innerHTML =
    data
      .map(
        (l) => `
        <tr>
            <td><span class="log-tag">${esc(l.event_type)}</span></td>
            <td>${esc(l.actor_email || l.actor_type)}</td>
            <td>${esc(l.description)}</td>
            <td style="font-family:monospace;font-size:11px">${l.ip_address || "—"}</td>
            <td class="text-muted text-sm">${fmtDateTime(l.created_at)}</td>
        </tr>
    `,
      )
      .join("") ||
    '<tr><td colspan="5" style="text-align:center;color:var(--muted);padding:20px">No logs.</td></tr>';
}

// ============================================================
// USER MANAGEMENT  (election_admin + super_admin)
// OBSERVER STATUS  (election_manager — read-only with toggle)
// ============================================================
async function loadAdmins() {
  const data = await fetchJson(
    window.BASE_URL + "/backend/api/user-management.php?action=list_admins",
  );
  if (!data.success) {
    document.getElementById("adminsBody").innerHTML =
      `<tr><td colspan="7" style="text-align:center;color:var(--danger);padding:20px">${esc(data.message)}</td></tr>`;
    return;
  }

  document.getElementById("adminsBody").innerHTML =
    data.admins
      .map((a) => {
        const pillClass =
          {
            super_admin: "pill-published",
            election_admin: "pill-active",
            election_manager: "pill-draft",
            observer: "pill-paused",
          }[a.role] || "pill-draft";

        const canToggle =
          ROLE === "super_admin" ||
          (ROLE === "election_admin" &&
            ["election_manager", "observer"].includes(a.role)) ||
          (ROLE === "election_manager" && a.role === "observer");
        const canChangeRole =
          CAN_MANAGE_USERS &&
          (ROLE === "super_admin" ||
            (ROLE === "election_admin" &&
              ["election_manager", "observer"].includes(a.role)));

        const actionsHtml =
          canToggle || canChangeRole
            ? `
            <div style="display:flex;gap:6px;flex-wrap:wrap">
                ${canChangeRole ? `<button class="btn btn-sm btn-secondary" onclick="openAssignRole(${a.id},'${esc(a.username)}','${a.role}')">Role</button>` : ""}
                ${canToggle ? `<button class="btn btn-sm btn-${a.is_active ? "danger" : "primary"}" onclick="toggleUser(${a.id})">${a.is_active ? "Deactivate" : "Activate"}</button>` : ""}
            </div>`
            : '<span style="color:var(--muted);font-size:12px">—</span>';

        return `
        <tr>
            <td>${esc(a.full_name)}</td>
            <td style="font-family:monospace;font-size:12px">${esc(a.username)}</td>
            <td>${esc(a.email)}</td>
            <td><span class="pill ${pillClass}">${a.role.replace(/_/g, " ")}</span></td>
            <td>${a.is_active ? "✅ Active" : "❌ Inactive"}</td>
            <td class="text-muted text-sm">${a.last_login ? fmtDateTime(a.last_login) : "Never"}</td>
            <td>${actionsHtml}</td>
        </tr>`;
      })
      .join("") ||
    '<tr><td colspan="7" style="text-align:center;color:var(--muted);padding:20px">No accounts found.</td></tr>';
}

function openCreateAdmin() {
  if (!CAN_MANAGE_USERS) return;
  clearAlert("createAdminAlert");
  loadAssignableRoles("newAdminRole");
  openModal("createAdminModal");
}

async function loadAssignableRoles(selectId) {
  const data = await fetchJson(
    window.BASE_URL +
      "/backend/api/user-management.php?action=assignable_roles",
  );
  const sel = document.getElementById(selectId);
  if (!sel) return;
  sel.innerHTML = (data.roles || [])
    .map((r) => `<option value="${r}">${r.replace(/_/g, " ")}</option>`)
    .join("");
}

async function submitCreateAdmin() {
  clearAlert("createAdminAlert");
  const body = {
    action: "create_admin",
    full_name: document.getElementById("newAdminName").value.trim(),
    username: document.getElementById("newAdminUser").value.trim(),
    email: document.getElementById("newAdminEmail").value.trim(),
    password: document.getElementById("newAdminPass").value,
    role: document.getElementById("newAdminRole").value,
  };
  const data = await fetchJson(
    window.BASE_URL + "/backend/api/user-management.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
    },
  );
  if (data.success) {
    closeModal("createAdminModal");
    loadAdmins();
  } else showAlert("createAdminAlert", data.message, "err");
}

let assignRoleTargetId = null;
function openAssignRole(id, username, currentRole) {
  if (!CAN_MANAGE_USERS) return;
  assignRoleTargetId = id;
  document.getElementById("assignRoleUser").textContent =
    `${username} (current: ${currentRole.replace(/_/g, " ")})`;
  clearAlert("assignRoleAlert");
  loadAssignableRoles("assignRoleSelect");
  openModal("assignRoleModal");
}

async function submitAssignRole() {
  clearAlert("assignRoleAlert");
  const data = await fetchJson(
    window.BASE_URL + "/backend/api/user-management.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        action: "assign_role",
        admin_id: assignRoleTargetId,
        role: document.getElementById("assignRoleSelect").value,
      }),
    },
  );
  if (data.success) {
    showAlert("assignRoleAlert", data.message, "ok");
    loadAdmins();
  } else showAlert("assignRoleAlert", data.message, "err");
}

async function toggleUser(id) {
  if (!confirm("Toggle active status for this admin?")) return;
  const data = await fetchJson(
    window.BASE_URL + "/backend/api/user-management.php",
    {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "toggle_active", admin_id: id }),
    },
  );
  alert(data.message);
  if (data.success) loadAdmins();
}

// ============================================================
// INIT
// ============================================================
document.addEventListener("DOMContentLoaded", () => {
  document.querySelectorAll(".modal-overlay").forEach((overlay) => {
    overlay.addEventListener("click", function (e) {
      if (e.target === this) this.classList.remove("open");
    });
  });
  loadStats().catch((err) => {
    console.error("Dashboard stats failed:", err);
    const section = document.getElementById("section-dashboard");
    if (section) {
      const errMsg = document.createElement("div");
      errMsg.className = "alert alert-err";
      errMsg.textContent =
        "Unable to load dashboard stats. Check the browser console and server logs.";
      section.prepend(errMsg);
    }
  });
});
