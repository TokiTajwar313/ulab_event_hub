<?php
require_once __DIR__ . '/../includes/functions.php';

if (current_user()) {
    redirect('dashboard.php');
}

ensure_password_reset_schema();
$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$tokenIsWellFormed = (bool)preg_match('/^[a-f0-9]{64}$/', $token);
$reset = null;
if ($tokenIsWellFormed) {
    $stmt = db()->prepare("
        SELECT reset_id, user_id, attempts
        FROM password_resets
        WHERE token_hash = ? AND expires_at > NOW()
          AND verified_at IS NULL AND attempts < 5
        LIMIT 1
    ");
    $stmt->execute([hash('sha256', $token)]);
    $reset = $stmt->fetch() ?: null;
}

$resetUser = null;
if ($reset) {
    $userStmt = db()->prepare("
        SELECT u.full_name, u.student_id, u.email
        FROM users u
        JOIN roles r ON r.role_id = u.role_id
        WHERE u.user_id = ? AND u.is_active = 1
          AND LOWER(r.role_name) = 'student'
          AND LOWER(u.email) <> 'admin@ulab.edu.bd'
        LIMIT 1
    ");
    $userStmt->execute([(int)$reset['user_id']]);
    $resetUser = $userStmt->fetch() ?: null;
    if (!$resetUser) {
        $reset = null;
    }
}

$fullName = trim((string)($_POST['full_name'] ?? ($resetUser['full_name'] ?? '')));
$studentId = trim((string)($_POST['student_id'] ?? ($resetUser['student_id'] ?? '')));
$email = trim((string)($_POST['email'] ?? ($resetUser['email'] ?? '')));
$error = '';
if (!$reset) {
    $error = 'This reset link is invalid, expired, or already used.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if (strcasecmp($fullName, (string)$resetUser['full_name']) !== 0
        || $studentId !== (string)$resetUser['student_id']
        || strcasecmp($email, (string)$resetUser['email']) !== 0) {
        $error = 'Name, Student ID, and email do not match this account.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'The passwords do not match.';
    }

    if ($error !== '') {
        db()->prepare('UPDATE password_resets SET attempts = attempts + 1 WHERE reset_id = ?')
            ->execute([(int)$reset['reset_id']]);
        if ((int)$reset['attempts'] >= 4) {
            $error = 'Too many attempts. Request a new reset link.';
        }
    } else {
        try {
            db()->beginTransaction();
            $lock = db()->prepare("
                SELECT reset_id, user_id
                FROM password_resets
                WHERE reset_id = ? AND token_hash = ? AND expires_at > NOW()
                  AND verified_at IS NULL AND attempts < 5
                FOR UPDATE
            ");
            $lock->execute([(int)$reset['reset_id'], hash('sha256', $token)]);
            $lockedReset = $lock->fetch();
            if (!$lockedReset) {
                db()->rollBack();
                $error = 'This reset link is invalid, expired, or already used.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $updateUser = db()->prepare('UPDATE users SET password_hash = ? WHERE user_id = ? AND is_active = 1');
                $updateUser->execute([$passwordHash, (int)$lockedReset['user_id']]);
                if ($updateUser->rowCount() !== 1) {
                    throw new RuntimeException('The account password could not be updated.');
                }

                db()->prepare('UPDATE password_resets SET verified_at = NOW() WHERE reset_id = ?')
                    ->execute([(int)$lockedReset['reset_id']]);
                db()->prepare('DELETE FROM password_resets WHERE user_id = ? AND reset_id <> ?')
                    ->execute([(int)$lockedReset['user_id'], (int)$lockedReset['reset_id']]);
                db()->commit();
                flash('ok', 'Password Reset Successful!');
                redirect('login.php');
            }
        } catch (Throwable $ex) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            error_log('Password reset failed: ' . $ex->getMessage());
            $error = 'The password could not be updated. Please request a new reset link.';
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
        .panel { width: min(640px, calc(100% - 32px)); margin: 40px auto; overflow: hidden; border: 1px solid #dcdcdc; border-radius: 10px; background: #fff; box-shadow: 0 0 8px rgba(0,0,0,.1); }
        .header-logo { height: 80px; padding: 15px 20px; display: flex; align-items: center; }
        .header-logo img { width: 240px; height: 60px; max-width: 100%; object-fit: contain; }
        .content { padding: 8px 10px 20px; }
        h1 { margin: 0 0 8px; text-align: center; font-size: 20px; }
        .intro { margin: 0 0 18px; color: #64748b; text-align: center; font-size: 13px; }
        label { display: block; margin: 12px 0 6px; color: #1c5e20; font-size: 13px; font-weight: 700; }
        input { width: 100%; min-height: 36px; padding: 9px; border: 1px solid #d1d5db; border-radius: 7px; font: inherit; }
        button { width: 100%; margin-top: 10px; min-height: 38px; padding: 9px; border: 0; border-radius: 7px; background: #2a6496; color: #fff; font: inherit; font-size: 13px; font-weight: 700; cursor: pointer; }
        .error { margin-bottom: 14px; padding: 10px; border-radius: 5px; background: #fee2e2; color: #991b1b; }
        .back { margin-top: 12px; text-align: center; font-size: 13px; }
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
        <p class="intro">Enter your information to reset your password.</p>
        <?php if ($error !== ''): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($reset): ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <label for="fullName">Name</label>
                <input id="fullName" name="full_name" type="text" value="<?= e($fullName) ?>" placeholder="Enter your name" autocomplete="name" required>
                <label for="studentId">ID</label>
                <input id="studentId" name="student_id" type="text" value="<?= e($studentId) ?>" placeholder="Enter 9-digit ID" inputmode="numeric" pattern="[0-9]{9}" minlength="9" maxlength="9" required>
                <label for="email">Email Address</label>
                <input id="email" name="email" type="email" value="<?= e($email) ?>" placeholder="Enter your registered email" autocomplete="email" required>
                <label for="password">New Password</label>
                <input id="password" name="password" type="password" minlength="6" placeholder="Enter new password" autocomplete="new-password" required>
                <label for="confirmPassword">Confirm Password</label>
                <input id="confirmPassword" name="confirm_password" type="password" minlength="6" placeholder="Confirm new password" autocomplete="new-password" required>
                <button type="submit">Reset Password</button>
            </form>
        <?php endif; ?>
        <div class="back"><a href="login.php">Back to login</a></div>
    </div>
</main>
</body>
</html>
