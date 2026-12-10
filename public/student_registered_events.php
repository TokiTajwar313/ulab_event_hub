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
$dashboardSuccess = flash('ok');
$dashboardError = flash('err');

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'delete_registration'
) {
    verify_csrf();

    $registrationId = (int)($_POST['registration_id'] ?? 0);
    $footballRegistrationId = (int)($_POST['football_registration_id'] ?? 0);
    $pendingRegistrationId = (int)($_POST['pending_registration_id'] ?? 0);

    if ($registrationId > 0) {
        $deleteStmt = db()->prepare('DELETE FROM registrations WHERE registration_id = ? AND user_id = ?');
        $deleteStmt->execute([$registrationId, $me['user_id']]);
    } elseif ($footballRegistrationId > 0) {
        $deleteStmt = db()->prepare('DELETE FROM football_registrations WHERE id = ? AND user_id = ?');
        $deleteStmt->execute([$footballRegistrationId, $me['user_id']]);
    } elseif ($pendingRegistrationId > 0) {
        $deleteStmt = db()->prepare("
            DELETE FROM pending_sport_registrations
            WHERE registration_id = ? AND user_id = ? AND status = 'pending'
        ");
        $deleteStmt->execute([$pendingRegistrationId, $me['user_id']]);
    } else {
        flash('err', 'Invalid registration selected.');
        redirect('student_registered_events.php');
    }

    $deleted = $deleteStmt->rowCount() > 0;
    flash(
        $deleted ? 'ok' : 'err',
        $deleted ? 'Registration deleted successfully.' : 'Registration could not be found.'
    );
    redirect('student_registered_events.php');
}

$stmt = db()->prepare("
    SELECT r.registration_id AS registration_id, NULL AS football_registration_id,
           NULL AS pending_registration_id, NULL AS pending_sport,
           CONVERT('' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS group_name,
           CONVERT(r.status USING utf8mb4) COLLATE utf8mb4_unicode_ci AS reg_status,
           CONVERT(e.title USING utf8mb4) COLLATE utf8mb4_unicode_ci AS title,
           CAST(e.start_time AS DATETIME) AS start_time
    FROM registrations r
    JOIN events e ON e.event_id = r.event_id
    WHERE r.user_id = ?
      AND NOT EXISTS (
          SELECT 1
          FROM football_registrations f
          WHERE f.event_id = r.event_id AND f.user_id = r.user_id
      )
    UNION ALL
    SELECT
        NULL AS registration_id,
        f.id AS football_registration_id,
        NULL AS pending_registration_id,
        NULL AS pending_sport,
        CONVERT(COALESCE(f.group_name, '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS group_name,
        CONVERT('confirmed' USING utf8mb4) COLLATE utf8mb4_unicode_ci AS reg_status,
        CASE
            WHEN LOWER(COALESCE(CONVERT(c.name USING utf8mb4) COLLATE utf8mb4_unicode_ci, '')) LIKE '%football%'
              OR LOWER(COALESCE(CONVERT(e.title USING utf8mb4) COLLATE utf8mb4_unicode_ci, '')) LIKE '%football%'
            THEN CONVERT(e.title USING utf8mb4) COLLATE utf8mb4_unicode_ci
            ELSE CONCAT(
                CONVERT('Football Registration - ' USING utf8mb4) COLLATE utf8mb4_unicode_ci,
                CONVERT(f.team_name USING utf8mb4) COLLATE utf8mb4_unicode_ci
            ) COLLATE utf8mb4_unicode_ci
        END COLLATE utf8mb4_unicode_ci AS title,
        CASE
            WHEN f.match_date IS NOT NULL
            THEN CAST(CONCAT(f.match_date, ' ', COALESCE(f.match_time, '00:00:00')) AS DATETIME)
            ELSE CAST(e.start_time AS DATETIME)
        END AS start_time
    FROM football_registrations f
    LEFT JOIN events e ON e.event_id = f.event_id
    LEFT JOIN categories c ON c.category_id = e.category_id
    WHERE f.user_id = ?
    UNION ALL
    SELECT
        NULL AS registration_id,
        NULL AS football_registration_id,
        p.registration_id AS pending_registration_id,
        CONVERT(p.sport USING utf8mb4) COLLATE utf8mb4_unicode_ci AS pending_sport,
        CONVERT(
            CASE
                WHEN JSON_VALID(p.registration_data)
                THEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(p.registration_data, '$.group_name')), '')
                ELSE ''
            END USING utf8mb4
        ) COLLATE utf8mb4_unicode_ci AS group_name,
        CONVERT(p.status USING utf8mb4) COLLATE utf8mb4_unicode_ci AS reg_status,
        CONCAT(
            CONVERT(p.sport USING utf8mb4) COLLATE utf8mb4_unicode_ci,
            CONVERT(' Registration - ' USING utf8mb4) COLLATE utf8mb4_unicode_ci,
            COALESCE(
                NULLIF(CONVERT(p.category USING utf8mb4) COLLATE utf8mb4_unicode_ci, ''),
                CONVERT('Pending review' USING utf8mb4) COLLATE utf8mb4_unicode_ci
            )
        ) COLLATE utf8mb4_unicode_ci AS title,
        CAST(p.created_at AS DATETIME) AS start_time
    FROM pending_sport_registrations p
    WHERE p.user_id = ? AND p.status = 'pending'
    ORDER BY start_time DESC
");
$stmt->execute([$me['user_id'], $me['user_id'], $me['user_id']]);
$myEvents = $stmt->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your Registered Events</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { min-height: 100vh; padding: 30px 2.5%; background: #f4f7fb; color: #243746; font-family: Inter, Arial, sans-serif; }
        .container { width: 100%; max-width: 1400px; margin: 0 auto; }
        .header, .card { margin-bottom: 20px; padding: 24px; border: 1px solid #dce8f0; border-radius: 10px; background: #fff; box-shadow: 0 3px 12px rgba(0, 71, 122, .07); }
        .header { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 25px; padding: 18px 25px; border-radius: 10px; background: #0071ba; color: #fff; }
        h1, h2 { color: #0071ba; }
        h1 { display: flex; align-items: center; gap: 12px; color: #fff; font-size: 23px; }
        h1 .ico { display: inline-flex; flex: 0 0 45px; align-items: center; justify-content: center; width: 45px; height: 45px; border-radius: 10px; background: #ffc928; color: #00558c; font-size: 22px; }
        h2 { margin-bottom: 18px; font-size: 20px; }
        .header a { color: #fff; font-weight: 600; text-decoration: none; }
        .header a:hover { color: #ffc928; }
        .dashboard-message { margin-bottom: 14px; padding: 10px 12px; border-radius: 7px; font-size: 14px; }
        .dashboard-message.success { background: #dcfce7; color: #166534; }
        .dashboard-message.error { background: #fee2e2; color: #991b1b; }
        .event-list { list-style: none; }
        .event-item { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 12px; padding: 12px 16px; border-left: 4px solid #2563eb; border-radius: 8px; background: #f8fafc; }
        .event-main { display: flex; align-items: center; flex: 1; flex-wrap: wrap; gap: 10px; }
        .event-title { color: #1e293b; font-size: 16px; font-weight: 600; }
        .event-time { color: #64748b; font-size: 13px; }
        .event-group { padding: 4px 9px; border-radius: 14px; background: #e0f2fe; color: #0369a1; font-size: 12px; font-weight: 600; }
        .registration-details-link { color: #2563eb; font-size: 13px; font-weight: 600; text-decoration: none; }
        .registration-details-link:hover { text-decoration: underline; }
        .badge { padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .badge-confirmed { background: rgba(34, 197, 94, .15); color: #22c55e; }
        .badge-default { background: rgba(148, 163, 184, .15); color: #64748b; }
        a.badge { display: inline-block; text-decoration: none; }
        a.badge:hover { text-decoration: underline; }
        .event-delete-form { margin: 0; }
        .event-delete-button { padding: 6px 11px; border: 0; border-radius: 6px; background: #dc2626; color: #fff; font: inherit; font-size: 12px; font-weight: 600; cursor: pointer; }
        .event-delete-button:hover { background: #b91c1c; }
        .empty-state { padding: 40px 0; color: #64748b; text-align: center; }
        @media (max-width: 600px) {
            body { padding: 15px 10px; }
            .header, .card { padding: 17px; }
            .header { align-items: flex-start; flex-direction: column; }
        }
    </style>
</head>
<body>
<main class="container">
    <header class="header">
        <h1><span class="ico">📋</span>Your Registered Events</h1>
        <a href="dashboard.php">&larr; Back to Dashboard</a>
    </header>

    <section class="card">
        <?php if ($dashboardSuccess): ?><div class="dashboard-message success"><?= e($dashboardSuccess) ?></div><?php endif; ?>
        <?php if ($dashboardError): ?><div class="dashboard-message error"><?= e($dashboardError) ?></div><?php endif; ?>
        <?php if (!$myEvents): ?>
            <div class="empty-state"><p>You haven't registered for any events yet.</p></div>
        <?php else: ?>
            <ul class="event-list">
                <?php foreach ($myEvents as $event): ?>
                    <?php
                    $groupName = trim((string)($event['group_name'] ?? ''));
                    if ($groupName !== '' && stripos($groupName, 'group ') !== 0) {
                        $groupName = 'Group ' . $groupName;
                    }
                    ?>
                    <li class="event-item">
                        <div class="event-main">
                            <div class="event-title"><?= e($event['title']) ?></div>
                            <?php if ($groupName !== ''): ?>
                                <span class="event-group"><?= e($groupName) ?></span>
                            <?php endif; ?>
                            <span class="event-time">📅 <?= e(fmt_dt($event['start_time'])) ?></span>
                        </div>
                        <?php if (!empty($event['football_registration_id'])): ?>
                            <a class="registration-details-link" href="student_football_details.php?id=<?= (int)$event['football_registration_id'] ?>">View details</a>
                        <?php endif; ?>
                        <?php if (!empty($event['pending_registration_id'])): ?>
                            <a class="registration-details-link" href="student_pending_registration_details.php?id=<?= (int)$event['pending_registration_id'] ?>">View details</a>
                            <span class="badge badge-confirmed">confirmed</span>
                        <?php else: ?>
                            <span class="badge <?= $event['reg_status'] === 'confirmed' ? 'badge-confirmed' : 'badge-default' ?>">
                                <?= e($event['reg_status']) ?>
                            </span>
                        <?php endif; ?>
                        <form class="event-delete-form" method="post" onsubmit="return confirm('Delete this registration?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_registration">
                            <?php if (!empty($event['football_registration_id'])): ?>
                                <input type="hidden" name="football_registration_id" value="<?= (int)$event['football_registration_id'] ?>">
                            <?php elseif (!empty($event['pending_registration_id'])): ?>
                                <input type="hidden" name="pending_registration_id" value="<?= (int)$event['pending_registration_id'] ?>">
                            <?php else: ?>
                                <input type="hidden" name="registration_id" value="<?= (int)$event['registration_id'] ?>">
                            <?php endif; ?>
                            <button class="event-delete-button" type="submit">Delete</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
