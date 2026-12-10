<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin'
    || ($me['user_id'] ?? -1) === 0
    || isset($_SESSION['is_permanent_admin']));
if (!$isAdmin) {
    flash('err', 'Access Denied. Only Admins can view all registrations.');
    redirect('dashboard.php');
}

ensure_pending_sport_registration_schema();
$adminRegistrationSources = registration_admin_sources();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_registration') {
    verify_csrf();

    $sourceTable = (string)($_POST['source_table'] ?? '');
    $sourceId = (int)($_POST['source_id'] ?? 0);
    $eventId = (int)($_POST['event_id'] ?? 0);
    $returnCategory = (int)($_POST['category'] ?? 0);
    $sourceConfig = $adminRegistrationSources[$sourceTable] ?? null;

    if (!$sourceConfig || $sourceId <= 0 || ($sourceConfig['event_scoped'] && $eventId <= 0)) {
        flash('err', 'Invalid registration selected for deletion.');
    } else {
        $idColumn = $sourceConfig['id_column'];
        if ($sourceConfig['event_scoped']) {
            $delete = db()->prepare("DELETE FROM `{$sourceTable}` WHERE `{$idColumn}` = ? AND event_id = ?");
            $delete->execute([$sourceId, $eventId]);
        } else {
            $delete = db()->prepare("DELETE FROM `{$sourceTable}` WHERE `{$idColumn}` = ?");
            $delete->execute([$sourceId]);
        }
        $deleted = $delete->rowCount() > 0;
        flash($deleted ? 'ok' : 'err', $deleted
            ? 'Registration deleted successfully.'
            : 'Registration could not be found.');
    }

    $redirectUrl = 'admin_all_registrations.php';
    if ($returnCategory > 0) {
        $redirectUrl .= '?category=' . $returnCategory;
    }
    redirect($redirectUrl);
}

$successMessage = flash('ok');
$errorMessage = flash('err');
$pendingSportRegistrations = db()->query("
    SELECT registration_id, sport, player_name, student_id, department, email,
           phone, category, registration_data, created_at
    FROM pending_sport_registrations
    WHERE status = 'pending'
    ORDER BY created_at DESC
")->fetchAll();

$availableTables = [];
foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
    $availableTables[strtolower((string)$tableName)] = true;
}

$sourceDefinitions = [
    'football_registrations' => "
        SELECT id AS source_id, 'football_registrations' AS source_table, event_id,
               CONVERT(player_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS player_name,
               CONVERT(email USING utf8mb4) COLLATE utf8mb4_unicode_ci AS email,
               CONVERT(student_id USING utf8mb4) COLLATE utf8mb4_unicode_ci AS student_id,
               CONVERT(department USING utf8mb4) COLLATE utf8mb4_unicode_ci AS department,
               CONVERT(phone USING utf8mb4) COLLATE utf8mb4_unicode_ci AS phone,
               CONVERT(team_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS team_name,
               CONVERT(category USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_category,
               'confirmed' COLLATE utf8mb4_unicode_ci AS registration_status
        FROM football_registrations
    ",
    'cricket_registrations' => "
        SELECT id AS source_id, 'cricket_registrations' AS source_table, event_id,
               CONVERT(player_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS player_name,
               CONVERT(email USING utf8mb4) COLLATE utf8mb4_unicode_ci AS email,
               CONVERT(student_id USING utf8mb4) COLLATE utf8mb4_unicode_ci AS student_id,
               CONVERT(department USING utf8mb4) COLLATE utf8mb4_unicode_ci AS department,
               CONVERT(phone USING utf8mb4) COLLATE utf8mb4_unicode_ci AS phone,
               CONVERT(team_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS team_name,
               CONVERT(category USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_category,
               'confirmed' COLLATE utf8mb4_unicode_ci AS registration_status
        FROM cricket_registrations
    ",
    'basketball_registrations' => "
        SELECT id AS source_id, 'basketball_registrations' AS source_table, event_id,
               CONVERT(player_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS player_name,
               CONVERT(email USING utf8mb4) COLLATE utf8mb4_unicode_ci AS email,
               CONVERT(student_id USING utf8mb4) COLLATE utf8mb4_unicode_ci AS student_id,
               CONVERT(department USING utf8mb4) COLLATE utf8mb4_unicode_ci AS department,
               CONVERT(phone USING utf8mb4) COLLATE utf8mb4_unicode_ci AS phone,
               CONVERT(team_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS team_name,
               CONVERT(category USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_category,
               'confirmed' COLLATE utf8mb4_unicode_ci AS registration_status
        FROM basketball_registrations
    ",
    'volleyball_registrations' => "
        SELECT id AS source_id, 'volleyball_registrations' AS source_table, event_id,
               CONVERT(player_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS player_name,
               CONVERT(email USING utf8mb4) COLLATE utf8mb4_unicode_ci AS email,
               CONVERT(student_id USING utf8mb4) COLLATE utf8mb4_unicode_ci AS student_id,
               CONVERT(department USING utf8mb4) COLLATE utf8mb4_unicode_ci AS department,
               CONVERT(phone USING utf8mb4) COLLATE utf8mb4_unicode_ci AS phone,
               CONVERT(team_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS team_name,
               CONVERT(category USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_category,
               'confirmed' COLLATE utf8mb4_unicode_ci AS registration_status
        FROM volleyball_registrations
    ",
    'carrom_registrations' => "
        SELECT id AS source_id, 'carrom_registrations' AS source_table, event_id,
               CONVERT(player_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS player_name,
               CONVERT(email USING utf8mb4) COLLATE utf8mb4_unicode_ci AS email,
               CONVERT(student_id USING utf8mb4) COLLATE utf8mb4_unicode_ci AS student_id,
               CONVERT(department USING utf8mb4) COLLATE utf8mb4_unicode_ci AS department,
               CONVERT(phone USING utf8mb4) COLLATE utf8mb4_unicode_ci AS phone,
               CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS team_name,
               CONVERT(category USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_category,
               'confirmed' COLLATE utf8mb4_unicode_ci AS registration_status
        FROM carrom_registrations
    ",
    'table_tennis_registrations' => "
        SELECT id AS source_id, 'table_tennis_registrations' AS source_table, event_id,
               CONVERT(player_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS player_name,
               CONVERT(email USING utf8mb4) COLLATE utf8mb4_unicode_ci AS email,
               CONVERT(student_id USING utf8mb4) COLLATE utf8mb4_unicode_ci AS student_id,
               CONVERT(department USING utf8mb4) COLLATE utf8mb4_unicode_ci AS department,
               CONVERT(phone USING utf8mb4) COLLATE utf8mb4_unicode_ci AS phone,
               CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS team_name,
               CONVERT(game_type USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_category,
               'confirmed' COLLATE utf8mb4_unicode_ci AS registration_status
        FROM table_tennis_registrations
    ",
    'tournament_registrations' => "
        SELECT id AS source_id, 'tournament_registrations' AS source_table, event_id,
               CONVERT(player_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS player_name,
               CONVERT(email USING utf8mb4) COLLATE utf8mb4_unicode_ci AS email,
               CONVERT(student_id USING utf8mb4) COLLATE utf8mb4_unicode_ci AS student_id,
               CONVERT(department USING utf8mb4) COLLATE utf8mb4_unicode_ci AS department,
               CONVERT(phone USING utf8mb4) COLLATE utf8mb4_unicode_ci AS phone,
               CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS team_name,
               CONVERT(category USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_category,
               'confirmed' COLLATE utf8mb4_unicode_ci AS registration_status
        FROM tournament_registrations
    "
];

$sourceQueries = [];
$customTablesWithUser = [];
foreach ($sourceDefinitions as $tableName => $query) {
    if (empty($availableTables[$tableName])) {
        continue;
    }

    $sourceQueries[] = $query;
    $columns = array_map('strtolower', db()->query("SHOW COLUMNS FROM `{$tableName}`")->fetchAll(PDO::FETCH_COLUMN, 0));
    if (in_array('event_id', $columns, true) && in_array('user_id', $columns, true)) {
        $customTablesWithUser[] = $tableName;
    }
}

if (!empty($availableTables['registrations']) && !empty($availableTables['users'])) {
    $dedupeConditions = [];
    foreach ($customTablesWithUser as $index => $tableName) {
        $alias = 'custom_' . $index;
        $dedupeConditions[] = "NOT EXISTS (
            SELECT 1 FROM `{$tableName}` {$alias}
            WHERE {$alias}.event_id = r.event_id AND {$alias}.user_id = r.user_id
        )";
    }
    $dedupeSql = $dedupeConditions
        ? ' AND ' . implode(' AND ', $dedupeConditions)
        : '';

    $sourceQueries[] = "
        SELECT r.registration_id AS source_id, 'registrations' AS source_table, r.event_id,
               CONVERT(u.full_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS player_name,
               CONVERT(u.email USING utf8mb4) COLLATE utf8mb4_unicode_ci AS email,
               CONVERT(u.student_id USING utf8mb4) COLLATE utf8mb4_unicode_ci AS student_id,
               CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS department,
               CONVERT(u.phone USING utf8mb4) COLLATE utf8mb4_unicode_ci AS phone,
               CONVERT(NULL USING utf8mb4) COLLATE utf8mb4_unicode_ci AS team_name,
               CONVERT(e.title USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_category,
               CONVERT(r.status USING utf8mb4) COLLATE utf8mb4_unicode_ci AS registration_status
        FROM registrations r
        JOIN users u ON u.user_id = r.user_id
        JOIN events e ON e.event_id = r.event_id
        WHERE LOWER(COALESCE(r.status, 'confirmed')) NOT IN ('cancelled', 'rejected', 'inactive')
        {$dedupeSql}
    ";
}

if (!$sourceQueries) {
    throw new RuntimeException('No registration tables are available.');
}
$registrationUnion = implode("\nUNION ALL\n", $sourceQueries);

$categories = db()->query("
    SELECT category_id, name
    FROM categories
    WHERE LOWER(TRIM(name)) NOT IN ('workshop', 'seminar', 'sports')
    ORDER BY name
")->fetchAll();

$countStmt = db()->query("
    SELECT c.category_id, COUNT(r.source_id) AS registration_count
    FROM categories c
    LEFT JOIN events e ON e.category_id = c.category_id
    LEFT JOIN ({$registrationUnion}) r ON r.event_id = e.event_id
    WHERE LOWER(TRIM(c.name)) NOT IN ('workshop', 'seminar', 'sports')
    GROUP BY c.category_id
");
$registrationCounts = [];
foreach ($countStmt->fetchAll() as $row) {
    $registrationCounts[(int)$row['category_id']] = (int)$row['registration_count'];
}
foreach ($pendingSportRegistrations as $pendingRegistration) {
    foreach ($categories as $category) {
        if (event_matches_sport(['category_name' => $category['name']], $pendingRegistration['sport'])) {
            $categoryId = (int)$category['category_id'];
            $registrationCounts[$categoryId] = ($registrationCounts[$categoryId] ?? 0) + 1;
            break;
        }
    }
}

$selectedCategoryId = filter_input(INPUT_GET, 'category', FILTER_VALIDATE_INT);
$selectedCategoryId = $selectedCategoryId ? (int)$selectedCategoryId : 0;
$selectedCategory = null;
foreach ($categories as $category) {
    if ((int)$category['category_id'] === $selectedCategoryId) {
        $selectedCategory = $category;
        break;
    }
}

$registrations = [];
if ($selectedCategory) {
    $stmt = db()->prepare("
        SELECT r.source_id, r.source_table, r.event_id, r.player_name, r.email, r.student_id, r.department, r.phone,
               r.team_name, r.registration_category, r.registration_status, e.title AS event_title
        FROM ({$registrationUnion}) r
        JOIN events e ON e.event_id = r.event_id
        WHERE e.category_id = ?
        ORDER BY e.title, r.player_name
    ");
    $stmt->execute([$selectedCategoryId]);
    $registrations = $stmt->fetchAll();

    foreach ($pendingSportRegistrations as $pendingRegistration) {
        if (!event_matches_sport(['category_name' => $selectedCategory['name']], $pendingRegistration['sport'])) {
            continue;
        }

        $registrationData = json_decode($pendingRegistration['registration_data'], true);
        $pendingTeamName = is_array($registrationData) ? ($registrationData['team_name'] ?? null) : null;
        $registrations[] = [
            'source_id' => (int)$pendingRegistration['registration_id'],
            'source_table' => 'pending_sport_registrations',
            'event_id' => 0,
            'player_name' => $pendingRegistration['player_name'],
            'email' => $pendingRegistration['email'],
            'student_id' => $pendingRegistration['student_id'],
            'department' => $pendingRegistration['department'],
            'phone' => $pendingRegistration['phone'],
            'team_name' => is_scalar($pendingTeamName) ? (string)$pendingTeamName : null,
            'registration_category' => $pendingRegistration['category'],
            'registration_status' => 'pending',
            'event_title' => 'Pending event assignment'
        ];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>View All Registered</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { min-height: 100vh; margin: 0; padding: 32px 16px; background: #f4f7fb; color: #1e293b; font-family: Inter, system-ui, sans-serif; }
        .container { width: 100%; max-width: 1400px; margin: 0 auto; }
        .logo-header, .header, .card { margin-bottom: 20px; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08); }
        .logo-header { display: flex; align-items: center; min-height: 112px; }
        .header-logo { height: 64px; width: auto; object-fit: contain; }
        .header { display: flex; justify-content: space-between; align-items: center; gap: 14px; }
        h1, h2 { margin: 0; color: #1e293b; }
        h1 { font-size: 22px; }
        h2 { margin-bottom: 16px; font-size: 19px; }
        a { color: #2563eb; text-decoration: none; }
        a:hover { color: #1d4ed8; text-decoration: underline; }
        .sport-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 16px; }
        .sport-card { display: block; padding: 18px; border: 1px solid #dbe3ee; border-radius: 9px; background: #fff; color: #1e293b; text-decoration: none; }
        .sport-card:hover, .sport-card.active { border-color: #93c5fd; background: #eff6ff; text-decoration: none; }
        .sport-name { font-weight: 700; }
        .count { margin-top: 7px; color: #64748b; font-size: 13px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 980px; }
        th, td { padding: 11px 12px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; font-size: 13px; }
        th { background: #f8fafc; color: #475569; font-weight: 600; }
        .empty { padding: 24px 0; color: #64748b; text-align: center; }
        .actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
        .flash { margin-bottom: 16px; padding: 11px 14px; border-radius: 7px; }
        .flash.success { background: #dcfce7; color: #166534; }
        .flash.error { background: #fee2e2; color: #991b1b; }
        .row-actions { display: flex; align-items: center; gap: 8px; }
        .row-actions a, .row-actions button { padding: 7px 10px; border: 0; border-radius: 6px; color: #fff; font: inherit; font-size: 12px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .edit-action { background: #2563eb; }
        .delete-action { background: #dc2626; }
        .back-link { display: inline-block; padding: 9px 13px; border-radius: 7px; background: #2563eb; color: #fff; font-size: 13px; font-weight: 600; }
        @media (max-width: 600px) {
            body { padding: 18px 10px; }
            .header, .card { padding: 18px; }
            .header { align-items: flex-start; flex-direction: column; }
            .actions { align-items: flex-start; flex-direction: column; }
        }
    </style>
</head>
<body>
<main class="container">
    <div class="logo-header">
        <img class="header-logo" src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg" alt="University of Liberal Arts Bangladesh" title="ULAB">
    </div>
    <header class="header">
        <h1>View All Registered</h1>
        <a href="dashboard.php">&larr; Back to Dashboard</a>
    </header>
    <?php if ($successMessage): ?><div class="flash success"><?= e($successMessage) ?></div><?php endif; ?>
    <?php if ($errorMessage): ?><div class="flash error"><?= e($errorMessage) ?></div><?php endif; ?>

    <section class="card">
        <h2><?= $selectedCategory ? 'Choose another sport' : 'All Sports & Games' ?></h2>
        <div class="sport-grid">
            <?php foreach ($categories as $category): ?>
                <?php $categoryId = (int)$category['category_id']; ?>
                <a class="sport-card <?= $categoryId === $selectedCategoryId ? 'active' : '' ?>"
                   href="admin_all_registrations.php?category=<?= $categoryId ?>">
                    <div class="sport-name"><?= e($category['name']) ?></div>
                    <div class="count"><?= $registrationCounts[$categoryId] ?? 0 ?> registration(s)</div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($selectedCategory): ?>
        <section class="card">
            <div class="actions">
                <h2><?= e($selectedCategory['name']) ?> Registrations</h2>
                <a class="back-link" href="admin_all_registrations.php">&larr; All Sports</a>
            </div>
            <?php if (!$registrations): ?>
                <div class="empty">No registrations found for this sport yet.</div>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Event</th>
                                <th>Player / Representative</th>
                                <th>Student ID</th>
                                <th>Department</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Team</th>
                                <th>Category</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($registrations as $registration): ?>
                            <?php
                                $sourceTable = (string)($registration['source_table'] ?? '');
                                $sourceConfig = $adminRegistrationSources[$sourceTable] ?? null;
                                $sourceId = (int)($registration['source_id'] ?? 0);
                                $eventId = (int)($registration['event_id'] ?? 0);
                            ?>
                                <tr>
                                    <td><?= e($registration['event_title']) ?></td>
                                    <td><?= e($registration['player_name'] ?: 'Not provided') ?></td>
                                    <td><?= e($registration['student_id'] ?: '—') ?></td>
                                    <td><?= e($registration['department'] ?: '—') ?></td>
                                    <td><?= e($registration['email'] ?: '—') ?></td>
                                    <td><?= e($registration['phone'] ?: '—') ?></td>
                                    <td><?= e($registration['team_name'] ?: '—') ?></td>
                                    <td><?= e($registration['registration_category'] ?: '—') ?></td>
                                    <td><?= e($registration['registration_status'] ?: 'confirmed') ?></td>
                                    <td>
                                        <?php if ($sourceConfig && $sourceId > 0): ?>
                                            <div class="row-actions">
                                                <a class="edit-action" href="admin_registration_edit.php?source_table=<?= rawurlencode($sourceTable) ?>&amp;source_id=<?= $sourceId ?>&amp;event_id=<?= $eventId ?>&amp;category=<?= $selectedCategoryId ?>">Edit</a>
                                                <form method="post" onsubmit="return confirm('Delete this registration?');">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete_registration">
                                                    <input type="hidden" name="source_table" value="<?= e($sourceTable) ?>">
                                                    <input type="hidden" name="source_id" value="<?= $sourceId ?>">
                                                    <input type="hidden" name="event_id" value="<?= $eventId ?>">
                                                    <input type="hidden" name="category" value="<?= $selectedCategoryId ?>">
                                                    <button class="delete-action" type="submit">Delete</button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
