<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin'
    || ($me['user_id'] ?? -1) === 0
    || isset($_SESSION['is_permanent_admin']));

if (!$isAdmin) {
    flash('err', 'Access denied. Only admins can view student accounts.');
    redirect('dashboard.php');
}

ensure_user_ban_schema();

$search = trim($_GET['search'] ?? '');
$sql = "
    SELECT u.user_id, u.full_name, u.email, u.student_id, u.phone,
           u.profile_image, u.is_active, u.banned_until, u.ban_reason
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE LOWER(r.role_name) = 'student'
";
$params = [];
if ($search !== '') {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.student_id LIKE ? OR u.phone LIKE ?)";
    $term = '%' . $search . '%';
    $params = [$term, $term, $term, $term];
}
$sql .= " ORDER BY u.full_name ASC";

$stmt = db()->prepare($sql);
$stmt->execute($params);
$students = $stmt->fetchAll();

$availableTables = [];
foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
    $availableTables[strtolower((string)$tableName)] = true;
}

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
    $students[$index]['active_games'] = [];
    if (!empty($student['student_id'])) {
        $studentsById[(string)$student['student_id']][] = $index;
    }
    if (!empty($student['email'])) {
        $studentsByEmail[strtolower((string)$student['email'])][] = $index;
    }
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
    if (!$tableName) continue;
    if (!isset($availableTables[strtolower($tableName)])) {
        continue;
    }

    $rows = db()->query("SELECT * FROM `{$tableName}`")->fetchAll();
    foreach ($rows as $row) {
        $identifiers = [
            $row['student_id'] ?? null,
            $row['partner_student_id'] ?? null,
            $row['captain_sid'] ?? null,
            $row['email'] ?? null,
            $row['partner_email'] ?? null
        ];
        if (!empty($row['members_json'])) {
            $members = json_decode($row['members_json'], true);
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
    $rows = db()->query("
        SELECT r.user_id, c.name AS category_name, e.title AS event_title
        FROM registrations r
        JOIN events e ON e.event_id = r.event_id
        JOIN categories c ON c.category_id = e.category_id
        WHERE r.user_id IS NOT NULL
          AND LOWER(COALESCE(r.status, 'confirmed')) NOT IN ('cancelled', 'rejected', 'inactive')
    ")->fetchAll();
    $studentsByUserId = [];
    foreach ($students as $index => $student) {
        $studentsByUserId[(int)$student['user_id']] = $index;
    }
    foreach ($rows as $row) {
        $index = $studentsByUserId[(int)$row['user_id']] ?? null;
        if ($index !== null) {
            $categoryName = strtolower((string)(($row['category_name'] ?? '') . ' ' . ($row['event_title'] ?? '')));
            foreach ($games as $game => $tableName) {
                if (stripos($categoryName, strtolower($game)) !== false) {
                    $students[$index]['active_games'][$game] = true;
                }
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
    <title>All Student Accounts</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 18px; background: #f4f7fb; color: #1e293b; font-family: Inter, system-ui, sans-serif; }
        .container { width: 100%; max-width: 1400px; margin: 0 auto; }
        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 24px 24px 36px; box-shadow: 0 8px 24px rgba(15,23,42,.08); }
        .header-row { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 18px; }
        h1 { margin: 0; color: #1e293b; font-size: 20px; }
        .count { display: none; }
        .search-form { display: flex; gap: 8px; margin: 0; }
        .search-form input { flex: 1; min-width: 0; }
        .search-form input, .filter-select { width: 100%; padding: 10px 11px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #1e293b; font: inherit; }
        .search-form input:focus, .filter-select:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,.12); }
        .search-form button { display: none; }
        .manage-link { display: none; }
        .filters { display: flex; align-items: center; justify-content: flex-end; gap: 8px; }
        .filter-select { width: 160px; }
        .toolbar { display: grid; grid-template-columns: minmax(280px, 1fr) auto; align-items: center; gap: 16px; margin-bottom: 16px; }
        .table-wrap { overflow-x: auto; padding-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; min-width: 1100px; }
        th, td { padding: 12px 9px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; font-size: 13px; }
        th { color: #64748b; background: #fff; font-weight: 700; }
        .student { display: flex; align-items: center; gap: 10px; }
        .student-email { color: #64748b; }
        .status { font-weight: 700; }
        .status-active { color: #166534; }
        .status-banned { color: #b45309; }
        .status-disabled { color: #dc2626; }
        .game-statuses { display: flex; flex-wrap: wrap; gap: 5px; max-width: 380px; }
        .game-status { border-radius: 12px; padding: 4px 7px; font-size: 10px; white-space: nowrap; }
        .game-status-active { color: #166534; background: #dcfce7; }
        .game-status-inactive { color: #475569; background: #e2e8f0; }
        .actions { display: grid; grid-template-columns: minmax(280px, 1fr) 62px; gap: 8px; min-width: 360px; align-items: start; }
        .manage-action { grid-column: 1; grid-row: 1; justify-self: start; }
        .ban-placeholder { grid-column: 1 / -1; grid-row: 2; width: 100%; }
        .button.danger { grid-column: 2; grid-row: 1; justify-self: end; }
        .button { border: 0; border-radius: 7px; padding: 9px 12px; background: #0284c7; color: #fff; font: inherit; font-size: 12px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .button:hover { background: #0369a1; }
        .button.danger { background: #b91c1c; }
        .button.danger:hover { background: #991b1b; }
        .button.success { background: #15803d; }
        .manage-action { display: inline-block; }
        .ban-placeholder { display: grid; grid-template-columns: minmax(150px, 1fr) minmax(220px, 1.5fr) auto; gap: 6px; align-items: end; }
        .ban-placeholder input, .ban-placeholder textarea { width: 100%; padding: 8px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; font: inherit; font-size: 11px; }
        .ban-placeholder textarea { min-height: 72px; resize: vertical; }
        .ban-placeholder label { display: block; margin-bottom: 7px; color: #475569; font-size: 13px; font-weight: 600; }
        .empty { padding: 34px 12px; text-align: center; color: #64748b; }
        @media (max-width: 760px) {
            body { padding: 12px; }
            .header-row { align-items: flex-start; flex-direction: column; }
            .toolbar { grid-template-columns: 1fr; }
            .search-form { flex-direction: column; }
            .filters { flex-direction: column; }
            .filter-select { width: 100%; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="card">
        <div class="header-row">
            <div>
                <h1>Student Accounts</h1>
                <span class="count"><?= count($students) ?> student account<?= count($students) === 1 ? '' : 's' ?></span>
            </div>
            <a class="manage-link" href="admin_students.php" target="singlePageFrame">Manage Accounts</a>
        </div>

        <div class="toolbar">
            <form class="search-form" method="get">
                <input id="studentSearch" type="search" name="search" value="<?= e($search) ?>" placeholder="Search name, email or ID">
                <button type="submit">Search</button>
            </form>
            <div class="filters">
                <select id="sportFilter" class="filter-select">
                    <option value="">All sports</option>
                    <?php foreach (array_keys($games) as $game): ?>
                        <option value="<?= e(strtolower($game)) ?>"><?= e($game) ?></option>
                    <?php endforeach; ?>
                </select>
                <select id="activityFilter" class="filter-select">
                    <option value="all">All</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
            </div>
        </div>

        <?php if (!$students): ?>
            <div class="empty">No student accounts found.</div>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Student</th>
                            <th>Phone</th>
                            <th>Sports activity</th>
                            <th>Account status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($students as $student): ?>
                        <?php
                        $isBanned = !empty($student['banned_until']) && strtotime($student['banned_until']) > time();
                        $isActive = (int)($student['is_active'] ?? 1) === 1;
                        $statusClass = 'status-disabled';
                        $statusText = 'Disabled';
                        if ($isActive && $isBanned) {
                            $statusClass = 'status-banned';
                            $statusText = 'Banned until ' . date('M j, Y g:i A', strtotime($student['banned_until']));
                        } elseif ($isActive) {
                            $statusClass = 'status-active';
                            $statusText = 'Active';
                        }
                        $profileImage = trim((string)($student['profile_image'] ?? ''));
                        $initial = strtoupper(substr(trim((string)$student['full_name']), 0, 1));
                        ?>
                        <?php $activeGames = array_keys($student['active_games']); ?>
                        <tr class="student-row"
                            data-name="<?= e(strtolower((string)$student['full_name'])) ?>"
                            data-email="<?= e(strtolower((string)$student['email'])) ?>"
                            data-student-id="<?= e(strtolower((string)($student['student_id'] ?? ''))) ?>"
                            data-active-games="<?= e(strtolower(implode('|', $activeGames))) ?>">
                            <td><?= e($student['student_id'] ?: '') ?></td>
                            <td>
                                <div class="student">
                                    <div><strong><?= e($student['full_name']) ?></strong><br><span class="student-email"><?= e($student['email']) ?></span></div>
                                </div>
                            </td>
                            <td><?= e($student['phone'] ?: '—') ?></td>
                            <td>
                                <div class="game-statuses">
                                    <?php foreach (array_keys($games) as $game): ?>
                                        <?php $gameActive = isset($student['active_games'][$game]); ?>
                                        <span class="game-status <?= $gameActive ? 'game-status-active' : 'game-status-inactive' ?>">
                                            <?= e($game) ?>: <?= $gameActive ? 'Active' : 'Inactive' ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <td>
                                <span class="status <?= $statusClass ?>"><?= e($statusText) ?></span>
                                <?php if ($isBanned && $student['banned_until']): ?>
                                    <br><span class="student-email"><?= e($student['ban_reason']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="actions">
                                    <a class="button manage-action" href="admin_students.php">Edit</a>
                                    <?php if ($isActive): ?>
                                        <div class="ban-placeholder">
                                            <div><label>Ban until</label><input type="datetime-local" disabled></div>
                                            <div><label>Reason</label><textarea disabled></textarea></div>
                                            <a class="button" href="admin_students.php">Ban</a>
                                        </div>
                                        <a class="button danger" href="admin_students.php">Delete</a>
                                    <?php endif; ?>
                                    <?php if ($isBanned): ?>
                                        <a class="button success" href="admin_students.php">Unban</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
const studentRows = Array.from(document.querySelectorAll('.student-row'));
const studentSearch = document.querySelector('.search-form input[name="search"]');
const sportFilter = document.getElementById('sportFilter');
const activityFilter = document.getElementById('activityFilter');

function filterStudents() {
    const search = studentSearch.value.trim().toLowerCase();
    const selectedSport = sportFilter.value;
    const activity = activityFilter.value;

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
    });
}

studentSearch.addEventListener('input', filterStudents);
sportFilter.addEventListener('change', filterStudents);
activityFilter.addEventListener('change', filterStudents);
</script>
</body>
</html>
