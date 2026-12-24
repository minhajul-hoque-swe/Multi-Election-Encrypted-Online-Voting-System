<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirect if already logged in
if (!empty($_SESSION['logged_in']) && !empty($_SESSION['voter_id'])) {
    header('Location: ' . APP_URL . '/pages/voter/dashboard.php');
    exit;
}

require_once __DIR__ . '/../../backend/config.php';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password — Secure Voting System</title>
    <link rel="stylesheet" href="../../public/css/main.css">
    <link rel="stylesheet" href="../../public/css/auth.css">
    <style>
        body.forgot-page {
            margin: 0;
            padding: 0;
        }

        /* Step indicator styling preserved for the flow */
        .step-indicator {
            display: flex;
            justify-content: space-between;
            margin-bottom: 25px;
            position: relative;
        }

        .step {
            flex: 1;
            text-align: center;
            position: relative;
        }

        .step-number {
            width: 32px;
            height: 32px;
            background: #e5e7eb;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 6px;
            font-weight: 600;
            color: #6b7280;
            font-size: 13px;
            transition: all 0.3s;
        }

        .step.active .step-number {
            background: var(--mid);
            color: white;
        }

        .step.completed .step-number {
            background: var(--ok);
            color: white;
        }

        .step-label {
            font-size: 11px;
            color: #6b7280;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .step.active .step-label {
            color: var(--mid);
            font-weight: 600;
        }

        .step.completed .step-label {
            color: var(--ok);
        }

        .form-section {
            display: none;
        }

        .form-section.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }
    </style>
</head>

<body class="forgot-page">

    <div class="admin-login-wrap">
        <div class="admin-card">
            <div class="admin-card-top" style="margin-bottom: 20px;">
                <div class="icon">🔐</div>
                <h1>Forgot Password</h1>
                <p class="text-muted text-sm">Reset your password securely</p>
            </div>

            <div class="step-indicator">
                <div class="step active" id="step1-indicator">
                    <div class="step-number">1</div>
                    <div class="step-label">Email</div>
                </div>
                <div class="step" id="step2-indicator">
                    <div class="step-number">2</div>
                    <div class="step-label">OTP</div>
                </div>
                <div class="step" id="step3-indicator">
                    <div class="step-number">3</div>
                    <div class="step-label">Reset</div>
                </div>
            </div>

            <div id="alertBox"></div>

            <!-- Step 1: Email -->
            <div id="step1" class="form-section active">
                <form id="emailForm" onsubmit="handleEmailSubmit(event)">
                    <div class="field">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" placeholder="Enter your registered email" required>
                    </div>
                    <button type="submit" class="btn btn-primary btn-full">Send OTP</button>
                </form>
            </div>

            <!-- Step 2: OTP Verification -->
            <div id="step2" class="form-section">
                <form id="otpForm" onsubmit="handleOtpSubmit(event)">
                    <div class="field">
                        <label>Enter OTP Code</label>
                        <input type="text" id="otp" name="otp" maxlength="6" required pattern="[0-9]{6}"
                            style="text-align: center; font-size: 20px; letter-spacing: 6px; font-weight: 600;">
                    </div>
                    <div style="font-size: 12px; color: var(--muted); text-align: center; margin-bottom: 18px;">
                        OTP is valid for 2 minutes
                    </div>
                    <button type="submit" class="btn btn-primary btn-full">✓ Verify OTP</button>
                </form>
            </div>

            <!-- Step 3: Reset Password -->
            <div id="step3" class="form-section">
                <form id="resetForm" onsubmit="handleResetSubmit(event)">
                    <div class="field">
                        <label for="newPassword">New Password</label>
                        <input type="password" id="newPassword" name="newPassword" placeholder="Enter new password"
                            required>
                    </div>

                    <div class="field">
                        <label for="confirmPassword">Confirm Password</label>
                        <input type="password" id="confirmPassword" name="confirmPassword"
                            placeholder="Confirm your new password" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-full">Reset Password</button>
                </form>
            </div>

            <div class="back-link">
                <a href="<?= APP_URL ?>/index.php">← Back to Login</a>
            </div>
        </div>
    </div>

    <script>
        const BASE_URL = "<?= rtrim(APP_URL, '/') ?>";
        let userEmail = '';
        let verificationToken = '';

        function showAlert(message, type) {
            const alertBox = document.getElementById('alertBox');
            alertBox.innerHTML = `<div class="alert alert-${type}">${message}</div>`;
            window.scrollTo(0, 0);
            setTimeout(() => {
                if (type === 'success') {
                    // Keep success alerts visible
                }
            }, 5000);
        }

        function switchStep(stepNumber) {
            // Hide all sections
            document.querySelectorAll('.form-section').forEach(section => {
                section.classList.remove('active');
            });

            // Update indicators
            for (let i = 1; i <= 3; i++) {
                const indicator = document.getElementById(`step${i}-indicator`);
                indicator.classList.remove('active', 'completed');
                if (i < stepNumber) {
                    indicator.classList.add('completed');
                } else if (i === stepNumber) {
                    indicator.classList.add('active');
                }
            }

            // Show the requested step
            document.getElementById(`step${stepNumber}`).classList.add('active');
        }

        async function handleEmailSubmit(e) {
            e.preventDefault();
            userEmail = document.getElementById('email').value;

            const formData = new FormData();
            formData.append('action', 'send_otp');
            formData.append('email', userEmail);

            try {
                const response = await fetch(`${BASE_URL}/backend/api/auth/forgot-password-otp.php`, {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    verificationToken = data.token;
                    showAlert('✅ OTP sent to your email! Check your inbox.', 'success');
                    switchStep(2);
                } else {
                    showAlert('❌ ' + data.message, 'error');
                }
            } catch (error) {
                console.error(error);
                showAlert('❌ Error sending OTP. Please try again.', 'error');
            }
        }

        async function handleOtpSubmit(e) {
            e.preventDefault();
            const otp = document.getElementById('otp').value;

            const formData = new FormData();
            formData.append('action', 'verify_otp');
            formData.append('email', userEmail);
            formData.append('otp', otp);
            formData.append('token', verificationToken);

            try {
                const response = await fetch(`${BASE_URL}/backend/api/auth/forgot-password-otp.php`, {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    verificationToken = data.token;
                    showAlert('✅ OTP verified successfully!', 'success');
                    switchStep(3);
                } else {
                    showAlert('❌ ' + data.message, 'error');
                }
            } catch (error) {
                console.error(error);
                showAlert('❌ Error verifying OTP. Please try again.', 'error');
            }
        }

        async function handleResetSubmit(e) {
            e.preventDefault();
            const newPassword = document.getElementById('newPassword').value;
            const confirmPassword = document.getElementById('confirmPassword').value;

            if (newPassword.length < 8) {
                showAlert('❌ Password must be at least 8 characters long.', 'error');
                return;
            }

            if (newPassword !== confirmPassword) {
                showAlert('❌ Passwords do not match.', 'error');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'reset_password');
            formData.append('email', userEmail);
            formData.append('new_password', newPassword);
            formData.append('token', verificationToken);

            try {
                const response = await fetch(`${BASE_URL}/backend/api/auth/forgot-password-otp.php`, {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    showAlert('✅ Password reset successfully! Redirecting to login...', 'success');
                    setTimeout(() => {
                        window.location.href = `${BASE_URL}/index.php`;
                    }, 2000);
                } else {
                    showAlert('❌ ' + data.message, 'error');
                }
            } catch (error) {
                console.error(error);
                showAlert('❌ Error resetting password. Please try again.', 'error');
            }
        }
    </script>

</body>

</html>