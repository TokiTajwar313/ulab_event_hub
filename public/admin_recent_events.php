<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin'
    || ($me['user_id'] ?? -1) === 0
    || isset($_SESSION['is_permanent_admin']));

if (!$isAdmin) {
    flash('err', 'Access denied. Only admins can view recent events.');
    redirect('dashboard.php');
}

$success = flash('ok');
$error = flash('err');
$events = db()->query("
    SELECT e.event_id, e.title, e.start_time, e.status, c.name AS category_name
    FROM events e
    LEFT JOIN categories c ON c.category_id = e.category_id
    ORDER BY e.start_time DESC
    LIMIT 20
")->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Recent Events</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 36px 30px; background: #f4f7fb; color: #1e293b; font-family: Inter, system-ui, sans-serif; }
        .container { width: 100%; max-width: 1400px; margin: auto; }
        .logo-header, .header, .card { margin-bottom: 20px; padding: 24px; border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; box-shadow: 0 4px 16px rgba(15, 23, 42, .06); }
        .logo-header { display: flex; align-items: center; min-height: 90px; }
        .header-logo { display: block; width: auto; height: 54px; object-fit: contain; }
        .header { display: flex; align-items: center; justify-content: space-between; gap: 14px; }
        h1, h2 { margin: 0; color: #1e293b; }
        h1 { font-size: 24px; }
        h2 { margin-bottom: 18px; font-size: 20px; }
        a { color: #2563eb; font-weight: 600; text-decoration: none; }
        a:hover { text-decoration: underline; }
        .alert { margin-bottom: 16px; padding: 12px 14px; border-radius: 8px; }
        .alert.error { border: 1px solid #fecaca; background: #fee2e2; color: #991b1b; }
        .alert.success { border: 1px solid #bbf7d0; background: #dcfce7; color: #166534; }
        .table-wrap { width: 100%; overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 12px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 14px; }
        th { color: #64748b; }
        .actions { display: flex; align-items: center; gap: 8px; }
        .actions form { margin: 0; }
        .button { display: inline-block; padding: 7px 10px; border: 0; border-radius: 7px; background: #2563eb; color: #fff; font: inherit; font-size: 12px; font-weight: 700; cursor: pointer; }
        .button:hover { background: #1d4ed8; text-decoration: none; }
        .button.danger { background: #b91c1c; }
        .button.danger:hover { background: #991b1b; }
        @media (max-width: 640px) {
            body { padding: 18px 12px; }
            .logo-header, .header, .card { padding: 18px; }
            .header { align-items: flex-start; flex-direction: column; }
            .header-logo { height: 48px; }
            table { min-width: 560px; }
        }
    </style>
</head>
<body>
<main class="container">
    <div class="logo-header">
        <img class="header-logo" src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg" alt="University of Liberal Arts Bangladesh" title="ULAB">
    </div>
    <header class="header">
        <h1>Recent Events</h1>
        <a href="dashboard.php">Back to Dashboard</a>
    </header>

    <?php if ($success): ?><div class="alert success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Event</th><th>Category</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    <?php foreach ($events as $event): ?>
                        <tr>
                            <td><?= e($event['title']) ?></td>
                            <td><?= e($event['category_name'] ?? '—') ?></td>
                            <td><?= e(fmt_dt($event['start_time'])) ?></td>
                            <td><?= e(ucfirst($event['status'])) ?></td>
                            <td>
                                <div class="actions">
                                    <a class="button" href="admin_events.php?edit_id=<?= (int)$event['event_id'] ?>">Edit</a>
                                    <form method="post" action="admin_events.php" onsubmit="return confirm('Delete this event? Events with registrations cannot be deleted.');">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="event_id" value="<?= (int)$event['event_id'] ?>">
                                        <button class="button danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$events): ?><tr><td colspan="5">No events have been added.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</body>
</html>
