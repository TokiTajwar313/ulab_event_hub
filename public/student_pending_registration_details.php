<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin'
    || ($me['user_id'] ?? -1) === 0
    || isset($_SESSION['is_permanent_admin']));
if ($isAdmin) {
    redirect('dashboard.php');
}

ensure_pending_sport_registration_schema();
$registrationId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$registration = null;
if ($registrationId && $registrationId > 0) {
    $stmt = db()->prepare("
        SELECT registration_id, sport, player_name, student_id, department, batch,
               email, phone, category, registration_data, status, created_at
        FROM pending_sport_registrations
        WHERE registration_id = ? AND user_id = ?
        LIMIT 1
    ");
    $stmt->execute([(int)$registrationId, (int)$me['user_id']]);
    $registration = $stmt->fetch() ?: null;
}

if (!$registration) {
    http_response_code(404);
}

$data = $registration ? json_decode((string)$registration['registration_data'], true) : [];
$data = is_array($data) ? $data : [];
$excludedFields = [
    'csrf', 'action', 'event_id', 'pending_id', 'player_name', 'student_id',
    'department', 'batch', 'email', 'phone', 'category', 'team_image',
    'captain_image', 'player_image', 'partner_image'
];
$details = [];
foreach ($data as $key => $value) {
    if (in_array((string)$key, $excludedFields, true) || is_array($value) || !is_scalar($value)) {
        continue;
    }
    $value = trim((string)$value);
    if ($value !== '') {
        $details[] = [
            'label' => ucwords(str_replace('_', ' ', (string)$key)),
            'value' => $value
        ];
    }
}

$memberNames = is_array($data['member_name'] ?? null) ? $data['member_name'] : [];
$members = [];
foreach ($memberNames as $index => $name) {
    if (!is_scalar($name) || trim((string)$name) === '') {
        continue;
    }
    $memberValue = static function (string $key) use ($data, $index): string {
        $values = $data[$key] ?? [];
        $value = is_array($values) ? ($values[$index] ?? '') : '';
        return is_scalar($value) ? (string)$value : '';
    };
    $members[] = [
        'name' => (string)$name,
        'student_id' => $memberValue('member_sid'),
        'department' => $memberValue('member_dept'),
        'role' => $memberValue('member_role'),
        'jersey' => $memberValue('member_jersey')
    ];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pending Registration Details</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 28px 16px; background: #f4f7fb; color: #243746; font-family: Arial, Helvetica, sans-serif; }
        .container { width: 100%; max-width: 1000px; margin: 0 auto; }
        .header, .card { margin-bottom: 18px; padding: 22px; border: 1px solid #dce8f0; border-radius: 10px; background: #fff; box-shadow: 0 3px 12px rgba(0, 71, 122, .07); }
        .header { display: flex; align-items: center; justify-content: space-between; gap: 12px; background: #0071ba; color: #fff; }
        h1 { margin: 0; font-size: 22px; }
        h2 { margin: 0 0 16px; color: #0071ba; font-size: 18px; }
        a { color: #fff; font-weight: 600; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .item { min-width: 0; padding-bottom: 10px; border-bottom: 1px solid #dce8f0; }
        .label { display: block; margin-bottom: 5px; color: #64748b; font-size: 12px; font-weight: 700; }
        .value { overflow-wrap: anywhere; font-size: 14px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 9px; border-bottom: 1px solid #dce8f0; text-align: left; font-size: 13px; }
        th { background: #eff6ff; }
        .not-found { text-align: center; color: #64748b; }
        @media (max-width: 620px) {
            .header { align-items: flex-start; flex-direction: column; }
            .grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<main class="container">
    <header class="header">
        <h1><?= $registration ? e($registration['sport']) . ' Registration Details' : 'Registration Details' ?></h1>
        <a href="student_registered_events.php">&larr; Back to Your Registered Events</a>
    </header>
    <?php if (!$registration): ?>
        <section class="card not-found">Registration not found.</section>
    <?php else: ?>
        <section class="card">
            <h2>Registration Information</h2>
            <div class="grid">
                <?php foreach ([
                    'Player Name' => $registration['player_name'],
                    'Student ID' => $registration['student_id'],
                    'Department' => $registration['department'],
                    'Batch' => $registration['batch'],
                    'Email' => $registration['email'],
                    'Phone' => $registration['phone'],
                    'Category' => $registration['category'] ?: 'Not provided',
                    'Status' => ucfirst($registration['status']),
                    'Submitted' => fmt_dt($registration['created_at'])
                ] as $label => $value): ?>
                    <div class="item"><span class="label"><?= e($label) ?></span><div class="value"><?= e((string)$value) ?></div></div>
                <?php endforeach; ?>
                <?php foreach ($details as $detail): ?>
                    <div class="item"><span class="label"><?= e($detail['label']) ?></span><div class="value"><?= e($detail['value']) ?></div></div>
                <?php endforeach; ?>
            </div>
        </section>
        <?php if ($members): ?>
            <section class="card">
                <h2>Team Members</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Name</th><th>Student ID</th><th>Department</th><th>Role</th><th>Jersey</th></tr></thead>
                        <tbody>
                            <?php foreach ($members as $member): ?>
                                <tr>
                                    <td><?= e($member['name']) ?></td>
                                    <td><?= e($member['student_id']) ?></td>
                                    <td><?= e($member['department']) ?></td>
                                    <td><?= e($member['role']) ?></td>
                                    <td><?= e($member['jersey']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
