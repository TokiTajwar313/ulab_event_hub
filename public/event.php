<?php
require_once __DIR__ . '/../includes/functions.php';
ensure_event_registration_window_schema();
$id = (int)($_GET['id'] ?? 0);

// Fetch event details along with category name
$stmt = db()->prepare("
    SELECT e.*, v.name as venue_name, c.name as category_name 
    FROM events e 
    LEFT JOIN venues v ON v.venue_id = e.venue_id 
    LEFT JOIN categories c ON c.category_id = e.category_id 
    WHERE e.event_id = ? AND e.status = 'published'
");
$stmt->execute([$id]);
$ev = $stmt->fetch();

if (!$ev) { 
    flash('err', 'Event not found or has been unpublished.');
    redirect('index.php'); 
}

$me = current_user();

// Check if Admin
$isAdmin = ($me && (isset($_SESSION['is_permanent_admin']) || $me['role_name'] === 'admin'));

// Check if the user is already registered
$isRegistered = false;
if ($me && !$isAdmin) {
    $stmt = db()->prepare("SELECT registration_id FROM registrations WHERE event_id = ? AND user_id = ?");
    $stmt->execute([$id, $me['user_id']]);
    $isRegistered = $stmt->fetch() ? true : false;
}

// Check if this event is a Badminton tournament
$isBadminton = event_matches_sport($ev, 'Badminton');
$studentSportNames = ['Volleyball', 'Basketball', 'Cricket', 'Carrom', 'Table Tennis', 'Badminton'];
$studentSport = null;
foreach ($studentSportNames as $sportName) {
    if (event_matches_sport($ev, $sportName)) {
        $studentSport = $sportName;
        break;
    }
}

$takenCount = 0;
try {
    $stmt = db()->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'confirmed'");
    $stmt->execute([$id]);
    $takenCount = (int)$stmt->fetchColumn();
} catch (Exception $e) {}

$capacity = (int)($ev['capacity'] ?? 0);
$requiresRegistrationWindow = is_sports_registration_event($ev);
$registrationWindowStatus = event_registration_status($ev);
$fullyBooked = $capacity > 0 && $takenCount >= $capacity;
$registrationStatus = $registrationWindowStatus === 'open'
    ? ($fullyBooked ? 'Fully Booked' : 'Registration Open')
    : ($registrationWindowStatus === 'upcoming' ? 'Registration Opens Soon' : 'Registration Closed');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($ev['title']) ?> - Campus Events</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', system-ui, sans-serif; background: #f2f7fb; color: #243746; min-height: 100vh; padding: 40px 24px; }
        .container { width: 100%; max-width: 1120px; margin: 0 auto; }
        .brand-header { display: flex; align-items: center; min-height: 108px; margin-bottom: 22px; padding: 18px 30px; border: 1px solid #dce8f0; border-radius: 14px; background: #fff; box-shadow: 0 5px 16px rgba(15, 50, 80, .06); }
        .brand-header a { display: inline-flex; align-items: center; }
        .brand-header img { display: block; width: 270px; max-width: 100%; height: 68px; object-fit: contain; object-position: left center; }

        .back-link { display: inline-block; color: #0071ba; text-decoration: none; margin-bottom: 22px; font-size: 16px; font-weight: 600; transition: color 0.2s; }
        .back-link:hover { color: #004b7a; text-decoration: underline; }
        .back-link.bottom-link { margin: 22px 0 0; }

        .card { background: #fff; border: 1px solid #dce8f0; border-radius: 16px; padding: 48px; box-shadow: 0 12px 30px rgba(15, 50, 80, .1); }

        .badge { display: inline-block; background: #e6f4fb; color: #005b91; padding: 6px 12px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 15px; }
        .status-badge { background: #e8f7ed; color: #18743a; margin-left: 8px; }
        .status-badge.closed { background: #fff0ef; color: #b42318; }
        .event-banner { height: 320px; margin: -48px -48px 34px; border-radius: 16px 16px 0 0; background: linear-gradient(135deg,#0071ba,#004b7a); overflow: hidden; }
        .event-banner img { width: 100%; height: 100%; object-fit: cover; }
        
        h1 { font-size: 34px; font-weight: 700; color: #123b5d; margin-bottom: 18px; line-height: 1.3; }
        .description { color: #526779; font-size: 17px; line-height: 1.75; margin-bottom: 34px; }
        
        .details-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 22px; margin-bottom: 28px; background: #f7fafc; padding: 26px; border-radius: 12px; border: 1px solid #dce8f0; }
        .detail-item { display: flex; align-items: flex-start; gap: 10px; }
        .detail-icon { font-size: 20px; }
        .detail-text label { display: block; font-size: 13px; color: #63798b; text-transform: uppercase; font-weight: 700; margin-bottom: 6px; }
        .detail-text span { font-size: 16px; color: #243746; font-weight: 500; }
        
        .action-area { margin-top: 30px; text-align: center; border-top: 1px solid #dce8f0; padding-top: 30px; }
        
        .action-area form { max-width: 560px; margin: 0 auto; }
        .btn { display: inline-block; width: 100%; max-width: 560px; padding: 17px 20px; background: #0071ba; color: #fff; font-weight: 700; font-size: 17px; border: none; border-radius: 9px; cursor: pointer; transition: background 0.2s, transform 0.1s; text-decoration: none; }
        .btn:hover { background: #005b91; }
        .btn:active { transform: scale(0.98); }
        
        .btn-secondary { background: #13834b; color: #ffffff; }
        .btn-secondary:hover { background: #0d673a; }
        
        .alert { padding: 15px; border-radius: 8px; font-size: 14px; font-weight: 500; margin-top: 10px; }
        .alert-warning { background: #fff8e6; border-left: 4px solid #e6a700; color: #765300; text-align: left; }
        .alert-success { background: #e8f7ed; border-left: 4px solid #22a35a; color: #17663a; }
        .alert-danger { background: #fff0ef; border-left: 4px solid #d92d20; color: #b42318; }
        @media (max-width: 600px) {
            body { padding: 20px 12px; }
            .brand-header { min-height: 82px; padding: 10px 16px; }
            .brand-header img { width: 220px; height: 54px; }
            .card { padding: 24px; }
            .event-banner { height: 210px; margin: -24px -24px 24px; }
            h1 { font-size: 25px; }
            .description { font-size: 15px; }
            .details-grid { grid-template-columns: 1fr; gap: 16px; padding: 18px; }
        }
    </style>
</head>
<body>

<div class="container">
    <header class="brand-header">
        <a href="index.php" aria-label="ULAB Sports and Games home">
            <img src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg"
                 alt="University of Liberal Arts Bangladesh"
                 title="ULAB">
        </a>
    </header>
    <div class="card">
        <?php if (!empty($ev['event_image'])): ?>
            <div class="event-banner">
                <img src="<?= e($ev['event_image']) ?>" alt="<?= e($ev['title']) ?> banner">
            </div>
        <?php endif; ?>
        <span class="badge"><?= e($ev['category_name'] ?? 'General Event') ?></span>
        <span class="badge status-badge <?= $registrationWindowStatus !== 'open' || $fullyBooked ? 'closed' : '' ?>"><?= e($registrationStatus) ?></span>
        <h1><?= e($ev['title']) ?></h1>
        <p class="description"><?= nl2br(e($ev['description'])) ?></p>
        
        <div class="details-grid">
            <div class="detail-item">
                <div class="detail-icon">📍</div>
                <div class="detail-text">
                    <label>Venue</label>
                    <span><?= e($ev['venue_name'] ?: ($ev['venue'] ?? 'To Be Announced')) ?></span>
                </div>
            </div>
            <div class="detail-item">
                <div class="detail-icon">📅</div>
                <div class="detail-text">
                    <label>Date & Time</label>
                    <span><?= e(fmt_dt($ev['start_time'])) ?></span>
                </div>
            </div>
            <div class="detail-item">
                <div class="detail-icon">👥</div>
                <div class="detail-text">
                    <label>Capacity</label>
                    <span><?= e($ev['capacity']) ?> Seats</span>
                </div>
            </div>
            <div class="detail-item">
                <div class="detail-icon">⏳</div>
                <div class="detail-text">
                    <label><?= $requiresRegistrationWindow ? 'Registration opens' : 'Registration deadline' ?></label>
                    <span><?= e(fmt_dt($requiresRegistrationWindow ? ($ev['registration_open_at'] ?? '') : ($ev['registration_deadline'] ?? ''))) ?></span>
                </div>
            </div>
            <?php if ($requiresRegistrationWindow): ?>
            <div class="detail-item">
                <div class="detail-icon">⏳</div>
                <div class="detail-text">
                    <label>Registration closes</label>
                    <span><?= e(fmt_dt($ev['registration_deadline'] ?? '')) ?></span>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($ev['objectives']) || !empty($ev['eligibility']) || !empty($ev['rules']) || !empty($ev['organizer']) || !empty($ev['contact'])): ?>
            <div class="details-grid">
                <?php if (!empty($ev['organizer'])): ?>
                    <div class="detail-item"><div class="detail-icon">🏛️</div><div class="detail-text"><label>Organizer</label><span><?= e($ev['organizer']) ?></span></div></div>
                <?php endif; ?>
                <?php if (!empty($ev['contact'])): ?>
                    <div class="detail-item"><div class="detail-icon">☎️</div><div class="detail-text"><label>Contact</label><span><?= e($ev['contact']) ?></span></div></div>
                <?php endif; ?>
                <?php if (!empty($ev['eligibility'])): ?>
                    <div class="detail-item"><div class="detail-icon">✅</div><div class="detail-text"><label>Eligibility</label><span><?= nl2br(e($ev['eligibility'])) ?></span></div></div>
                <?php endif; ?>
                <?php if (!empty($ev['objectives'])): ?>
                    <div class="detail-item"><div class="detail-icon">🎯</div><div class="detail-text"><label>Objectives</label><span><?= nl2br(e($ev['objectives'])) ?></span></div></div>
                <?php endif; ?>
                <?php if (!empty($ev['rules'])): ?>
                    <div class="detail-item" style="grid-column:1/-1"><div class="detail-icon">📋</div><div class="detail-text"><label>Rules & Regulations</label><span><?= nl2br(e($ev['rules'])) ?></span></div></div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="action-area">
            <?php if (!$me): ?>
                <div class="alert alert-warning" style="text-align:center; margin-bottom:15px;">
                    You need to be logged in to register.
                </div>
                <a href="login.php" class="btn">Login to Register</a>
                
            <?php elseif ($isAdmin): ?>
                <div class="alert alert-warning">
                    <strong>Admin Account:</strong> You are logged in as an Administrator. Admins cannot register for events.
                </div>
                
            <?php elseif ($isRegistered): ?>
                <div class="alert alert-success">
                    ✅ You are already registered for this event! Check your dashboard for details.
                </div>

            <?php elseif ($registrationWindowStatus !== 'open' || $fullyBooked): ?>
                <div class="alert alert-danger">
                    <?php if ($fullyBooked): ?>
                        All available seats have been booked.
                    <?php elseif ($registrationWindowStatus === 'upcoming'): ?>
                        Registration opens at <?= e(fmt_dt($ev['registration_open_at'])) ?>.
                    <?php elseif ($registrationWindowStatus === 'not_set'): ?>
                        The admin has not set the registration window yet.
                    <?php else: ?>
                        The registration window has closed.
                    <?php endif; ?>
                </div>
                
            <?php else: ?>
                <?php if ($isBadminton): ?>
                    <!-- Badminton Special Registration -->
                    <a href="student_badminton.php?event_id=<?= $ev['event_id'] ?>" class="btn btn-secondary">Register for Badminton Tournament</a>
                <?php elseif ($studentSport): ?>
                    <?php
                        $studentSportPages = [
                            'Volleyball' => 'student_volleyball.php',
                            'Basketball' => 'student_basketball.php',
                            'Cricket' => 'student_cricket.php',
                            'Carrom' => 'student_carrom.php',
                            'Table Tennis' => 'student_table_tennis.php'
                        ];
                    ?>
                    <a href="<?= e($studentSportPages[$studentSport]) ?>?event_id=<?= $ev['event_id'] ?>" class="btn btn-secondary">Register for <?= e($studentSport) ?></a>
                <?php else: ?>
                    <!-- Standard Event Registration -->
                    <form method="post" action="register_event.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="event_id" value="<?= $ev['event_id'] ?>">
                        <button type="submit" class="btn">Register Now</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    <a href="index.php" class="back-link bottom-link">&larr; Back to Events</a>
</div>

</body>
</html>