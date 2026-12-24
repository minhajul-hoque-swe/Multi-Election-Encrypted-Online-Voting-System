function switchTab(name) {
  document
    .querySelectorAll(".tab-btn")
    .forEach((b) => b.classList.remove("active"));
  document
    .querySelectorAll(".form-section")
    .forEach((s) => s.classList.remove("active"));
  document
    .querySelector(`.tab-btn[data-tab="${name}"]`)
    .classList.add("active");
  document.getElementById(name + "Form").classList.add("active");
  clearAlert("loginAlert");
  clearAlert("regAlert");
}

function showAlert(id, msg, type) {
  const el = document.getElementById(id);
  if (!el) return;
  el.className = `alert alert-${type}`;
  el.innerHTML = (type === "err" ? "⚠ " : type === "ok" ? "✓ " : "ℹ ") + msg;
}
function clearAlert(id) {
  const el = document.getElementById(id);
  if (el) {
    el.className = "alert";
    el.innerHTML = "";
  }
}

function setLoading(btnId, loading, defaultText) {
  const btn = document.getElementById(btnId);
  if (!btn) return;
  btn.disabled = loading;
  btn.innerHTML = loading
    ? '<span class="spinner"></span>Please wait…'
    : defaultText;
}

async function doLogin() {
  const email = document.getElementById("loginEmail").value.trim();
  const password = document.getElementById("loginPass").value;
  clearAlert("loginAlert");

  if (!email || !password) {
    showAlert("loginAlert", "Please enter your email and password.", "err");
    return;
  }
  setLoading("loginBtn", true, "Login to My Account →");

  try {
    const res = await fetch(window.BASE_URL + "/backend/auth/login.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "voter", email, password }),
    });
    const data = await res.json();

    if (data.success) {
      showAlert("loginAlert", "Login successful! Redirecting…", "ok");
      window.location.href = data.redirect;
    } else {
      showAlert("loginAlert", data.message, "err");
      setLoading("loginBtn", false, "Login to My Account →");
    }
  } catch (e) {
    console.error(e);
    showAlert(
      "loginAlert",
      "Network error — make sure XAMPP is running.",
      "err",
    );
    setLoading("loginBtn", false, "Login to My Account →");
  }
}

async function doRegister() {
  clearAlert("regAlert");

  const fields = {
    full_name: document.getElementById("rName").value.trim(),
    voter_id: document.getElementById("rVoterId").value.trim(),
    email: document.getElementById("rEmail").value.trim(),
    national_id: document.getElementById("rNid").value.trim(),
    date_of_birth: document.getElementById("rDob").value,
    phone: document.getElementById("rPhone").value.trim(),
    password: document.getElementById("rPass").value,
    confirm: document.getElementById("rConfirm").value,
  };

  if (
    !fields.full_name ||
    !fields.voter_id ||
    !fields.email ||
    !fields.national_id ||
    !fields.password
  ) {
    showAlert(
      "regAlert",
      "Please fill in all required fields (marked *).",
      "err",
    );
    return;
  }
  if (fields.password !== fields.confirm) {
    showAlert("regAlert", "Passwords do not match.", "err");
    return;
  }
  if (fields.password.length < 8) {
    showAlert("regAlert", "Password must be at least 8 characters.", "err");
    return;
  }

  setLoading("regBtn", true, "Create My Account →");

  try {
    const res = await fetch(window.BASE_URL + "/backend/auth/register.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(fields),
    });
    const data = await res.json();

    if (data.success) {
      showAlert("regAlert", data.message + " You can now log in.", "ok");
      setTimeout(() => switchTab("login"), 2000);
    } else {
      showAlert("regAlert", data.message, "err");
    }
  } catch (e) {
    console.error(e);
    showAlert("regAlert", "Network error — make sure XAMPP is running.", "err");
  } finally {
    setLoading("regBtn", false, "Create My Account →");
  }
}

async function doAdminLogin() {
  const username = document.getElementById("uname").value.trim();
  const password = document.getElementById("upass").value;
  clearAlert("adminAlert");

  if (!username || !password) {
    showAlert("adminAlert", "Please enter username and password.", "err");
    return;
  }
  setLoading("adminBtn", true, "Access Admin Panel →");

  try {
    const res = await fetch(window.BASE_URL + "/backend/auth/login.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ action: "admin", username, password }),
    });
    const data = await res.json();

    if (data.success) {
      window.location.href = data.redirect;
    } else {
      showAlert("adminAlert", data.message, "err");
      setLoading("adminBtn", false, "Access Admin Panel →");
    }
  } catch (e) {
    console.error(e);
    showAlert(
      "adminAlert",
      "Network error — make sure XAMPP is running.",
      "err",
    );
    setLoading("adminBtn", false, "Access Admin Panel →");
  }
}

document.addEventListener("DOMContentLoaded", () => {
  const loginPass = document.getElementById("loginPass");
  if (loginPass)
    loginPass.addEventListener("keydown", (e) => {
      if (e.key === "Enter") doLogin();
    });

  const upass = document.getElementById("upass");
  if (upass)
    upass.addEventListener("keydown", (e) => {
      if (e.key === "Enter") doAdminLogin();
    });
});
