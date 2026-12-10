<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$registrationId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$registrationId || $registrationId < 1) {
    redirect('dashboard.php');
}

$stmt = db()->prepare("
    SELECT f.*, e.title AS event_title, e.start_time AS event_start_time
    FROM football_registrations f
    LEFT JOIN events e ON e.event_id = f.event_id
    WHERE f.id = ? AND f.user_id = ?
    LIMIT 1
");
$stmt->execute([(int)$registrationId, (int)$me['user_id']]);
$registration = $stmt->fetch();

if (!$registration) {
    http_response_code(404);
}

$members = $registration
    ? json_decode($registration['members_json'] ?? '[]', true)
    : [];
if (!is_array($members)) {
    $members = [];
}

$matchDateValue = $registration['match_date'] ?? null;
$matchTimeValue = $registration['match_time'] ?? null;
$eventStartTime = $registration['event_start_time'] ?? null;
$matchDateSource = $matchDateValue ?: $eventStartTime;
$matchTimeSource = $matchTimeValue
    ?: ($matchDateValue ? '00:00:00' : $eventStartTime);
$matchDate = $matchDateSource ? date('F j, Y', strtotime($matchDateSource)) : 'Not provided';
$matchTime = $matchTimeSource ? date('g:i A', strtotime($matchTimeSource)) : 'Not provided';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Football Registration Details</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --ulab-blue: #0071BA;
            --ulab-yellow: #FFC00E;
            --ulab-dark-blue: #004B7A;
            --ulab-light-bg: #F4F8FB;
            --ulab-text: #243746;
            --ulab-border: #DCE8F0;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { min-height: 100vh; padding: 30px 2.5%; background: var(--ulab-light-bg); color: var(--ulab-text); font-family: Arial, sans-serif; }
        .container { width: 100%; max-width: 1500px; margin: 0 auto; }
        .header { display: flex; justify-content: space-between; align-items: center; gap: 15px; flex-wrap: wrap; margin-bottom: 25px; padding: 20px 25px; border-radius: 10px; background: var(--ulab-blue); }
        h1 { display: flex; align-items: center; gap: 12px; color: #fff; font-size: 20px; }
        h1 .ico { display: inline-flex; flex: 0 0 45px; align-items: center; justify-content: center; width: 45px; height: 45px; border-radius: 10px; background: var(--ulab-yellow); color: var(--ulab-dark-blue); font-size: 22px; }
        .header a { color: #fff; font-weight: 600; text-decoration: none; }
        .header a:hover { color: var(--ulab-yellow); }
        .card { width: 100%; margin-bottom: 20px; padding: 27px; overflow: hidden; border: 1px solid var(--ulab-border); border-radius: 10px; background: #fff; box-shadow: 0 3px 12px rgba(0, 71, 122, .07); }
        h2 { margin-bottom: 18px; color: var(--ulab-blue); font-size: 20px; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 15px 17px; }
        .item { min-width: 0; padding-bottom: 10px; border-bottom: 1px solid var(--ulab-border); }
        .label { display: block; margin-bottom: 6px; color: var(--ulab-text); font-size: 13px; font-weight: 600; }
        .value { overflow-wrap: anywhere; color: var(--ulab-text); font-size: 14px; }
        .full { grid-column: 1 / -1; }
        .images { display: flex; align-items: flex-start; flex-wrap: wrap; gap: 18px; }
        .images figure { margin: 0; }
        .images img { display: block; width: 140px; height: 110px; margin-top: 6px; border: 1px solid var(--ulab-border); border-radius: 7px; object-fit: cover; }
        .table-wrap { width: 100%; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 11px; border-bottom: 1px solid var(--ulab-border); text-align: left; font-size: 13px; }
        th { background: var(--ulab-blue); color: #fff; font-weight: 600; }
        .empty { color: #718096; }
        .not-found { padding: 24px; text-align: center; }
        @media (max-width: 768px) {
            body { padding: 20px 2%; }
            .card { padding: 22px; }
        }
        @media (max-width: 600px) {
            body { padding: 15px 10px; }
            .header { align-items: flex-start; flex-direction: column; padding: 17px; }
            .card { padding: 17px; }
            .grid { grid-template-columns: minmax(0, 1fr); gap: 12px; }
            .full { grid-column: auto; }
        }
    </style>
</head>
<body>
<main class="container">
    <header class="header">
        <h1><span class="ico">⚽</span> Football Registration Details</h1>
        <a href="dashboard.php">&larr; Back to Dashboard</a>
    </header>

    <?php if (!$registration): ?>
        <section class="card not-found">
            Registration not found.
        </section>
    <?php else: ?>
        <section class="card">
            <h2>Event &amp; Match</h2>
            <div class="grid">
                <div class="item"><span class="label">Event</span><div class="value"><?= e($registration['event_title'] ?: 'Football Registration') ?></div></div>
                <div class="item"><span class="label">Status</span><div class="value">Confirmed</div></div>
                <div class="item"><span class="label">Category</span><div class="value"><?= e($registration['category'] ?: 'Not provided') ?></div></div>
                <div class="item"><span class="label">Group</span><div class="value"><?= e($registration['group_name'] ?: 'Not provided') ?></div></div>
                <div class="item"><span class="label">Match Date</span><div class="value"><?= e($matchDate) ?></div></div>
                <div class="item"><span class="label">Match Time</span><div class="value"><?= e($matchTime) ?></div></div>
                <div class="item full"><span class="label">Venue</span><div class="value"><?= e($registration['venue'] ?: 'Not provided') ?></div></div>
            </div>
        </section>

        <section class="card">
            <h2>Representative Information</h2>
            <div class="grid">
                <div class="item"><span class="label">Full Name</span><div class="value"><?= e($registration['player_name']) ?></div></div>
                <div class="item"><span class="label">Email</span><div class="value"><?= e($registration['email']) ?></div></div>
                <div class="item"><span class="label">Student ID</span><div class="value"><?= e($registration['student_id']) ?></div></div>
                <div class="item"><span class="label">Department</span><div class="value"><?= e($registration['department']) ?></div></div>
                <div class="item"><span class="label">Batch</span><div class="value"><?= e($registration['batch']) ?></div></div>
                <div class="item"><span class="label">Gender</span><div class="value"><?= e($registration['gender']) ?></div></div>
                <div class="item"><span class="label">Phone</span><div class="value"><?= e($registration['phone']) ?></div></div>
            </div>
        </section>

        <section class="card">
            <h2>Team &amp; Captain</h2>
            <div class="grid">
                <div class="item"><span class="label">Team Name</span><div class="value"><?= e($registration['team_name']) ?></div></div>
                <div class="item"><span class="label">Captain Name</span><div class="value"><?= e($registration['captain_name']) ?></div></div>
                <div class="item"><span class="label">Captain Student ID</span><div class="value"><?= e($registration['captain_sid']) ?></div></div>
                <div class="item"><span class="label">Captain Phone</span><div class="value"><?= e($registration['captain_phone']) ?></div></div>
                <div class="item full images">
                    <?php if (!empty($registration['team_image'])): ?>
                        <figure><span class="label">Team Logo</span><img src="../<?= e($registration['team_image']) ?>" alt="Team logo"></figure>
                    <?php endif; ?>
                    <?php if (!empty($registration['captain_image'])): ?>
                        <figure><span class="label">Captain Photo</span><img src="../<?= e($registration['captain_image']) ?>" alt="Captain"></figure>
                    <?php endif; ?>
                    <?php if (empty($registration['team_image']) && empty($registration['captain_image'])): ?>
                        <div class="value empty">No images uploaded.</div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="card">
            <h2>Team Roster</h2>
            <?php if (!$members): ?>
                <p class="empty">No players added.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>#</th><th>Name</th><th>Student ID</th><th>Department</th><th>Position</th><th>Jersey</th></tr></thead>
                        <tbody>
                            <?php foreach ($members as $index => $member): ?>
                                <?php if (!is_array($member)) continue; ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><?= e($member['name'] ?? '') ?></td>
                                    <td><?= e($member['sid'] ?? '') ?></td>
                                    <td><?= e($member['dept'] ?? '') ?></td>
                                    <td><?= e($member['role'] ?? '') ?></td>
                                    <td><?= e($member['jersey'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <h2>Optional Information</h2>
            <div class="grid">
                <div class="item"><span class="label">Emergency Contact Person</span><div class="value"><?= e($registration['emergency_name'] ?: 'Not provided') ?></div></div>
                <div class="item"><span class="label">Emergency Phone</span><div class="value"><?= e($registration['emergency_phone'] ?: 'Not provided') ?></div></div>
                <div class="item"><span class="label">T-Shirt Size</span><div class="value"><?= e($registration['tshirt_size'] ?: 'Not provided') ?></div></div>
                <div class="item"><span class="label">Jersey Size</span><div class="value"><?= e($registration['jersey_size'] ?: 'Not provided') ?></div></div>
                <div class="item full"><span class="label">Playing Experience</span><div class="value"><?= nl2br(e($registration['experience'] ?: 'Not provided')) ?></div></div>
            </div>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
