<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_login();
$dashboardSuccess = flash('ok');
$dashboardError = flash('err');
ensure_event_registration_window_schema();
ensure_event_progress_schema();

// Add Event Hub fields when they do not exist yet.
try {
    $eventColumns = [];
    foreach (db()->query("SHOW COLUMNS FROM events")->fetchAll() as $column) {
        $eventColumns[strtolower($column['Field'])] = true;
    }

    $eventFields = [
        'event_image' => 'VARCHAR(255) NULL',
        'registration_deadline' => 'DATETIME NULL',
        'organizer' => 'VARCHAR(255) NULL',
        'objectives' => 'TEXT NULL',
        'eligibility' => 'TEXT NULL',
        'rules' => 'TEXT NULL',
        'contact' => 'VARCHAR(255) NULL',
        'featured' => 'TINYINT(1) NOT NULL DEFAULT 0'
    ];

    foreach ($eventFields as $name => $type) {
        if (!isset($eventColumns[$name])) {
            db()->exec("ALTER TABLE events ADD COLUMN `{$name}` {$type}");
        }
    }
} catch (Exception $e) {
    // Event Hub still works with existing event fields.
}

$isAdmin = (($me['role_name'] ?? '') === 'admin' || ($me['user_id'] ?? -1) === 0 || isset($_SESSION['is_permanent_admin']));

$sports = [
    ['category_id' => 0, 'name' => 'Football'],
    ['category_id' => 0, 'name' => 'Volleyball'],
    ['category_id' => 0, 'name' => 'Basketball'],
    ['category_id' => 0, 'name' => 'Cricket'],
    ['category_id' => 0, 'name' => 'Carrom'],
    ['category_id' => 0, 'name' => 'Table Tennis'],
    ['category_id' => 0, 'name' => 'Badminton']
];

$dashboardEvents = db()->query("
    SELECT e.event_id, e.title, e.start_time, e.progress_status, c.name AS category_name
    FROM events e
    LEFT JOIN categories c ON c.category_id = e.category_id
    WHERE e.status = 'published'
    ORDER BY e.start_time ASC
")->fetchAll();
$dashboardEvents = array_values(array_filter(
    $dashboardEvents,
    static function (array $event): bool {
        return is_sports_registration_event($event);
    }
));
$sportCardEvents = [];
$sportCardEventPriorities = [];
foreach ($sports as $sport) {
    $sportName = $sport['name'];
    foreach ($dashboardEvents as $event) {
        if (!event_matches_sport($event, $sportName)) {
            continue;
        }

        $progressStatus = strtolower((string)($event['progress_status'] ?? ''));
        $priority = ['ongoing' => 0, 'finished' => 1][$progressStatus] ?? 2;
        if (!isset($sportCardEventPriorities[$sportName])
            || $priority < $sportCardEventPriorities[$sportName]) {
            $sportCardEvents[$sportName] = $event;
            $sportCardEventPriorities[$sportName] = $priority;
        }
    }
}

$icons = [
    'Football'     => '⚽',
    'Volleyball'   => '🏐',
    'Basketball'   => '🏀',
    'Cricket'      => '🏏',
    'Carrom'       => '🎯',
    'Table Tennis' => '🏓',
    'Badminton'    => '🏸',
    'Hadudu'       => '🏃',
];

// ============ ADMIN PAGE MAPPING ============
// নতুন স্পোর্টের admin page বানালে শুধু এখানে যোগ করুন
$adminPages = [
    'Badminton'  => 'admin_badminton.php',
    'Basketball' => 'admin_basketball.php',
    'Carrom'     => 'admin_carrom.php',
    'Football'   => 'admin_football.php',
    'Cricket'    => 'admin_cricket.php',
    'Table Tennis' => 'admin_table_tennis.php',
    'Volleyball' => 'admin_volleyball.php'
];


$eventIds = [];
$studentEventIds = [];
$studentEventPriorities = [];
$studentEventStartTimes = [];
try {
    $stmt = db()->query("
        SELECT e.event_id, e.title, e.start_time, e.status,
               e.registration_open_at, e.registration_deadline,
               c.name AS category_name
        FROM events e
        LEFT JOIN categories c ON c.category_id = e.category_id
    ");
    foreach ($stmt->fetchAll() as $ev) {
        if (($ev['status'] ?? '') !== 'published') {
            continue;
        }
        foreach ($sports as $sport) {
            if (!event_matches_sport($ev, (string)$sport['name'])) {
                continue;
            }

            $sportName = $sport['name'];
            if (!isset($eventIds[$sportName])) {
                $eventIds[$sportName] = (int)$ev['event_id'];
            }

            $windowStatus = event_registration_window_status(
                $ev['registration_open_at'] ?? null,
                $ev['registration_deadline'] ?? null
            );
            $windowPriority = [
                'open' => 0,
                'upcoming' => 1,
                'closed' => 2,
                'not_set' => 3
            ][$windowStatus] ?? 3;
            $startTimestamp = !empty($ev['start_time']) ? strtotime((string)$ev['start_time']) : false;
            $startTimestamp = $startTimestamp === false ? PHP_INT_MAX : $startTimestamp;

            if (!isset($studentEventPriorities[$sportName])
                || $windowPriority < $studentEventPriorities[$sportName]
                || ($windowPriority === $studentEventPriorities[$sportName]
                    && $startTimestamp < $studentEventStartTimes[$sportName])) {
                $studentEventIds[$sportName] = (int)$ev['event_id'];
                $studentEventPriorities[$sportName] = $windowPriority;
                $studentEventStartTimes[$sportName] = $startTimestamp;
            }
        }
    }
} catch (Exception $e) {
    // events টেবিল না থাকলে বা অন্য সমস্যা হলে চুপচাপ skip
}

// ============ LINK BUILDER ============
$buildSportLink = function ($sport) use ($isAdmin, $adminPages, $eventIds, $studentEventIds) {
    $name = $sport['name'];

    if (!$isAdmin && strcasecmp(trim((string)$name), 'Football') === 0) {
        return 'student_football.php';
    }

    if (!$isAdmin) {
        $studentSports = ['Football', 'Volleyball', 'Basketball', 'Cricket', 'Carrom', 'Table Tennis', 'Badminton'];
        $isStudentSport = false;
        foreach ($studentSports as $studentSport) {
            if (strcasecmp(trim((string)$name), $studentSport) === 0) {
                $isStudentSport = true;
                break;
            }
        }
        if ($isStudentSport) {
            $eventId = $studentEventIds[$name] ?? ($eventIds[$name] ?? null);
            $eventParam = $eventId !== null ? '&event_id=' . (int)$eventId : '';
            $studentPages = [
                'Football' => 'student_football.php',
                'Volleyball' => 'student_volleyball.php',
                'Basketball' => 'student_basketball.php',
                'Cricket' => 'student_cricket.php',
                'Carrom' => 'student_carrom.php',
                'Table Tennis' => 'student_table_tennis.php',
                'Badminton' => 'student_badminton.php'
            ];
            return $studentPages[$name] . '?sport=' . urlencode($name) . $eventParam;
        }
    }

    // Admin হলে admin page-এ যাবে
    if ($isAdmin && isset($adminPages[$name])) {
        $link = $adminPages[$name];
        if (isset($eventIds[$name])) {
            $link .= '?event_id=' . $eventIds[$name];
        }
        return $link;
    }

    // Non-admin বা unmapped admin page → সাধারণ category page
    return 'index.php?category=' . (int)$sport['category_id'];
};

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard - Campus Events</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', system-ui, sans-serif; background: #f4f7fb; color: #1e293b; min-height: 100vh; padding: 12px 30px; }
        .container { width: 100%; max-width: 1400px; margin: 0 auto; }

        .header { margin-bottom: 0; }
        .header-brand { display: flex; align-items: center; min-height: 104px; background: #fff; padding: 12px 30px; border: 1px solid #e2e8f0; border-bottom: 0; }
        .header-logo { height: 62px; width: auto; display: block; object-fit: contain; }
        .blue-nav { display: flex; align-items: center; justify-content: space-between; gap: 16px; min-height: 42px; padding: 0 30px; background: #1e73be; color: #fff; }
        .blue-nav-links { display: flex; align-items: center; flex-wrap: wrap; }
        .blue-nav a { color: #fff; text-decoration: none; padding: 12px 11px; font-size: 14px; font-weight: 700; }
        .blue-nav a:first-child { padding-left: 0; }
        .blue-nav a:hover { background: rgba(255,255,255,.12); }
        .blue-nav a.all-student-accounts { margin-left: 4px; background: transparent; color: #fff; }
        .blue-nav a.all-student-accounts:hover { background: rgba(255,255,255,.12); }
        .profile-strip { display: grid; place-items: center; min-height: 110px; background: #fff; border: 1px solid #e2e8f0; border-top: 0; text-align: center; }
        .profile-strip strong { color: #1e293b; }
        .profile-strip .welcome-name { color: #2563eb; }
        .dashboard-message { margin: 14px 0; padding: 11px 14px; border-radius: 7px; font-size: 14px; }
        .dashboard-message.success { background: #dcfce7; color: #166534; }
        .dashboard-message.error { background: #fee2e2; color: #991b1b; }
        @media (max-width: 760px) {
            .header-brand { min-height: 82px; }
            .header-logo { height: 52px; }
            .blue-nav { align-items: flex-start; flex-direction: column; padding: 8px 16px; }
            .blue-nav-links { flex-direction: column; align-items: flex-start; }
            .blue-nav a { padding: 8px 0; }
            .profile-strip { min-height: 90px; padding: 18px; }
            .sports-grid { grid-template-columns: 1fr; gap: 18px; }
            .sport-preview { height: 220px; }
            .sport-icon { font-size: 52px; }
            .sport-info { min-height: 74px; }
            .sport-name { font-size: 17px; }
        }

        .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px 36px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08); margin-bottom: 0; }
        .card h2 { font-size: 24px; margin-bottom: 24px; color: #1e293b; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px; }
        .card p { font-size: 16px; }

        .sports-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 28px; }
        .sport-card { display: block; min-width: 0; overflow: hidden; background: #fff; border: 1px solid #dbe3ee; border-radius: 4px; color: #334155; box-shadow: 0 5px 14px rgba(15, 23, 42, 0.08); transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease; }
        .sport-card:hover { transform: translateY(-5px); border-color: #93c5fd; box-shadow: 0 14px 24px -10px rgba(37, 99, 235, 0.28); }
        .sport-preview { height: 250px; display: flex; align-items: center; justify-content: center; overflow: hidden; background: #eef2f7; cursor: default; pointer-events: none; }
        .sport-preview img { width: 100%; height: 100%; object-fit: contain; display: block; transition: transform 0.35s ease; }
        .sport-card:hover .sport-preview img { transform: scale(1.02); }
        .sport-icon { font-size: 68px; display: block; }
        .sport-info { min-height: 112px; display: flex; flex-direction: column; justify-content: center; align-items: flex-start; gap: 8px; padding: 12px 20px 14px; background: #fff; }
        .sport-name-button { display: inline-block; border: 0; border-radius: 6px; padding: 9px 14px; background: #2563eb; color: #fff; font-size: 15px; font-weight: 700; text-decoration: none; cursor: pointer; transition: background 0.2s ease, transform 0.2s ease; }
        .sport-name-button:hover { background: #1d4ed8; }
        .sport-name-button:active, .sport-name-button.active {
            background: #55b5df;
            color: #fff;
            transform: scale(0.98);
        }
        .sport-event-details { display: grid; gap: 5px; color: #475569; font-size: 13px; }
        .sport-event-status { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .sport-event-status.ongoing { background: #dcfce7; color: #166534; }
        .sport-event-status.finished { background: #e2e8f0; color: #475569; }
        @media (max-width: 980px) {
            .sports-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        .dashboard-home.hidden { display: none; }
        .single-page-frame { display: none; width: 100%; min-height: calc(100vh - 180px); border: 0; background: #fff; overflow: hidden; }
        .single-page-frame.active { display: block; }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <div class="header-brand">
            <img class="header-logo" src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg" alt="University of Liberal Arts Bangladesh" title="ULAB">
        </div>
        <nav class="blue-nav">
            <div class="blue-nav-links">
                <a href="dashboard.php" data-page="dashboard.php" class="active" aria-current="page">Home</a>
                <?php if (!$isAdmin): ?>
                    <a href="student_registered_events.php" data-page="student_registered_events.php" target="singlePageFrame">Your Registered Events</a>
                <?php else: ?>
                    <a href="admin_events.php" data-page="admin_events.php" target="singlePageFrame">Create / Manage Events</a>
                    <a href="admin_all_registrations.php" data-page="admin_all_registrations.php" target="singlePageFrame">View All Registered</a>
                    <a href="admin_recent_events.php" data-page="admin_recent_events.php" target="singlePageFrame">Recent Events</a>
                    <a href="admin_student_accounts.php" class="all-student-accounts" data-page="admin_student_accounts.php" target="singlePageFrame">All Student Accounts</a>
                <?php endif; ?>
            </div>
            <a href="logout.php">Logout</a>
        </nav>
        <div class="profile-strip">
            <div>
                <strong>Welcome, <span class="welcome-name"><?= e($isAdmin ? 'Administrator' : ($me['full_name'] ?? 'Student')) ?></span></strong>
            </div>
        </div>
    </div>

    <?php if ($dashboardSuccess): ?><div class="dashboard-message success"><?= e($dashboardSuccess) ?></div><?php endif; ?>
    <?php if ($dashboardError): ?><div class="dashboard-message error"><?= e($dashboardError) ?></div><?php endif; ?>

    <div id="dashboardHome" class="dashboard-home">
    <div class="card">
        <h2>Explore Sports & Games</h2>
        <div class="sports-grid">
            <?php foreach ($sports as $sport): ?>
                <?php $isFootball = strcasecmp(trim((string)$sport['name']), 'Football') === 0; ?>
                <?php $isCricket = strcasecmp(trim((string)$sport['name']), 'Cricket') === 0; ?>
                <?php $isVolleyball = strcasecmp(trim((string)$sport['name']), 'Volleyball') === 0; ?>
                <?php $isBasketball = strcasecmp(trim((string)$sport['name']), 'Basketball') === 0; ?>
                <?php $isCarrom = strcasecmp(trim((string)$sport['name']), 'Carrom') === 0; ?>
                <?php $isTableTennis = strcasecmp(trim((string)$sport['name']), 'Table Tennis') === 0; ?>
                <?php $isBadminton = strcasecmp(trim((string)$sport['name']), 'Badminton') === 0; ?>
                <div class="sport-card">
                    <div class="sport-preview">
                        <?php if ($isFootball): ?>
                            <img src="dashboard-football-image.php" alt="Football">
                        <?php elseif ($isCricket): ?>
                            <img src="dashboard-cricket-image.php" alt="Cricket">
                        <?php elseif ($isVolleyball): ?>
                            <img src="dashboard-volleyball-image.php" alt="Volleyball">
                        <?php elseif ($isBasketball): ?>
                            <img src="dashboard-basketball-image.php" alt="Basketball">
                        <?php elseif ($isCarrom): ?>
                            <img src="dashboard-carrom-image.php" alt="Carrom">
                        <?php elseif ($isTableTennis): ?>
                            <img src="dashboard-table-tennis-image.php" alt="Table Tennis">
                        <?php elseif ($isBadminton): ?>
                            <img src="dashboard-badminton-image.php" alt="Badminton">
                        <?php else: ?>
                            <span class="sport-icon"><?= $icons[$sport['name']] ?? '🏅' ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="sport-info">
                        <a href="<?= e($buildSportLink($sport)) ?>" class="sport-name-button" data-page="<?= e($buildSportLink($sport)) ?>" target="singlePageFrame">
                            <?= e($sport['name']) ?>
                        </a>
                        <?php
                        $cardEvent = $sportCardEvents[$sport['name']] ?? null;
                        $cardProgressStatus = strtolower((string)($cardEvent['progress_status'] ?? ''));
                        ?>
                        <?php if (in_array($cardProgressStatus, ['ongoing', 'finished'], true)): ?>
                            <div class="sport-event-details">
                                <span>Status: <span class="sport-event-status <?= e($cardProgressStatus) ?>"><?= $cardProgressStatus === 'ongoing' ? 'On going' : 'Finished' ?></span></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    </div>
    <iframe id="singlePageFrame" name="singlePageFrame" class="single-page-frame" title="Dashboard page content"></iframe>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const home = document.getElementById('dashboardHome');
    const frame = document.getElementById('singlePageFrame');
    let frameResizeHandler = null;

    function showHome() {
        frame.removeAttribute('src');
        frame.classList.remove('active');
        home.classList.remove('hidden');
        document.querySelectorAll('.blue-nav a.active').forEach(function (activeLink) {
            activeLink.classList.remove('active');
            activeLink.removeAttribute('aria-current');
        });
        const homeLink = document.querySelector('.blue-nav a[data-page="dashboard.php"]');
        if (homeLink) {
            homeLink.classList.add('active');
            homeLink.setAttribute('aria-current', 'page');
        }
        document.querySelectorAll('.sport-name-button.active').forEach(function (activeButton) {
            activeButton.classList.remove('active');
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    frame.addEventListener('load', function () {
        const frameDocument = frame.contentDocument;
        if (!frameDocument) return;
        if (frame.getAttribute('src') && frame.getAttribute('src') !== 'about:blank') {
            frame.classList.add('active');
        }

        const compactStyles = frameDocument.createElement('style');
        compactStyles.textContent = [
            'html, body { min-height: 0 !important; }',
            'body { padding: 8px !important; background: #fff !important; }',
            '.container { width: 100% !important; max-width: none !important; margin: 0 !important; }',
            '.logo-header { display: none !important; }',
            '.header, .card { margin-bottom: 12px !important; }'
        ].join('\n');
        frameDocument.head.appendChild(compactStyles);

        if (frameResizeHandler) {
            window.removeEventListener('resize', frameResizeHandler);
        }
        frameResizeHandler = function () {
            frame.style.height = Math.max(
                frameDocument.documentElement.scrollHeight,
                window.innerHeight - 190
            ) + 'px';
        };
        frameResizeHandler();
        window.addEventListener('resize', frameResizeHandler);
        frame.scrollIntoView({ behavior: 'smooth', block: 'start' });

        frameDocument.addEventListener('click', function (event) {
            const link = event.target.closest('a');
            if (!link || !link.href) return;

            const target = new URL(link.href, frameDocument.baseURI);
            if (target.origin === window.location.origin && /\/dashboard\.php$/.test(target.pathname)) {
                event.preventDefault();
                showHome();
            }
        });
    });

    document.querySelectorAll('[data-page]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            event.preventDefault();
            const page = link.getAttribute('data-page');

            if (page === 'dashboard.php') {
                showHome();
                return;
            }

            document.querySelectorAll('.blue-nav a.active').forEach(function (activeLink) {
                activeLink.classList.remove('active');
                activeLink.removeAttribute('aria-current');
            });
            if (link.closest('.blue-nav')) {
                link.classList.add('active');
                link.setAttribute('aria-current', 'page');
            } else {
                document.querySelectorAll('.sport-name-button.active').forEach(function (activeButton) {
                    activeButton.classList.remove('active');
                });
                if (link.classList.contains('sport-name-button')) {
                    link.classList.add('active');
                }
            }

            home.classList.add('hidden');
            frame.classList.add('active');
            frame.src = new URL(page, window.location.href).href;
            frame.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
});
</script>
</body>
</html>