<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin'
    || ($me['user_id'] ?? -1) === 0
    || isset($_SESSION['is_permanent_admin']));
if (!$isAdmin) {
    flash('err', 'Access denied. Only admins can edit registrations.');
    redirect('dashboard.php');
}

$sources = registration_admin_sources();
$sourceTable = (string)($_GET['source_table'] ?? '');
$sourceConfig = $sources[$sourceTable] ?? null;
$sourceId = (int)($_GET['source_id'] ?? 0);
$eventId = (int)($_GET['event_id'] ?? 0);
$returnCategory = (int)($_GET['category'] ?? 0);

if (!$sourceConfig || $sourceId <= 0
    || ($sourceConfig['event_scoped'] && $eventId <= 0)) {
    http_response_code(400);
    exit('Invalid registration selected.');
}

$columns = array_map(
    'strtolower',
    db()->query("SHOW COLUMNS FROM `{$sourceTable}`")->fetchAll(PDO::FETCH_COLUMN, 0)
);
$allEditableFields = [
    'status' => 'Registration Status',
    'player_name' => 'Player / Representative',
    'student_id' => 'Student ID',
    'department' => 'Department',
    'batch' => 'Batch',
    'gender' => 'Gender',
    'email' => 'Email',
    'phone' => 'Phone',
    'team_name' => 'Team',
    'category' => 'Category',
    'group_name' => 'Group',
    'game_type' => 'Game Type',
    'captain_name' => 'Captain Name',
    'captain_sid' => 'Captain Student ID',
    'captain_phone' => 'Captain Phone',
    'partner_name' => 'Partner Name',
    'partner_email' => 'Partner Email',
    'partner_student_id' => 'Partner Student ID',
    'partner_department' => 'Partner Department',
    'partner_batch' => 'Partner Batch',
    'partner_phone' => 'Partner Phone',
    'emergency_name' => 'Emergency Contact Name',
    'emergency_relation' => 'Emergency Contact Relation',
    'emergency_phone' => 'Emergency Contact Phone',
    'tshirt_size' => 'T-shirt Size',
    'jersey_size' => 'Jersey Size',
    'experience' => 'Experience',
    'match_date' => 'Match Date',
    'match_time' => 'Match Time',
    'venue' => 'Venue'
];
$idColumn = $sourceConfig['id_column'];

if ($sourceConfig['event_scoped']) {
    $stmt = db()->prepare("SELECT * FROM `{$sourceTable}` WHERE `{$idColumn}` = ? AND event_id = ?");
    $stmt->execute([$sourceId, $eventId]);
} else {
    $stmt = db()->prepare("SELECT * FROM `{$sourceTable}` WHERE `{$idColumn}` = ?");
    $stmt->execute([$sourceId]);
}
$record = $stmt->fetch();
if (!$record) {
    http_response_code(404);
    exit('Registration not found.');
}

$registrationData = [];
if ($sourceTable === 'pending_sport_registrations') {
    $registrationData = json_decode((string)($record['registration_data'] ?? ''), true);
    if (!is_array($registrationData)) {
        $registrationData = [];
    }
}
$availableFields = $columns;
if ($sourceTable === 'pending_sport_registrations') {
    $availableFields = array_unique(array_merge($columns, array_keys($registrationData)));
}
$editableFields = array_intersect_key($allEditableFields, array_flip($availableFields));
if ($sourceTable !== 'registrations') {
    unset($editableFields['status']);
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postedFields = $_POST['fields'] ?? [];
    if (!is_array($postedFields)) {
        $postedFields = [];
    }

    $updates = [];
    foreach ($editableFields as $field => $label) {
        if (array_key_exists($field, $postedFields) && is_scalar($postedFields[$field])) {
            $updates[$field] = trim((string)$postedFields[$field]);
        }
    }

    foreach (['player_name', 'student_id', 'department', 'batch', 'email', 'phone'] as $requiredField) {
        if (isset($editableFields[$requiredField]) && ($updates[$requiredField] ?? '') === '') {
            $error = $editableFields[$requiredField] . ' is required.';
            break;
        }
    }
    if ($error === '' && isset($updates['email']) && !filter_var($updates['email'], FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    }
    if ($error === '' && isset($updates['status'])
        && !in_array($updates['status'], ['confirmed', 'cancelled', 'rejected'], true)) {
        $error = 'Please select a valid registration status.';
    }
    if ($error === '' && isset($updates['student_id'])
        && !preg_match('/^\d{1,9}$/', $updates['student_id'])
        && $updates['student_id'] !== (string)($record['student_id'] ?? '')) {
        $error = 'Student ID must contain up to 9 digits.';
    }
    if ($error === '' && isset($updates['phone'])
        && !preg_match('/^(?:01\d{9}|\+8801\d{9}|8801\d{9})$/', $updates['phone'])
        && $updates['phone'] !== (string)($record['phone'] ?? '')) {
        $error = 'Please enter a valid Bangladesh phone number.';
    }

    if ($error === '') {
        try {
            if ($sourceTable === 'pending_sport_registrations') {
                $registrationData = array_merge($registrationData, $updates);
                $json = json_encode($registrationData, JSON_UNESCAPED_UNICODE);
                if ($json === false) {
                    throw new RuntimeException('Could not encode registration details.');
                }
                $updates['registration_data'] = $json;
            }

            if ($updates) {
                $setParts = [];
                $values = [];
                foreach ($updates as $field => $value) {
                    if ($field === 'registration_data') {
                        $setParts[] = '`registration_data` = ?';
                    } elseif (in_array($field, $columns, true)) {
                        $setParts[] = "`{$field}` = ?";
                    } else {
                        continue;
                    }
                    $values[] = $value;
                }

                if ($setParts) {
                    $sql = "UPDATE `{$sourceTable}` SET " . implode(', ', $setParts)
                        . " WHERE `{$idColumn}` = ?";
                    $values[] = $sourceId;
                    if ($sourceConfig['event_scoped']) {
                        $sql .= ' AND event_id = ?';
                        $values[] = $eventId;
                    }
                    $update = db()->prepare($sql);
                    $update->execute($values);
                }
            }

            flash('ok', 'Registration updated successfully.');
            $redirectUrl = 'admin_all_registrations.php';
            if ($returnCategory > 0) {
                $redirectUrl .= '?category=' . $returnCategory;
            }
            redirect($redirectUrl);
        } catch (Throwable $ex) {
            error_log('Registration update failed: ' . $ex->getMessage());
            $error = 'Registration could not be updated.';
        }
    }

    $record = array_merge($record, $updates);
    if ($sourceTable === 'pending_sport_registrations' && isset($updates['registration_data'])) {
        $registrationData = json_decode($updates['registration_data'], true) ?: [];
    }
}

$sport = $sourceTable === 'pending_sport_registrations'
    ? (string)($record['sport'] ?? 'Sport')
    : (string)($sourceConfig['sport'] ?? 'Registration');
$valueFor = static function (string $field) use ($record, $registrationData): string {
    $value = $record[$field] ?? $registrationData[$field] ?? '';
    return e(is_scalar($value) ? (string)$value : '');
};
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit <?= e($sport) ?> Registration</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 28px 16px; background: #f4f7fb; color: #1e293b; font-family: Arial, sans-serif; }
        main { max-width: 1000px; margin: 0 auto; padding: 26px; border: 1px solid #dbe3ee; border-radius: 12px; background: #fff; }
        h1 { margin: 0 0 20px; font-size: 22px; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        label { display: block; font-weight: 700; }
        input, textarea { width: 100%; margin-top: 7px; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font: inherit; }
        .error { margin-bottom: 16px; padding: 10px; border-radius: 6px; background: #fee2e2; color: #991b1b; }
        .actions { display: flex; gap: 10px; margin-top: 22px; }
        button, .back { padding: 10px 16px; border: 0; border-radius: 6px; background: #2563eb; color: white; font-weight: 700; text-decoration: none; cursor: pointer; }
        .back { background: #64748b; }
        @media (max-width: 650px) { .grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
<main>
    <h1>Edit <?= e($sport) ?> Registration</h1>
    <?php if ($error !== ''): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="grid">
            <?php foreach ($editableFields as $field => $label): ?>
                <label>
                    <?= e($label) ?>
                    <?php if ($field === 'status'): ?>
                        <select name="fields[status]">
                            <?php foreach (['confirmed', 'cancelled', 'rejected'] as $status): ?>
                                <option value="<?= e($status) ?>" <?= $valueFor('status') === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input
                            type="<?= $field === 'email' ? 'email' : 'text' ?>"
                            name="fields[<?= e($field) ?>]"
                            value="<?= $valueFor($field) ?>"
                        >
                    <?php endif; ?>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="actions">
            <button type="submit">Save Changes</button>
            <a class="back" href="admin_all_registrations.php<?= $returnCategory > 0 ? '?category=' . $returnCategory : '' ?>">Cancel</a>
        </div>
    </form>
</main>
</body>
</html>
