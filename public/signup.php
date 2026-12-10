<?php
require_once __DIR__ . '/../includes/functions.php';

if (current_user()) redirect('dashboard.php');

$err = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $studentId = trim($_POST['id'] ?? '');
    $pass = $_POST['password'] ?? '';

    if (strlen($name) < 2) $err = 'পুরো নাম দিন।';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'সঠিক ইমেইল দিন।';
    elseif (!preg_match('/^\d{1,9}$/', $studentId)) $err = 'Student ID সর্বোচ্চ ৯ ডিজিটের সংখ্যা হতে হবে।';
    elseif (strlen($pass) < 6) $err = 'পাসওয়ার্ড অন্তত ৬ অক্ষরের হতে হবে।';

    if (!$err) {
        $hash = password_hash($pass, PASSWORD_DEFAULT);
        try {
            // Role ID 1 = student
            $stmt = db()->prepare('INSERT INTO users (full_name, email, student_id, password_hash, role_id) VALUES (?, ?, ?, ?, 1)');
            $stmt->execute([$name, $email, $studentId, $hash]);
            $_SESSION['user_id'] = (int)db()->lastInsertId();
            redirect('dashboard.php');
        } catch (PDOException $ex) {
            $err = 'এই ইমেইল দিয়ে অলরেডি একাউন্ট আছে!';
        }
    }
}
?>
<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create a New Account - ULAB</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            background-color: #e6f0fa;
            margin: 0;
            min-height: 100vh;
        }
        .main-wrapper {
            width: 940px;
            max-width: 100%;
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
        .form-container {
            box-sizing: border-box;
            width: 300px;
            max-width: 100%;
            margin: 45px auto 0;
        }
        .form-title {
            margin: 0 0 25px;
            color: #000;
            text-align: center;
            font-size: 16px;
            font-weight: bold;
        }
        .form-group {
            display: flex;
            align-items: center;
            margin-bottom: 15px;
        }
        .form-group label {
            flex: 0 0 90px;
            padding-right: 10px;
            color: #1c5e20;
            text-align: right;
            font-size: 15px;
            font-weight: bold;
        }
        .form-group input {
            box-sizing: border-box;
            width: 192px;
            height: 32px;
            padding: 3px 5px;
            border: 1px solid #333;
            background: #fff;
            font-size: 14px;
        }
        .password-field {
            flex: 0 0 192px;
            width: 192px;
        }
        .password-control { position: relative; }
        .password-control input {
            width: 100%;
            padding-right: 34px;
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
        .button-group {
            display: flex;
            justify-content: center;
            gap: 5px;
            margin-bottom: 15px;
        }
        .button-group button {
            padding: 5px 12px;
            border: 1px solid #000;
            background: #f8f8f8;
            font-size: 13px;
            font-family: Arial, sans-serif;
            font-style: italic;
            cursor: pointer;
        }
        .error-msg {
            margin-bottom: 15px;
            color: #b42318;
            text-align: center;
            font-size: 14px;
        }
        .account-link {
            text-align: center;
            font-size: 14px;
        }
        .account-link a {
            color: #0000ee;
            text-decoration: underline;
        }
        @media (max-width: 980px) {
            .main-wrapper {
                width: 100%;
                margin-top: 0;
                border: 0;
                box-shadow: none;
            }
        }
        @media (max-width: 380px) {
            .form-container { width: 100%; padding: 0 12px; }
            .form-group label { flex-basis: 82px; }
            .form-group input { flex: 1; min-width: 0; }
            .password-field { flex: 1; min-width: 0; width: auto; }
        }
    </style>
</head>
<body>
    <div class="main-wrapper">
        <div class="header-logo">
            <img src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg"
                 alt="University of Liberal Arts Bangladesh"
                 title="ULAB"
                 width="240"
                 height="60">
        </div>
        <div class="blue-bar">Create a New Account</div>
        <div class="form-container">
            <div class="form-title">Please enter your information!</div>
            <?php if ($err): ?><div class="error-msg"><?= e($err) ?></div><?php endif; ?>
            <form method="post">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="fullName">Full Name :</label>
                    <input type="text" id="fullName" name="full_name" placeholder="Full Name" required autofocus>
                </div>
                <div class="form-group">
                    <label for="email">Email :</label>
                    <input type="email" id="email" name="email" placeholder="Email" required>
                </div>
                <div class="form-group">
                    <label for="id">ID :</label>
                    <input type="text" id="id" name="id" placeholder="ID" inputmode="numeric" pattern="[0-9]{1,9}" maxlength="9" required>
                </div>
                <div class="form-group">
                    <label for="password">Password :</label>
                    <div class="password-field">
                        <div class="password-control">
                            <input type="password" id="password" name="password" placeholder="Password (min 6 chars)" required minlength="6" autocomplete="new-password">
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
                    </div>
                </div>
                <div class="button-group">
                    <button type="submit">[register]</button>
                </div>
            </form>
            <div class="account-link">
                <a href="login.php">Already have an account?</a>
            </div>
        </div>
    </div>
    <script>
        const passwordInput = document.getElementById('password');
        const passwordToggle = document.getElementById('passwordToggle');
        passwordToggle.addEventListener('click', function () {
            const showPassword = passwordInput.type === 'password';
            passwordInput.type = showPassword ? 'text' : 'password';
            passwordToggle.classList.toggle('is-visible', showPassword);
            passwordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
            passwordToggle.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
        });
    </script>
</body>
</html>
