<?php
require_once __DIR__ . '/../includes/functions.php';

if (current_user()) {
    redirect('dashboard.php');
}

ensure_password_reset_schema();
$error = '';
$fullName = '';
$studentId = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $studentId = trim((string)($_POST['student_id'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if ($fullName === '' || !preg_match('/^\d{9}$/', $studentId) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter your account name, 9-digit Student ID, and registered email.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'The passwords do not match.';
    } elseif (strtolower($email) === 'admin@ulab.edu.bd') {
        $error = 'The account details could not be verified.';
    } else {
        $userStmt = db()->prepare("
            SELECT u.user_id
            FROM users u
            JOIN roles r ON r.role_id = u.role_id
            WHERE LOWER(r.role_name) = 'student'
              AND LOWER(u.full_name) = LOWER(?) AND u.student_id = ?
              AND LOWER(u.email) = LOWER(?) AND u.is_active = 1
            LIMIT 1
        ");
        $userStmt->execute([$fullName, $studentId, $email]);
        $userId = (int)$userStmt->fetchColumn();

        if ($userId <= 0) {
            $error = 'The account details could not be verified.';
        } else {
            try {
                db()->beginTransaction();
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $update = db()->prepare('UPDATE users SET password_hash = ? WHERE user_id = ? AND is_active = 1');
                $update->execute([$passwordHash, $userId]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('The account password could not be updated.');
                }
                db()->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$userId]);
                db()->commit();
                flash('ok', 'Password Reset Successful!');
                redirect('login.php');
            } catch (Throwable $ex) {
                if (db()->inTransaction()) {
                    db()->rollBack();
                }
                error_log('Password reset failed: ' . $ex->getMessage());
                $error = 'The password could not be updated. Please try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot Password - ULAB</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: #e6f0fa; color: #1e293b; font-family: Arial, Helvetica, sans-serif; }
        .panel { width: min(920px, calc(100% - 32px)); margin: 48px auto; overflow: hidden; border: 1px solid #dcdcdc; border-radius: 12px; background: #fff; box-shadow: 0 0 12px rgba(0,0,0,.12); }
        .header-logo { height: 100px; padding: 18px 32px; display: flex; align-items: center; }
        .header-logo img { width: 280px; height: 70px; max-width: 100%; object-fit: contain; }
        .content { padding: 20px 44px 40px; }
        h1 { margin: 0 0 12px; text-align: center; font-size: 26px; }
        p { margin: 0 0 24px; color: #64748b; text-align: center; font-size: 16px; line-height: 1.6; }
        label { display: block; margin: 18px 0 8px; color: #1c5e20; font-size: 16px; font-weight: 700; }
        input { width: 100%; min-height: 48px; padding: 12px 14px; border: 1px solid #d1d5db; border-radius: 8px; font: inherit; font-size: 16px; }
        button { width: 100%; margin-top: 18px; min-height: 50px; padding: 12px; border: 0; border-radius: 8px; background: #2a6496; color: #fff; font: inherit; font-size: 16px; font-weight: 700; cursor: pointer; }
        .password-control { position: relative; }
        .password-control input { padding-right: 54px; }
        button.password-toggle { position: absolute; top: 50%; right: 8px; display: flex; width: 36px; height: 36px; min-height: 0; margin: 0; padding: 7px; transform: translateY(-50%); align-items: center; justify-content: center; border: 0; background: transparent; color: #2a6496; cursor: pointer; }
        .password-toggle svg { width: 21px; height: 21px; }
        .password-toggle .eye-closed { display: none; }
        .password-toggle.is-visible .eye-open { display: none; }
        .password-toggle.is-visible .eye-closed { display: block; }
        .message, .error { margin: 14px 0; padding: 10px; border-radius: 5px; }
        .message { background: #dcfce7; color: #166534; }
        .error { background: #fee2e2; color: #991b1b; }
        .back { margin-top: 18px; text-align: center; font-size: 15px; }
        @media (max-width: 560px) {
            .panel { margin: 20px auto; }
            .header-logo { height: 82px; padding: 14px 20px; }
            .header-logo img { width: 240px; height: 60px; }
            .content { padding: 12px 22px 28px; }
            h1 { font-size: 22px; }
        }
        a { color: #2a6496; }
    </style>
</head>
<body>
<main class="panel">
    <div class="header-logo">
        <img src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg"
             alt="University of Liberal Arts Bangladesh"
             title="ULAB"
             width="240"
             height="60">
    </div>
    <div class="content">
        <h1>Forgot Password</h1>
        <p>Enter your information to reset your password.</p>
        <?php if ($error !== ''): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <label for="fullName">Name</label>
            <input id="fullName" name="full_name" type="text" value="<?= e($fullName) ?>" placeholder="Enter your name" autocomplete="name" required>
            <label for="studentId">ID</label>
            <input id="studentId" name="student_id" type="text" value="<?= e($studentId) ?>" placeholder="Enter your ID" inputmode="numeric" pattern="[0-9]{9}" minlength="9" maxlength="9" required>
            <label for="email">Email Address</label>
            <input id="email" name="email" type="email" value="<?= e($email) ?>" placeholder="Enter your registered email" autocomplete="email" required autofocus>
            <label for="password">New Password</label>
            <div class="password-control">
                <input id="password" name="password" type="password" minlength="6" placeholder="Enter new password" autocomplete="new-password" required>
                <button type="button" class="password-toggle" data-target="password" aria-label="Show password" aria-pressed="false">
                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 3l18 18"></path><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"></path><path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9"></path><path d="M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4-.8"></path>
                    </svg>
                </button>
            </div>
            <small>Use at least 6 characters.</small>
            <label for="confirmPassword">Confirm Password</label>
            <div class="password-control">
                <input id="confirmPassword" name="confirm_password" type="password" minlength="6" placeholder="Confirm new password" autocomplete="new-password" required>
                <button type="button" class="password-toggle" data-target="confirmPassword" aria-label="Show password" aria-pressed="false">
                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 3l18 18"></path><path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"></path><path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9"></path><path d="M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4-.8"></path>
                    </svg>
                </button>
            </div>
            <button type="submit">Reset Password</button>
        </form>
        <div class="back"><a href="login.php">Back to login</a></div>
    </div>
</main>
<script>
    document.querySelectorAll('.password-toggle').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            const input = document.getElementById(toggle.dataset.target);
            const showPassword = input.type === 'password';
            input.type = showPassword ? 'text' : 'password';
            toggle.classList.toggle('is-visible', showPassword);
            toggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
            toggle.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
        });
    });
</script>
</body>
</html>
