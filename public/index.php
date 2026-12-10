<?php
require_once __DIR__ . '/../includes/functions.php';

$me = current_user();
ensure_event_progress_schema();

$category_id = isset($_GET['category']) ? (int)$_GET['category'] : 0;
$category_name = null;
$excludedEventTitle = 'Inter-Department Basketball Tournament';

if ($category_id > 0) {
    $stmt = db()->prepare("SELECT name FROM categories WHERE category_id = ?");
    $stmt->execute([$category_id]);
    $category_name = $stmt->fetchColumn();

    if ($category_name === false) {
        $category_name = null;
    }

    $stmt = db()->prepare("
        SELECT e.*, v.name AS venue_name,
               (SELECT COUNT(*)
                FROM registrations r
                WHERE r.event_id = e.event_id
                AND r.status = 'confirmed') AS taken
        FROM events e
        LEFT JOIN venues v ON v.venue_id = e.venue_id
        WHERE e.status = 'published'
        AND e.category_id = ?
        AND e.title <> ?
        ORDER BY e.start_time ASC
    ");
    $stmt->execute([$category_id, $excludedEventTitle]);
} else {
    $stmt = db()->prepare("
        SELECT e.*, v.name AS venue_name,
               (SELECT COUNT(*)
                FROM registrations r
                WHERE r.event_id = e.event_id
                AND r.status = 'confirmed') AS taken
        FROM events e
        LEFT JOIN venues v ON v.venue_id = e.venue_id
        WHERE e.status = 'published'
        AND e.title <> ?
        ORDER BY e.start_time ASC
    ");
    $stmt->execute([$excludedEventTitle]);
}

$events = $stmt->fetchAll();

$sportCards = [
    ['name' => 'Football', 'image' => 'dashboard-football-image.php'],
    ['name' => 'Volleyball', 'image' => 'dashboard-volleyball-image.php'],
    ['name' => 'Basketball', 'image' => 'dashboard-basketball-image.php'],
    ['name' => 'Cricket', 'image' => 'dashboard-cricket-image.php'],
    ['name' => 'Carrom', 'image' => 'dashboard-carrom-image.php'],
    ['name' => 'Table Tennis', 'image' => 'dashboard-table-tennis-image.php'],
    ['name' => 'Badminton', 'image' => 'dashboard-badminton-image.php']
];
$sportProgress = array_fill_keys(array_column($sportCards, 'name'), null);
$progressRows = db()->query("
    SELECT e.title, e.progress_status, c.name AS category_name
    FROM events e
    LEFT JOIN categories c ON c.category_id = e.category_id
    WHERE e.status = 'published'
")->fetchAll();
foreach ($progressRows as $progressRow) {
    $progressStatus = strtolower((string)($progressRow['progress_status'] ?? ''));
    if (!in_array($progressStatus, ['ongoing', 'finished'], true)) {
        continue;
    }

    foreach ($sportProgress as $sportName => $currentStatus) {
        $categoryMatches = strcasecmp(trim((string)($progressRow['category_name'] ?? '')), $sportName) === 0;
        $titleMatches = stripos((string)$progressRow['title'], $sportName) !== false;
        if ($categoryMatches || $titleMatches) {
            if ($currentStatus !== 'ongoing') {
                $sportProgress[$sportName] = $progressStatus;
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
    <title>Sports &amp; Games - ULAB</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #f4f7fb;
            color: #1e293b;
            font-family: Arial, Helvetica, sans-serif;
        }
        .container { max-width: 1400px; margin: 0 auto; padding: 0 12px 40px; }
        .brand-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            min-height: 110px;
            padding: 16px 30px;
            background: #fff;
            border: 1px solid #e2e8f0;
        }
        .brand-header img { display: block; width: 240px; max-width: 100%; height: 60px; object-fit: contain; object-position: left center; }
        .content-panel {
            padding: 20px 38px 28px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, .08);
        }
        h1, h2 { color: #142d66; }
        .content-panel h1, .events-panel h2 {
            margin: 0 0 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 27px;
        }
        .sports-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 30px; }
        .sport-card {
            min-width: 0;
            overflow: hidden;
            background: #fff;
            border: 1px solid #dbe3ee;
            border-radius: 6px;
            box-shadow: 0 5px 14px rgba(15, 23, 42, .08);
        }
        .sport-preview {
            height: 285px;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            background: #eef2f7;
        }
        .sport-preview img { width: 100%; height: 100%; object-fit: contain; display: block; }
        .sport-info { min-height: 86px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; padding: 16px 22px; }
        .sport-name {
            display: inline-block;
            padding: 11px 17px;
            border-radius: 7px;
            background: #2563eb;
            color: #fff;
            font-size: 16px;
            font-weight: 700;
        }
        .sport-status { display: inline-block; padding: 7px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .sport-status.is-ongoing { background: #dcfce7; color: #166534; }
        .sport-status.is-finished { background: #e2e8f0; color: #475569; }
        .auth-panel {
            margin-top: 24px;
            padding: 24px;
            text-align: center;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
        }
        .brand-header .auth-panel {
            width: 280px;
            margin: 0;
            padding: 10px 12px;
            text-align: right;
        }
        .brand-header .auth-panel h2 {
            margin-bottom: 4px;
            font-size: 16px;
        }
        .brand-header .auth-actions {
            justify-content: flex-end;
            gap: 8px;
        }
        .brand-header .auth-button {
            min-width: 86px;
            padding: 8px 12px;
            font-size: 13px;
        }
        .auth-panel h2 { margin: 0 0 8px; font-size: 22px; }
        .auth-panel p { margin: 0 0 18px; color: #64748b; }
        .auth-actions { display: flex; justify-content: center; gap: 12px; flex-wrap: wrap; }
        .auth-button {
            min-width: 130px;
            padding: 11px 20px;
            border: 1px solid #2563eb;
            border-radius: 7px;
            background: #2563eb;
            color: #fff;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
        }
        .auth-button.secondary { background: #fff; color: #2563eb; }
        .auth-button:hover { background: #1d4ed8; color: #fff; }
        .events-panel { margin-top: 28px; padding: 24px 38px; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; }
        .events-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 18px; }
        .event-card, .empty-message { padding: 20px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 9px; }
        .event-card h3 { margin: 0 0 12px; color: #1e293b; }
        .event-card p { margin: 8px 0; color: #475569; font-size: 14px; }
        .details-link { display: inline-block; margin-top: 8px; padding: 9px 14px; border-radius: 6px; background: #0284c7; color: white; text-decoration: none; }
        .details-link:hover { background: #0369a1; }
        .event-nav { margin: 0 0 16px; }
        .event-nav a { color: #2563eb; text-decoration: none; }
        .event-nav a:hover { text-decoration: underline; }
        @media (max-width: 900px) {
            .sports-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .brand-header { min-height: 100px; }
        }
        @media (max-width: 600px) {
            .container { padding: 0 8px 24px; }
            .brand-header { min-height: 90px; padding: 14px 20px; }
            .brand-header { flex-wrap: wrap; }
            .brand-header .auth-panel {
                width: 100%;
                text-align: center;
            }
            .brand-header .auth-actions { justify-content: center; }
            .content-panel, .events-panel { padding: 20px 16px; }
            .content-panel h1, .events-panel h2 { font-size: 23px; }
            .sports-grid { grid-template-columns: 1fr; gap: 18px; }
            .sport-preview { height: 240px; }
            .events-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<main class="container">
    <header class="brand-header">
        <img src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg"
             alt="University of Liberal Arts Bangladesh">
        <div class="auth-panel">
            <h2><?= $me ? 'Continue to your account' : 'Join ULAB Sports & Games' ?></h2>
            <div class="auth-actions">
                <?php if ($me): ?>
                    <!-- <a class="auth-button" href="dashboard.php">Dashboard</a> -->
                    <a class="auth-button secondary" href="logout.php">Logout</a>
                <?php else: ?>
                    <!-- <a class="auth-button" href="dashboard.php">Dashboard</a> -->
                    <a class="auth-button" href="login.php">Signup / Login</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <section class="content-panel" aria-labelledby="sportsHeading">
        <h1 id="sportsHeading">Explore Sports &amp; Games</h1>
        <div class="sports-grid">
            <?php foreach ($sportCards as $sportCard): ?>
                <?php
                $sportName = $sportCard['name'];
                $progressStatus = $sportProgress[$sportName] ?? null;
                ?>
                <article class="sport-card">
                    <div class="sport-preview"><img src="<?= e($sportCard['image']) ?>" alt="<?= e($sportName) ?>"></div>
                    <div class="sport-info">
                        <span class="sport-name"><?= e($sportName) ?></span>
                        <?php if ($progressStatus !== null): ?>
                            <span class="sport-status is-<?= e($progressStatus) ?>"><?= $progressStatus === 'ongoing' ? 'On going' : 'Finished' ?></span>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="events-panel" aria-labelledby="eventsHeading">
        <h2 id="eventsHeading">
            <?= $category_name ? 'Events: ' . e($category_name) : 'Upcoming Events' ?>
        </h2>
        <div class="event-nav">
            <?php if ($me): ?>
                <a href="dashboard.php">Dashboard</a> | <a href="logout.php">Logout</a>
            <?php else: ?>
                <!-- <a href="login.php">Signup / Login</a> -->
            <?php endif; ?>
            <?php if ($category_id > 0): ?> | <a href="index.php">View All Events</a><?php endif; ?>
        </div>
        <div class="events-grid">
            <?php if (empty($events)): ?>
                <div class="empty-message">
                    <?php if ($category_id > 0 && !$category_name): ?>
                        <p>Invalid event category.</p>
                    <?php elseif ($category_id > 0): ?>
                        <p>No events found for this category.</p>
                    <?php else: ?>
                        <p>No upcoming events available right now.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php foreach ($events as $ev): ?>
                <article class="event-card">
                    <h3><?= e($ev['title']) ?></h3>
                    <p>📍 <?= e($ev['venue_name'] ?? 'TBA') ?></p>
                    <p>📅 <?= e(fmt_dt($ev['start_time'])) ?></p>
                    <p>Seats: <?= (int)$ev['taken'] ?> / <?= (int)$ev['capacity'] ?></p>
                    <a class="details-link" href="event.php?id=<?= (int)$ev['event_id'] ?>">View Details</a>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</main>
</body>
</html>
