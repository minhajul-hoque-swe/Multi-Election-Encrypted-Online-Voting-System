<?php
require_once __DIR__ . '/../../backend/config.php';
if (session_status() === PHP_SESSION_NONE)
    session_start();
if (!empty($_SESSION['candidate_id'])) {
    header('Location: dashboard.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Candidate Portal Login — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--bg);
        }

        .login-box {
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 48px 40px;
            width: 100%;
            max-width: 420px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, .08);
            text-align: center;
        }

        .login-icon {
            font-size: 48px;
            margin-bottom: 16px;
        }

        .login-box h2 {
            font-size: 24px;
            margin-bottom: 6px;
            font-family: 'Playfair Display', serif;
        }

        .login-box p {
            color: var(--muted);
            font-size: 14px;
            margin-bottom: 32px;
        }

        .field {
            margin-bottom: 20px;
            text-align: left;
        }

        .field label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--ink);
        }

        .field input {
            width: 100%;
            padding: 13px 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            transition: border-color .2s, box-shadow .2s;
        }

        .field input:focus {
            outline: none;
            border-color: var(--mid);
            box-shadow: 0 0 0 3px rgba(30, 95, 168, .15);
        }

        .btn-login {
            width: 100%;
            padding: 13px;
            background: var(--deep);
            color: #fff;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
            transition: background .2s, transform .15s;
        }

        .btn-login:hover:not(:disabled) {
            background: var(--mid);
            transform: translateY(-1px);
        }

        .btn-login:disabled {
            opacity: .6;
            cursor: not-allowed;
        }

        .error-msg {
            background: #fef2f2;
            color: #c53030;
            border: 1px solid #fed7d7;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 16px;
            font-size: 14px;
        }

        .success-msg {
            background: #f0fff4;
            color: #276749;
            border: 1px solid #c6f6d5;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 16px;
            font-size: 14px;
        }

        .back-link {
            display: block;
            margin-top: 20px;
            color: var(--muted);
            font-size: 13px;
            text-decoration: none;
        }

        .back-link:hover {
            color: var(--mid);
        }

        /* OTP step */
        .otp-inputs {
            display: flex;
            gap: 8px;
            justify-content: center;
            margin: 20px 0;
        }

        .otp-inputs input {
            width: 46px;
            height: 54px;
            text-align: center;
            font-size: 22px;
            font-weight: 700;
            border: 2px solid var(--border);
            border-radius: 8px;
            transition: border-color .2s, box-shadow .2s;
        }

        .otp-inputs input:focus {
            outline: none;
            border-color: var(--mid);
            box-shadow: 0 0 0 3px rgba(30, 95, 168, .12);
        }

        .otp-timer {
            font-size: 13px;
            color: var(--muted);
            margin-bottom: 16px;
        }

        .resend-btn {
            background: none;
            border: none;
            color: var(--mid);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
        }

        .resend-btn:disabled {
            color: var(--muted);
            cursor: default;
        }

        .step-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--light);
            color: var(--mid);
            border-radius: 50px;
            padding: 5px 14px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 20px;
        }
    </style>
</head>

<body>
    <div class="login-box">
        <div class="login-icon">🎖️</div>
        <h2>Candidate Portal</h2>

        <div id="alertBox"></div>

        <!-- STEP 1: email + passcode -->
        <div id="step1">
            <div class="step-badge">Step 1 of 2 — Credentials</div>
            <p>Enter your registered email and passcode to receive a verification code.</p>
            <div class="field">
                <label>Email Address</label>
                <input type="email" id="email" placeholder="your@email.com" autocomplete="email">
            </div>
            <div class="field">
                <label>Passcode</label>
                <input type="password" id="passcode" placeholder="••••••••" maxlength="32"
                    onkeydown="if(event.key==='Enter') submitCredentials()">
            </div>
            <button class="btn-login" id="credBtn" onclick="submitCredentials()">Continue →</button>
            <a href="../../backend/auth/logout.php" class="back-link">← Back to Voter Login</a>
        </div>

        <!-- STEP 2: OTP -->
        <div id="step2" style="display:none">
            <div class="step-badge">Step 2 of 2 — Verification</div>
            <p>Enter the 6-digit code sent to your email.</p>
            <div class="otp-inputs" id="otpInputs">
                <input type="text" maxlength="1" inputmode="numeric">
                <input type="text" maxlength="1" inputmode="numeric">
                <input type="text" maxlength="1" inputmode="numeric">
                <input type="text" maxlength="1" inputmode="numeric">
                <input type="text" maxlength="1" inputmode="numeric">
                <input type="text" maxlength="1" inputmode="numeric">
            </div>
            <div class="otp-timer">Code expires in <span id="timerEl">120</span>s</div>
            <button class="resend-btn" id="resendBtn" onclick="resendOtp()" disabled>Resend OTP</button>
            <br><br>
            <button class="btn-login" id="otpBtn" onclick="verifyOtp()">Verify & Login →</button>
            <button class="back-link"
                style="background:none;border:none;cursor:pointer;color:var(--muted);font-family:inherit;"
                onclick="goBack()">← Use different credentials</button>
        </div>
    </div>

    <script>
        const BASE_URL = "<?= rtrim(APP_URL, '/') ?>";
        let timerInterval = null;

        // ---- Alert ----
        function showAlert(msg, type) {
            document.getElementById('alertBox').innerHTML =
                `<div class="${type === 'error' ? 'error-msg' : 'success-msg'}">${msg}</div>`;
        }

        function clearAlert() {
            document.getElementById('alertBox').innerHTML = '';
        }

        // ---- Step 1: submit credentials ----
        async function submitCredentials() {
            const email = document.getElementById('email').value.trim();
            const passcode = document.getElementById('passcode').value.trim();
            clearAlert();
            if (!email || !passcode) {
                showAlert('⚠ Both fields required.', 'error');
                return;
            }

            const btn = document.getElementById('credBtn');
            btn.disabled = true;
            btn.textContent = 'Sending OTP…';

            const fd = new FormData();
            fd.append('email', email);
            fd.append('passcode', passcode);

            try {
                const res = await fetch(BASE_URL + '/backend/api/candidate_portal.php?action=login', {
                    method: 'POST',
                    body: fd
                });
                const data = await res.json();
                if (data.success) {
                    showAlert('✓ OTP sent to your email!', 'success');
                    document.getElementById('step1').style.display = 'none';
                    document.getElementById('step2').style.display = 'block';
                    startTimer();
                    document.querySelector('#otpInputs input').focus();
                } else {
                    showAlert('⚠ ' + data.message, 'error');
                }
            } catch {
                showAlert('⚠ Network error.', 'error');
            }

            btn.disabled = false;
            btn.textContent = 'Continue →';
        }

        // ---- OTP auto-advance ----
        document.addEventListener('DOMContentLoaded', () => {
            const inputs = document.querySelectorAll('#otpInputs input');
            inputs.forEach((inp, i) => {
                inp.addEventListener('input', () => {
                    inp.value = inp.value.replace(/\D/g, '');
                    if (inp.value && i < inputs.length - 1) inputs[i + 1].focus();
                });
                inp.addEventListener('keydown', e => {
                    if (e.key === 'Backspace' && !inp.value && i > 0) inputs[i - 1].focus();
                    if (e.key === 'Enter') verifyOtp();
                });
            });
        });

        function getOtp() {
            return [...document.querySelectorAll('#otpInputs input')].map(i => i.value).join('');
        }

        // ---- Step 2: verify OTP ----
        async function verifyOtp() {
            const otp = getOtp();
            clearAlert();
            if (otp.length !== 6) {
                showAlert('⚠ Enter all 6 digits.', 'error');
                return;
            }

            const btn = document.getElementById('otpBtn');
            btn.disabled = true;
            btn.textContent = 'Verifying…';

            const fd = new FormData();
            fd.append('otp', otp);

            try {
                const res = await fetch(BASE_URL + '/backend/api/candidate_portal.php?action=verify_otp', {
                    method: 'POST',
                    body: fd
                });
                const data = await res.json();
                if (data.success) {
                    showAlert('✓ Verified! Redirecting…', 'success');
                    clearInterval(timerInterval);
                    setTimeout(() => window.location.href = 'dashboard.php', 800);
                } else {
                    showAlert('⚠ ' + data.message, 'error');
                    btn.disabled = false;
                    btn.textContent = 'Verify & Login →';
                }
            } catch {
                showAlert('⚠ Network error.', 'error');
                btn.disabled = false;
                btn.textContent = 'Verify & Login →';
            }
        }

        // ---- Resend OTP ----
        async function resendOtp() {
            const btn = document.getElementById('resendBtn');
            btn.disabled = true;
            clearAlert();
            try {
                const fd = new FormData();
                const res = await fetch(BASE_URL + '/backend/api/candidate_portal.php?action=resend_otp', {
                    method: 'POST',
                    body: fd
                });
                const data = await res.json();
                showAlert(data.success ? '✓ New OTP sent!' : '⚠ ' + data.message, data.success ? 'success' : 'error');
                if (data.success) {
                    clearInterval(timerInterval);
                    startTimer();
                    document.querySelectorAll('#otpInputs input').forEach(i => i.value = '');
                    document.querySelector('#otpInputs input').focus();
                }
            } catch {
                showAlert('⚠ Network error.', 'error');
            }
        }

        // ---- Timer ----
        function startTimer() {
            let seconds = 120;
            const el = document.getElementById('timerEl');
            const resend = document.getElementById('resendBtn');
            resend.disabled = true;

            timerInterval = setInterval(() => {
                seconds--;
                el.textContent = seconds;
                if (seconds <= 0) {
                    clearInterval(timerInterval);
                    el.textContent = '0';
                    resend.disabled = false;
                }
            }, 1000);
        }

        function goBack() {
            clearInterval(timerInterval);
            clearAlert();
            document.getElementById('step2').style.display = 'none';
            document.getElementById('step1').style.display = 'block';
        }
    </script>
</body>

</html>