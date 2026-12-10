<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin'
    || ($me['user_id'] ?? -1) === 0
    || isset($_SESSION['is_permanent_admin']));

if (!$isAdmin) {
    flash('err', 'Access denied. Only admins can manage student accounts.');
    redirect('dashboard.php');
}

ensure_user_ban_schema();
$err = null;
$success = flash('ok');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $studentId = (int)($_POST['student_id'] ?? 0);

    if ($action === 'add') {
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $studentCode = trim($_POST['student_code'] ?? '');
        $phoneInput = trim($_POST['phone'] ?? '');
        $phone = preg_match('/^\d{11}$/', $phoneInput) ? $phoneInput : '';

        if (
            strlen($name) < 2 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($password) < 6 ||
            !preg_match('/^\d{9}$/', $studentCode) ||
            $phone === ''
        ) {
            $err = 'Enter a valid name, email, 9-digit Student ID, +88 plus 11-digit phone number and a password of at least 6 characters.';
        } else {
            try {
                $duplicate = db()->prepare("SELECT COUNT(*) FROM users WHERE email = ? OR student_id = ?");
                $duplicate->execute([$email, $studentCode]);

                if ((int)$duplicate->fetchColumn() > 0) {
                    $err = 'This email or Student ID is already in use.';
                }

                $roleStmt = db()->prepare("SELECT role_id FROM roles WHERE LOWER(role_name) = 'student' LIMIT 1");
                $roleStmt->execute();
                $studentRoleId = $roleStmt->fetchColumn();

                if ($err) {
                    // Keep the validation message and do not create an account.
                } elseif (!$studentRoleId) {
                    $err = 'Student role is not configured.';
                } else {
                    $uploadedImage = null;
                    if (!empty($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                        $image = $_FILES['profile_image'];
                        $mimeExtensions = [
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp'
                        ];

                        if ($image['error'] !== UPLOAD_ERR_OK || $image['size'] > 2 * 1024 * 1024) {
                            $err = 'Profile image upload failed or exceeds 2MB.';
                        } else {
                            $finfo = finfo_open(FILEINFO_MIME_TYPE);
                            $mime = finfo_file($finfo, $image['tmp_name']);
                            finfo_close($finfo);

                            if (!isset($mimeExtensions[$mime])) {
                                $err = 'Profile image must be JPG, PNG or WEBP.';
                            } else {
                                $uploadDir = __DIR__ . '/../uploads/students/';
                                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                                    $err = 'Could not create the student image upload directory.';
                                } else {
                                    $imageName = 'student_' . bin2hex(random_bytes(12)) . '.' . $mimeExtensions[$mime];
                                    if (!move_uploaded_file($image['tmp_name'], $uploadDir . $imageName)) {
                                        $err = 'Could not save the student profile image.';
                                    } else {
                                        $uploadedImage = 'uploads/students/' . $imageName;
                                    }
                                }
                            }
                        }
                    }

                    if (!$err) {
                    $stmt = db()->prepare("
                        INSERT INTO users (full_name, email, password_hash, role_id, student_id, phone, profile_image)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                        try {
                            $stmt->execute([
                                $name,
                                $email,
                                password_hash($password, PASSWORD_DEFAULT),
                                $studentRoleId,
                                $studentCode,
                                $phone,
                                $uploadedImage
                            ]);
                            flash('ok', 'Student account added successfully.');
                            redirect('admin_students.php');
                        } catch (PDOException $ex) {
                            if ($uploadedImage) {
                                @unlink(__DIR__ . '/../' . $uploadedImage);
                            }
                            throw $ex;
                        }
                    }
                }
            } catch (PDOException $ex) {
                $err = (string)($ex->errorInfo[1] ?? '') === '1062'
                    ? 'An account already uses this email.'
                    : 'Could not add the student account.';
            }
        }
    } elseif ($action === 'edit' && $studentId > 0) {
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $studentCode = trim($_POST['student_code'] ?? '');
        $phoneInput = trim($_POST['phone'] ?? '');
        $phone = preg_match('/^\d{11}$/', $phoneInput) ? $phoneInput : '';

        if (
            strlen($name) < 2 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !preg_match('/^\d{9}$/', $studentCode) ||
            $phone === ''
        ) {
            $err = 'Enter a valid name, email, 9-digit Student ID and +88 plus 11-digit phone number.';
        } else {
            $studentStmt = db()->prepare("
                SELECT u.user_id, u.profile_image
                FROM users u
                JOIN roles r ON r.role_id = u.role_id
                WHERE u.user_id = ? AND LOWER(r.role_name) = 'student'
            ");
            $studentStmt->execute([$studentId]);
            $existingStudent = $studentStmt->fetch();

            if (!$existingStudent) {
                $err = 'Student account not found.';
            } else {
                $duplicate = db()->prepare("
                    SELECT COUNT(*) FROM users
                    WHERE user_id <> ? AND (email = ? OR student_id = ?)
                ");
                $duplicate->execute([$studentId, $email, $studentCode]);

                if ((int)$duplicate->fetchColumn() > 0) {
                    $err = 'This email or Student ID is already in use.';
                } else {
                    $oldProfileImage = $existingStudent['profile_image'];
                    $profileImage = $oldProfileImage;
                    $uploadedImage = null;
                    if (!empty($_FILES['profile_image']) && $_FILES['profile_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                        $image = $_FILES['profile_image'];
                        $mimeExtensions = [
                            'image/jpeg' => 'jpg',
                            'image/png' => 'png',
                            'image/webp' => 'webp'
                        ];

                        if ($image['error'] !== UPLOAD_ERR_OK || $image['size'] > 2 * 1024 * 1024) {
                            $err = 'Profile image upload failed or exceeds 2MB.';
                        } else {
                            $finfo = finfo_open(FILEINFO_MIME_TYPE);
                            $mime = finfo_file($finfo, $image['tmp_name']);
                            finfo_close($finfo);

                            if (!isset($mimeExtensions[$mime])) {
                                $err = 'Profile image must be JPG, PNG or WEBP.';
                            } else {
                                $uploadDir = __DIR__ . '/../uploads/students/';
                                if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
                                    $err = 'Could not create the student image upload directory.';
                                } else {
                                    $imageName = 'student_' . bin2hex(random_bytes(12)) . '.' . $mimeExtensions[$mime];
                                    if (!move_uploaded_file($image['tmp_name'], $uploadDir . $imageName)) {
                                        $err = 'Could not save the student profile image.';
                                    } else {
                                        $uploadedImage = 'uploads/students/' . $imageName;
                                        $profileImage = $uploadedImage;
                                    }
                                }
                            }
                        }
                    }

                    if (!$err) {
                        try {
                            $stmt = db()->prepare("
                                UPDATE users
                                SET full_name = ?, email = ?, student_id = ?, phone = ?, profile_image = ?
                                WHERE user_id = ?
                            ");
                            $stmt->execute([$name, $email, $studentCode, $phone, $profileImage, $studentId]);

                            if (
                                $uploadedImage &&
                                is_string($oldProfileImage) &&
                                strpos($oldProfileImage, 'uploads/students/') === 0
                            ) {
                                $oldImagePath = __DIR__ . '/../' . $oldProfileImage;
                                if (is_file($oldImagePath)) {
                                    unlink($oldImagePath);
                                }
                            }
                            flash('ok', 'Student account updated successfully.');
                            redirect('admin_students.php');
                        } catch (PDOException $ex) {
                            if ($uploadedImage) {
                                @unlink(__DIR__ . '/../' . $uploadedImage);
                            }
                            $err = (string)($ex->errorInfo[1] ?? '') === '1062'
                                ? 'An account already uses this email or Student ID.'
                                : 'Could not update this student account.';
                        }
                    }
                }
            }
        }
    } elseif (in_array($action, ['ban', 'unban', 'delete'], true) && $studentId > 0) {
        $studentStmt = db()->prepare("
            SELECT u.user_id
            FROM users u
            JOIN roles r ON r.role_id = u.role_id
            WHERE u.user_id = ? AND LOWER(r.role_name) = 'student'
        ");
        $studentStmt->execute([$studentId]);

        if (!$studentStmt->fetchColumn()) {
            $err = 'Student account not found.';
        } else {
            try {
                if ($action === 'ban') {
                    $untilValue = trim($_POST['banned_until'] ?? '');
                    $reason = trim($_POST['ban_reason'] ?? '');
                    $until = DateTime::createFromFormat('Y-m-d\TH:i', $untilValue);
                    $dateErrors = DateTime::getLastErrors();
                    $dateValid = $until && ($dateErrors === false
                        || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));

                    if (!$dateValid || $until <= new DateTime()) {
                        $err = 'Choose a ban end time in the future.';
                    } else {
                        $stmt = db()->prepare("
                            UPDATE users
                            SET banned_until = ?, ban_reason = ?
                            WHERE user_id = ?
                        ");
                        $stmt->execute([$until->format('Y-m-d H:i:s'), $reason ?: null, $studentId]);
                        flash('ok', 'Student temporarily suspended.');
                        redirect('admin_students.php');
                    }
                } elseif ($action === 'unban') {
                    $stmt = db()->prepare("
                        UPDATE users
                        SET banned_until = NULL, ban_reason = NULL
                        WHERE user_id = ?
                    ");
                    $stmt->execute([$studentId]);
                    flash('ok', 'Student suspension removed.');
                    redirect('admin_students.php');
                } else {
                    $stmt = db()->prepare("
                        UPDATE users
                        SET is_active = 0, banned_until = NULL, ban_reason = NULL
                        WHERE user_id = ?
                    ");
                    $stmt->execute([$studentId]);
                    flash('ok', 'Student account disabled. Registration history was preserved.');
                    redirect('admin_students.php');
                }
            } catch (PDOException $ex) {
                $err = 'Could not update this student account.';
            }
        }
    } else {
        $err = 'Invalid student management action.';
    }
}

$students = db()->query("
    SELECT u.user_id, u.full_name, u.email, u.student_id, u.phone, u.profile_image,
           u.is_active, u.banned_until, u.ban_reason
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE LOWER(r.role_name) = 'student'
    ORDER BY u.full_name
")->fetchAll();

$games = [
    'Badminton' => 'tournament_registrations',
    'Basketball' => 'basketball_registrations',
    'Carrom' => 'carrom_registrations',
    'Cricket' => 'cricket_registrations',
    'Football' => 'football_registrations',
    'Table Tennis' => 'table_tennis_registrations',
    'Volleyball' => 'volleyball_registrations',
    'Hadudu' => null
];
$studentsById = [];
$studentsByEmail = [];
foreach ($students as $index => $student) {
    if (!empty($student['student_id'])) {
        $studentsById[(string)$student['student_id']][] = $index;
    }
    $studentsByEmail[strtolower($student['email'])][] = $index;
    $students[$index]['active_games'] = [];
}

$availableTables = [];
foreach (db()->query("
    SELECT TABLE_NAME
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
") as $table) {
    $availableTables[strtolower($table['TABLE_NAME'])] = true;
}

$markGameActive = static function (string $game, array $identifiers) use (&$students, $studentsById, $studentsByEmail): void {
    $matchedStudents = [];
    foreach ($identifiers as $identifier) {
        if (!is_scalar($identifier)) continue;
        $value = trim((string)$identifier);
        if ($value === '') continue;

        if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
            foreach ($studentsByEmail[strtolower($value)] ?? [] as $studentIndex) {
                $matchedStudents[$studentIndex] = true;
            }
        } else {
            foreach ($studentsById[$value] ?? [] as $studentIndex) {
                $matchedStudents[$studentIndex] = true;
            }
        }
    }

    foreach (array_keys($matchedStudents) as $studentIndex) {
        $students[$studentIndex]['active_games'][$game] = true;
    }
};

foreach ($games as $game => $tableName) {
    if (!$tableName || !isset($availableTables[strtolower($tableName)])) continue;

    foreach (db()->query("SELECT * FROM `{$tableName}`")->fetchAll() as $registration) {
        $identifiers = [
            $registration['student_id'] ?? null,
            $registration['partner_student_id'] ?? null,
            $registration['captain_sid'] ?? null,
            $registration['email'] ?? null,
            $registration['partner_email'] ?? null
        ];

        if (!empty($registration['members_json'])) {
            $members = json_decode($registration['members_json'], true);
            if (is_array($members)) {
                foreach ($members as $member) {
                    if (is_array($member)) {
                        $identifiers[] = $member['sid'] ?? $member['student_id'] ?? null;
                    }
                }
            }
        }

        $markGameActive($game, $identifiers);
    }
}

if (isset($availableTables['registrations'])) {
    $genericRegistrations = db()->query("
        SELECT r.user_id, c.name AS category_name, e.title AS event_title
        FROM registrations r
        JOIN events e ON e.event_id = r.event_id
        JOIN categories c ON c.category_id = e.category_id
        WHERE r.user_id IS NOT NULL
          AND LOWER(r.status) NOT IN ('cancelled', 'rejected', 'inactive')
    ")->fetchAll();

    $studentsByUserId = [];
    foreach ($students as $index => $student) {
        $studentsByUserId[(int)$student['user_id']] = $index;
    }
    foreach ($genericRegistrations as $registration) {
        $userId = (int)$registration['user_id'];
        $categoryName = strtolower(($registration['category_name'] ?? '') . ' ' . ($registration['event_title'] ?? ''));
        if (!isset($studentsByUserId[$userId])) continue;

        foreach ($games as $game => $tableName) {
            if (stripos($categoryName, strtolower($game)) !== false) {
                $students[$studentsByUserId[$userId]]['active_games'][$game] = true;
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
    <title>Student Accounts</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 18px; background: #f4f7fb; color: #1e293b; font-family: Inter, system-ui, sans-serif; }
        .container { width: 100%; max-width: 1400px; margin: auto; }
        .logo-header, .header, .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 24px; margin-bottom: 22px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08); }
        .student-accounts-card { border-radius: 0; padding-bottom: 36px; }
        .student-accounts-card .table-wrap { padding-bottom: 12px; }
        .logo-header { display: flex; align-items: center; min-height: 112px; background: #fff; border-color: #e2e8f0; }
        .header-logo { height: 64px; width: auto; object-fit: contain; }
        .header { display: flex; justify-content: space-between; align-items: center; gap: 14px; }
        h1, h2 { margin: 0; color: #1e293b; }
        h1 { font-size: 24px; }
        h2 { font-size: 19px; margin-bottom: 18px; }
        a { color: #2563eb; text-decoration: none; }
        .add-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; align-items: end; }
        .add-grid .wide { grid-column: span 2; }
        label { display: block; margin-bottom: 7px; color: #475569; font-size: 13px; font-weight: 600; }
        input, select, textarea { width: 100%; padding: 10px 11px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #1e293b; font: inherit; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12); }
        .button { border: 0; border-radius: 7px; padding: 9px 12px; background: #0284c7; color: #fff; font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; }
        .button:hover { background: #0369a1; }
        .button.danger { background: #b91c1c; }
        .button.danger:hover { background: #991b1b; }
        .button.success { background: #15803d; }
        .alert { padding: 13px 15px; border-radius: 8px; margin-bottom: 18px; }
        .alert.error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .alert.success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 850px; }
        th, td { padding: 12px 9px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; font-size: 13px; }
        th { color: #64748b; }
        .actions { display: grid; grid-template-columns: minmax(230px, 1fr) auto; gap: 8px; }
        .edit-details { grid-column: 1 / -1; }
        .edit-details[hidden] { display: none; }
        .edit-toggle { width: auto; }
        .edit-form { display: grid; grid-template-columns: repeat(2, minmax(170px, 1fr)); gap: 8px; padding: 10px 0; }
        .edit-form[hidden] { display: none; }
        .edit-form .wide { grid-column: 1 / -1; }
        .ban-form { display: grid; grid-template-columns: minmax(150px, 1fr) minmax(220px, 1.5fr) auto; gap: 6px; align-items: end; }
        .ban-form input, .ban-form textarea { padding: 8px; font-size: 11px; }
        .ban-form textarea { min-height: 72px; resize: vertical; }
        .status { font-weight: 700; }
        .status.active { color: #86efac; }
        .status.disabled { color: #fca5a5; }
        .status.banned { color: #f59e0b; }
        .table-toolbar { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 16px; }
        .table-toolbar input { width: min(280px, 100%); }
        .table-toolbar select { width: 160px; }
        .game-statuses { display: flex; flex-wrap: wrap; gap: 5px; max-width: 380px; }
        .game-status { border-radius: 12px; padding: 4px 7px; font-size: 10px; white-space: nowrap; }
        .game-status.active { color: #166534; background: #dcfce7; }
        .game-status.inactive { color: #475569; background: #e2e8f0; }
        form { margin: 0; }
        @media (max-width: 760px) { .add-grid { grid-template-columns: 1fr; } .add-grid .wide { grid-column: auto; } .header { align-items: flex-start; flex-direction: column; } .table-toolbar { flex-direction: column; } .table-toolbar input, .table-toolbar select { width: 100%; } }
    </style>
</head>
<body>
<main class="container">
    <div class="logo-header">
        <img class="header-logo" src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg" alt="University of Liberal Arts Bangladesh" title="ULAB">
    </div>

    <?php if ($success): ?><div class="alert success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert error"><?= e($err) ?></div><?php endif; ?>

    <section class="card student-accounts-card">
        <div class="table-toolbar">
            <input id="studentSearch" type="search" placeholder="Search name, email or ID">
            <select id="sportFilter">
                <option value="">All sports</option>
                <?php foreach (array_keys($games) as $game): ?>
                    <option value="<?= e(strtolower($game)) ?>"><?= e($game) ?></option>
                <?php endforeach; ?>
            </select>
            <select id="activityFilter">
                <option value="all">All</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Student ID</th><th>Student</th><th>Phone</th><th>Sports activity</th><th>Account status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($students as $student): ?>
                    <?php
                    $isBanned = !empty($student['banned_until']) && strtotime($student['banned_until']) > time();
                    $statusText = !(int)$student['is_active']
                        ? 'Disabled'
                        : ($isBanned ? 'Banned until ' . date('M j, Y g:i A', strtotime($student['banned_until'])) : 'Active');
                    $statusClass = !(int)$student['is_active'] ? 'disabled' : ($isBanned ? 'banned' : 'active');
                    $activeGames = array_keys($student['active_games']);
                    ?>
                    <tr class="student-row"
                        data-name="<?= e(strtolower($student['full_name'])) ?>"
                        data-email="<?= e(strtolower($student['email'])) ?>"
                        data-student-id="<?= e(strtolower($student['student_id'] ?? '')) ?>"
                        data-active-games="<?= e(strtolower(implode('|', $activeGames))) ?>">
                        <td><?= e($student['student_id'] ?? '') ?></td>
                        <td><?= e($student['full_name']) ?><br><span style="color:#64748b"><?= e($student['email']) ?></span></td>
                        <td><?= e($student['phone'] ?? '') ?></td>
                        <td>
                            <div class="game-statuses">
                                <?php foreach (array_keys($games) as $game): ?>
                                    <?php $gameActive = isset($student['active_games'][$game]); ?>
                                    <span class="game-status <?= $gameActive ? 'active' : 'inactive' ?>">
                                        <?= e($game) ?>: <?= $gameActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td>
                            <span class="status <?= $statusClass ?>"><?= e($statusText) ?></span>
                            <?php if ($isBanned && $student['ban_reason']): ?><br><?= e($student['ban_reason']) ?><?php endif; ?>
                        </td>
                        <td>
                            <div class="actions">
                                <div class="edit-details">
                                    <button type="button" class="button edit-toggle" aria-expanded="false">Edit</button>
                                    <form method="post" enctype="multipart/form-data" class="edit-form" hidden>
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="edit">
                                        <input type="hidden" name="student_id" value="<?= (int)$student['user_id'] ?>">
                                        <div>
                                            <label>Full name</label>
                                            <input name="full_name" required minlength="2" value="<?= e($student['full_name']) ?>">
                                        </div>
                                        <div>
                                            <label>Email</label>
                                            <input type="email" name="email" required value="<?= e($student['email']) ?>">
                                        </div>
                                        <div>
                                            <label>Student ID (9 digits)</label>
                                            <input name="student_code" inputmode="numeric" pattern="[0-9]{9}" minlength="9" maxlength="9" required value="<?= e($student['student_id'] ?? '') ?>">
                                        </div>
                                        <div>
                                            <label>Phone (11 digits)</label>
                                            <input type="tel" name="phone" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" required value="<?= e(preg_match('/^\+88\d{11}$/', (string)($student['phone'] ?? '')) ? substr((string)$student['phone'], 3) : ($student['phone'] ?? '')) ?>">
                                        </div>
                                        <div class="wide">
                                            <label>Replace profile image (JPG, PNG, WEBP; max 2MB)</label>
                                            <input type="file" name="profile_image" accept="image/jpeg,image/png,image/webp">
                                        </div>
                                        <div class="wide"><button class="button" type="submit">Save changes</button></div>
                                    </form>
                                </div>
                                <?php if ((int)$student['is_active']): ?>
                                    <form method="post" class="ban-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="ban">
                                        <input type="hidden" name="student_id" value="<?= (int)$student['user_id'] ?>">
                                        <div><label>Ban until</label><input type="datetime-local" name="banned_until" required></div>
                                        <div><label>Reason</label><textarea name="ban_reason" maxlength="255" rows="3"></textarea></div>
                                        <button class="button" type="submit">Ban</button>
                                    </form>
                                    <?php if ($isBanned): ?>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="unban">
                                            <input type="hidden" name="student_id" value="<?= (int)$student['user_id'] ?>">
                                            <button class="button success" type="submit">Unban</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" onsubmit="return confirm('Disable this student account? Registration history will be kept.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="student_id" value="<?= (int)$student['user_id'] ?>">
                                        <button class="button danger" type="submit">Delete</button>
                                    </form>
                                <?php else: ?>
                                    <span>Account disabled</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$students): ?><tr><td colspan="6">No student accounts found.</td></tr><?php endif; ?>
                <tr id="noFilteredStudents" hidden><td colspan="6">No students match these filters.</td></tr>
                </tbody>
            </table>
        </div>
    </section>
</main>
<script>
const studentRows = Array.from(document.querySelectorAll('.student-row'));
const studentSearch = document.getElementById('studentSearch');
const sportFilter = document.getElementById('sportFilter');
const activityFilter = document.getElementById('activityFilter');
const noFilteredStudents = document.getElementById('noFilteredStudents');

function filterStudents() {
    const search = studentSearch.value.trim().toLowerCase();
    const selectedSport = sportFilter.value;
    const activity = activityFilter.value;
    let visibleRows = 0;

    studentRows.forEach(row => {
        const searchMatches = row.dataset.name.includes(search)
            || row.dataset.email.includes(search)
            || row.dataset.studentId.includes(search);
        const activeGames = row.dataset.activeGames
            ? row.dataset.activeGames.split('|')
            : [];
        const isActive = selectedSport
            ? activeGames.includes(selectedSport)
            : activeGames.length > 0;
        const activityMatches = activity === 'all'
            || (activity === 'active' && isActive)
            || (activity === 'inactive' && !isActive);

        row.hidden = !(searchMatches && activityMatches);
        if (!row.hidden) visibleRows++;
    });

    noFilteredStudents.hidden = visibleRows > 0 || studentRows.length === 0;
}

studentSearch.addEventListener('input', filterStudents);
sportFilter.addEventListener('change', filterStudents);
activityFilter.addEventListener('change', filterStudents);

document.querySelectorAll('.edit-toggle').forEach(function (button) {
    button.addEventListener('click', function () {
        const wrapper = button.closest('.edit-details');
        const form = wrapper.querySelector('.edit-form');
        const isOpen = !form.hidden;

        document.querySelectorAll('.edit-form').forEach(function (openForm) {
            openForm.hidden = true;
            openForm.previousElementSibling.setAttribute('aria-expanded', 'false');
        });

        form.hidden = isOpen;
        button.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
    });
});
</script>
</body>
</html>
