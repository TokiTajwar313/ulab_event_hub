<?php
require_once __DIR__ . '/../includes/functions.php'; 

ensure_user_ban_schema();
if (current_user()) redirect('dashboard.php'); 

const PERMANENT_ADMIN_EMAIL = 'admin@ulab.edu.bd';
const PERMANENT_ADMIN_PASS  = 'admin123';

$err = null;
$success = flash('ok');
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $role  = $_POST['role'] ?? (($email === PERMANENT_ADMIN_EMAIL) ? 'admin' : null);

    if (strlen($pass) < 6) {
        $err = 'Password must be at least 6 characters.';
    }
    // 1. Permanent Admin Check
    elseif ($role === 'admin' && $email === PERMANENT_ADMIN_EMAIL && $pass === PERMANENT_ADMIN_PASS) {
        session_regenerate_id(true);
        $stmt = db()->prepare('SELECT user_id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $adminId = $stmt->fetchColumn();
        
        $_SESSION['user_id'] = $adminId ? (int)$adminId : 1; 
        $_SESSION['is_permanent_admin'] = true; 
        redirect('dashboard.php'); 
    } 
    // 2. Normal User Check
    else {
        $stmt = db()->prepare('
            SELECT u.*, r.role_name 
            FROM users u 
            JOIN roles r ON r.role_id = u.role_id 
            WHERE u.email = ? AND u.is_active = 1
        ');
        $stmt->execute([$email]);
        $u = $stmt->fetch();

        if ($u && password_verify($pass, $u['password_hash'])) {
            if (!empty($u['banned_until']) && strtotime($u['banned_until']) > time()) {
                $err = 'Your account is temporarily suspended until ' . date('M j, Y g:i A', strtotime($u['banned_until'])) . '.';
                if (!empty($u['ban_reason'])) {
                    $err .= ' Reason: ' . $u['ban_reason'];
                }
            } elseif ($role !== null && strtolower($u['role_name']) !== strtolower($role)) {
                $err = 'Role mismatch! Your account is registered as a ' . htmlspecialchars(ucfirst($u['role_name'])) . '.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$u['user_id'];
                redirect('dashboard.php'); 
            }
        } else {
            $err = 'Invalid StudentID or password!';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - ULAB</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            background-color: #e6f0fa;
            margin: 0;
            min-height: 100vh;
        }
        .main-wrapper {
            width: 940px;
            margin: 50px auto 0;
            background: #fff;
            border: 1px solid #dcdcdc;
            box-shadow: 0 0 8px rgba(0, 0, 0, 0.1);
            padding-bottom: 60px;
        }
        .header-logo {
            height: 80px;
            padding: 15px 20px;
            display: flex;
            align-items: center;
        }
        .header-logo img {
            height: 60px;
            max-width: calc(100% - 40px);
            width: auto;
            display: block;
            object-fit: contain;
        }
        .blue-bar {
            padding: 8px 0;
            background: linear-gradient(to bottom, #5aa1d8, #2a6496);
            color: #fff;
            text-align: center;
            font-size: 15px;
            font-weight: bold;
        }
        .form-container { width: 300px; margin: 45px auto 0; }
        .login-title {
            margin-bottom: 25px;
            color: #000;
            text-align: center;
            font-size: 16px;
            font-weight: bold;
        }
        .form-group { display: flex; align-items: center; margin-bottom: 15px; }
        .form-group label {
            width: 90px;
            padding-right: 10px;
            color: #1c5e20;
            text-align: right;
            font-size: 15px;
            font-weight: bold;
        }
        .form-group input,
        .form-group select {
            box-sizing: border-box;
            width: 192px;
            height: 32px;
            padding: 3px 5px;
            border: 1px solid #333;
            background: #fff;
            font-size: 14px;
        }
        .password-field {
            width: 192px;
        }
        .password-control { position: relative; }
        .password-field input {
            width: 100%;
            box-sizing: border-box;
            padding-right: 34px;
        }
        .password-hint {
            display: block;
            margin-top: 4px;
            color: #64748b;
            font-size: 11px;
        }
        .password-toggle {
            position: absolute;
            top: 50%;
            right: 5px;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            justify-content: center;
            width: 26px;
            height: 22px;
            padding: 2px;
            border: 0;
            background: transparent;
            color: #2a6496;
            cursor: pointer;
        }
        .password-toggle svg { width: 17px; height: 17px; }
        .password-toggle .eye-closed { display: none; }
        .password-toggle.is-visible .eye-open { display: none; }
        .password-toggle.is-visible .eye-closed { display: block; }
        .info-text {
            width: max-content;
            margin: 10px 0 20px;
            color: #1c5e20;
            font-size: 13px;
            animation: text-move 2s ease-in-out infinite alternate;
        }
        @keyframes text-move {
            from { transform: translateX(0); }
            to { transform: translateX(calc(300px - 100%)); }
        }
        .button-group { display: flex; justify-content: center; gap: 5px; margin-bottom: 15px; }
        .button-group button {
            padding: 2px 8px;
            border: 1px solid #000;
            background: #f8f8f8;
            font-size: 13px;
            font-family: Arial, sans-serif;
            font-style: italic;
            cursor: pointer;
        }
        .forgot-link { text-align: center; font-size: 14px; }
        .forgot-password-link { width: 192px; margin: -11px 0 15px 100px; text-align: right; font-size: 12px; }
        .forgot-password-link a { color: #0000ee; text-decoration: underline; }
        .forgot-link a { color: #0000ee; text-decoration: underline; }
        .error-msg { color: #b42318; margin-bottom: 15px; text-align: center; font-size: 14px; }
        .success-msg { color: #16794b; }
        @media (max-width: 980px) {
            .main-wrapper { width: 100%; margin-top: 0; border: 0; box-shadow: none; }
        }
    </style>
</head>
<body>

    <div class="main-wrapper">
        
        <!-- ULAB official logo -->
        <div class="header-logo">
            <img src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg"
                 alt="University of Liberal Arts Bangladesh"
                 title="ULAB"
                 width="240"
                 height="60">
        </div>

            <div class="blue-bar">Login</div>

        <!-- ফর্ম কন্টেইনার -->
        <div class="form-container">
            <div class="login-title">Please login!</div>

            <form method="post" id="loginForm">
                <?= csrf_field() ?>
                    <?php if ($err): ?>
                        <div class="error-msg"><?= e($err) ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                        <div class="error-msg success-msg"><?= e($success) ?></div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label for="roleSelect">Role :</label>
                        <select name="role" id="roleSelect" required>
                            <option value="student" <?= (($_POST['role'] ?? 'student') === 'student') ? 'selected' : '' ?>>Student</option>
                            <option value="admin" <?= (($_POST['role'] ?? '') === 'admin') ? 'selected' : '' ?>>Admin</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="emailInput" id="emailLabel">StudentID :</label>
                        <input type="text" name="email" id="emailInput" value="<?= e($email) ?>" required autocomplete="email" autofocus>
                    </div>

                    <div class="form-group">
                        <label for="passwordInput">Password :</label>
                        <div class="password-field">
                            <div class="password-control">
                                <input type="password" name="password" id="passwordInput" required minlength="6"
                                       title="Password must be at least 6 characters" autocomplete="current-password">
                                <button type="button" class="password-toggle" id="passwordToggle"
                                        aria-label="Show password" aria-pressed="false">
                                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"></path>
                                        <circle cx="12" cy="12" r="3"></circle>
                                    </svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M3 3l18 18"></path>
                                        <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"></path>
                                        <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9"></path>
                                        <path d="M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4-.8"></path>
                                    </svg>
                                </button>
                            </div>
                            <small class="password-hint">6 characters password</small>
                        </div>
                    </div>

                    <div class="forgot-password-link" id="forgotPasswordLink" <?= (($_POST['role'] ?? 'student') !== 'student') ? 'hidden' : '' ?>>
                        <a href="forgot_password.php">Forgot your password?</a>
                    </div>

                    <div class="info-text">Please enter login information.</div>

                    <div class="button-group">
                        <button type="submit">[login]</button>
                        
                    </div>

                    <div class="forgot-link" id="createAccountLink" <?= (($_POST['role'] ?? 'student') !== 'student') ? 'hidden' : '' ?>>
                        <a href="signup.php">Create a New Account</a>
                    </div>
            </form>
        </div>
    </div>

    <script>
        const roleSelect = document.getElementById('roleSelect');
        const emailLabel = document.getElementById('emailLabel');
        const emailInput = document.getElementById('emailInput');
        const forgotPasswordLink = document.getElementById('forgotPasswordLink');
        const createAccountLink = document.getElementById('createAccountLink');

        function updateRoleFields() {
            if (roleSelect.value === 'admin') {
                emailLabel.textContent = 'Email :';
                emailInput.placeholder = 'admin@ulab.edu.bd';
            } else {
                emailLabel.textContent = 'StudentID :';
                emailInput.placeholder = '';
            }
            forgotPasswordLink.hidden = roleSelect.value !== 'student';
            createAccountLink.hidden = roleSelect.value !== 'student';
        }

        roleSelect.addEventListener('change', updateRoleFields);
        updateRoleFields();

        const passwordInput = document.getElementById('passwordInput');
        const passwordToggle = document.getElementById('passwordToggle');
        passwordToggle.addEventListener('click', function () {
            const showPassword = passwordInput.type === 'password';
            passwordInput.type = showPassword ? 'text' : 'password';
            passwordToggle.classList.toggle('is-visible', showPassword);
            passwordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
            passwordToggle.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
        });

        function closeLoginPage() {
            window.close();
            setTimeout(function () {
                window.location.replace(<?= json_encode(rtrim(dirname($_SERVER['PHP_SELF'] ?? '/cms/public'), '/') . '/index.php') ?>);
            }, 100);
        }
    </script>
</body>
</html>