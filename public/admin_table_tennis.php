
<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();

$event_id = (int)($_GET['event_id'] ?? 0);
$err = null;

// Ensure the doubles fields exist for this registration table.
try {
    $partnerColumns = [];
    foreach (db()->query("SHOW COLUMNS FROM table_tennis_registrations")->fetchAll() as $column) {
        $partnerColumns[strtolower($column['Field'])] = true;
    }

    $requiredPartnerColumns = [
        'partner_email' => 'VARCHAR(255) NULL',
        'partner_department' => 'VARCHAR(255) NULL',
        'partner_gender' => 'VARCHAR(20) NULL',
        'partner_batch' => 'VARCHAR(20) NULL'
    ];

    foreach ($requiredPartnerColumns as $columnName => $columnType) {
        if (!isset($partnerColumns[$columnName])) {
            db()->exec("ALTER TABLE table_tennis_registrations ADD COLUMN `{$columnName}` {$columnType}");
        }
    }
} catch (PDOException $ex) {
    $err = 'Could not prepare doubles partner fields.';
}

// Load Event
if ($event_id > 0) {
    $stmt = db()->prepare("
        SELECT event_id, title, start_time, venue
        FROM events
        WHERE event_id = ?
    ");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch();
}

if (empty($event)) {
    $stmt = db()->prepare("
        SELECT event_id, title, start_time, venue
        FROM events
        ORDER BY event_id ASC
        LIMIT 1
    ");
    $stmt->execute();
    $event = $stmt->fetch();

    if ($event) {
        $event_id = (int)$event['event_id'];
    }
}

if (!$event) {
    $event = [
        'event_id' => 0,
        'title' => 'Table Tennis',
        'start_time' => null,
        'venue' => 'To be announced'
    ];
    $event_id = 0;
}

// Event Schedule Update
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'update_event'
) {
    verify_csrf();

    $venue = trim($_POST['venue'] ?? '');
    $start_time = trim($_POST['start_time'] ?? '');

    if ($event_id <= 0) {
        $err = 'Table Tennis event is not configured yet.';
    } elseif ($start_time === '') {
        $err = 'Event Date & Time is required.';
    } else {
        try {
            $stmt = db()->prepare("
                UPDATE events
                SET venue = ?, start_time = ?
                WHERE event_id = ?
            ");
            $stmt->execute([$venue, $start_time, $event_id]);

            flash('ok', 'Table Tennis schedule updated successfully!');
            redirect("admin_table_tennis.php?event_id=$event_id");
        } catch (PDOException $ex) {
            $err = 'Could not update the event schedule.';
        }
    }
}

// Registration Submit
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') !== 'update_event'
) {

    verify_csrf();

    $player_name = trim($_POST['player_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $student_id = trim($_POST['student_id'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $batch = trim($_POST['batch'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    $game_type = trim($_POST['game_type'] ?? '');

    $partner_name = trim($_POST['partner_name'] ?? '');
    $partner_student_id = trim($_POST['partner_student_id'] ?? '');
    $partner_phone = trim($_POST['partner_phone'] ?? '');
    $partner_email = trim($_POST['partner_email'] ?? '');
    $partner_department = trim($_POST['partner_department'] ?? '');
    $partner_gender = trim($_POST['partner_gender'] ?? '');
    $partner_batch = trim($_POST['partner_batch'] ?? '');

    // Required Validation
    if (
        !$player_name ||
        !$email ||
        !$student_id ||
        !$department ||
        !$batch ||
        !$gender ||
        !$phone ||
        !$game_type
    ) {
        $err = 'Please fill all required fields.';
    }

    elseif ($event_id <= 0) {
        $err = 'Table Tennis event is not configured yet.';
    }

    // Format Validation
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Invalid email address.';
    }

    elseif (!preg_match('/^\d{11}$/', $phone)) {
        $err = 'Phone number must be exactly 11 digits.';
    }

    elseif (!preg_match('/^\d{1,9}$/', $student_id)) {
        $err = 'Student ID must contain up to 9 digits.';
    }

    elseif (!preg_match('/^\d{1,3}$/', $batch)) {
        $err = 'Batch must contain up to 3 digits.';
    }

    elseif (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
        $err = 'Invalid gender.';
    }

    elseif (!in_array($game_type, ['Singles', 'Doubles'], true)) {
        $err = 'Invalid game type.';
    }

    elseif (
        $game_type === 'Doubles' &&
        (!$partner_name || !$partner_email || !$partner_student_id || !$partner_department || !$partner_gender || !$partner_batch || !$partner_phone)
    ) {
        $err = 'Please provide all doubles partner information.';
    }

    elseif ($game_type === 'Doubles' && !filter_var($partner_email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Invalid partner email address.';
    }

    elseif ($game_type === 'Doubles' && !in_array($partner_gender, ['Male', 'Female', 'Other'], true)) {
        $err = 'Invalid partner gender.';
    }

    elseif ($game_type === 'Doubles' && !preg_match('/^\d{1,3}$/', $partner_batch)) {
        $err = 'Partner Batch must contain up to 3 digits.';
    }

    elseif (
        $game_type === 'Doubles' &&
        (
            !preg_match('/^\d{1,9}$/', $partner_student_id) ||
            !preg_match('/^\d{11}$/', $partner_phone)
        )
    ) {
        $err = 'Invalid partner Student ID or Phone.';
    }

    else {

        try {

            // Check Duplicate Registration
            $check = db()->prepare("
                SELECT id
                FROM table_tennis_registrations
                WHERE event_id = ?
                AND student_id = ?
            ");

            $check->execute([$event_id, $student_id]);

            if ($check->fetch()) {

                $err = 'You have already registered for this event.';

            } else {

                // Insert Registration
                $stmt = db()->prepare("
                    INSERT INTO table_tennis_registrations (
                        event_id,
                        user_id,
                        player_name,
                        email,
                        student_id,
                        department,
                        batch,
                        gender,
                        phone,
                        game_type,
                        partner_name,
                        partner_student_id,
                        partner_phone,
                        partner_email,
                        partner_department,
                        partner_gender,
                        partner_batch
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $event_id,
                    $me['user_id'] ?? null,
                    $player_name,
                    $email,
                    $student_id,
                    $department,
                    $batch,
                    $gender,
                    $phone,
                    $game_type,
                    $game_type === 'Doubles' ? $partner_name : null,
                    $game_type === 'Doubles' ? $partner_student_id : null,
                    $game_type === 'Doubles' ? $partner_phone : null,
                    $game_type === 'Doubles' ? $partner_email : null,
                    $game_type === 'Doubles' ? $partner_department : null,
                    $game_type === 'Doubles' ? $partner_gender : null,
                    $game_type === 'Doubles' ? $partner_batch : null
                ]);

                flash('ok', 'Table Tennis registration successful!');

                redirect("admin_table_tennis.php?event_id=$event_id");
            }

        } catch (PDOException $ex) {

            $err = 'Registration failed. Please try again.';
        }
    }
}

// Previous values
function old($key) {
    return e($_POST[$key] ?? '');
}

$success = flash('ok');

$formatted_start = !empty($event['start_time'])
    ? date('Y-m-d\TH:i', strtotime($event['start_time']))
    : '';
?>

<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Table Tennis Registration | ULAB</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>

:root {
    --blue: #0071BA;
    --dark-blue: #004B7A;
    --light-blue: #32A1DA;
    --yellow: #FFC00E;
    --white: #FFFFFF;
    --bg: #F4F8FB;
    --text: #243746;
    --border: #DCE8F0;
    --green: #16A34A;
    --red: #DC2626;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', Arial, sans-serif;
    background: var(--bg);
    color: var(--text);
    padding: 30px 2.5%;
}

.container {
    max-width: 1500px;
    width: 100%;
    margin: auto;
}

/* HEADER */

.header {
    background: var(--blue);
    color: white;
    padding: 20px 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;
}

.header h1 {
    font-size: 23px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.header-logo {
    height: 58px;
    width: auto;
    background: #fff;
    border-radius: 8px;
    padding: 6px 10px;
    object-fit: contain;
}

.logo-header {
    display: flex;
    align-items: center;
    min-height: 112px;
    margin-bottom: 18px;
    padding: 20px 30px;
    background: #fff;
    border: 1px solid #dbe3ee;
    border-radius: 10px;
}

.header-logo {
    height: 58px;
    width: auto;
    background: #fff;
    border-radius: 8px;
    padding: 6px 10px;
    object-fit: contain;
}

.header h1 .ico {
    background: var(--yellow);
    color: var(--dark-blue);
    width: 45px;
    height: 45px;
    border-radius: 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    flex-shrink: 0;
}

.header a {
    display: inline-block;
    color: var(--white);
    text-decoration: none;
    font-weight: 600;
}

.header a:hover {
    color: var(--yellow);
}

/* CARD */

.card {
    background: white;
    padding: 28px;
    border: 1px solid var(--border);
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0, 71, 122, 0.07);
}

.card h2 {
    font-size: 21px;
    color: var(--blue);
    margin-bottom: 22px;
}

/* SECTION */

.section-title {
    color: var(--blue);
    font-size: 16px;
    font-weight: bold;
    padding-bottom: 12px;
    margin: 25px 0 18px;
    border-bottom: 2px solid var(--yellow);
}

/* GRID */

.grid-2 {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    margin-bottom: 16px;
    min-width: 0;
}

/* LABEL */

label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 8px;
}

.required {
    color: var(--red);
}

/* INPUT */

input,
select {
    width: 100%;
    height: 45px;
    padding: 10px 13px;
    border: 1px solid var(--border);
    border-radius: 7px;
    background: white;
    color: var(--text);
    font-size: 14px;
    font-family: inherit;
    outline: none;
    transition: .2s;
}

input:focus,
select:focus {
    border-color: var(--blue);
    box-shadow: 0 0 0 3px rgba(0,113,186,.10);
}

/* PARTNER BOX */

#partner-section {
    display: none;
    background: #F4F8FB;
    padding: 20px;
    border: 1px dashed var(--blue);
    border-radius: 9px;
    margin-top: 15px;
}

#partner-section h3 {
    color: var(--blue);
    font-size: 16px;
    margin-bottom: 18px;
}

/* BUTTON */

.submit-btn {
    display: block;
    width: 220px;
    margin: 10px auto 0;
    padding: 14px;
    background: #111827;
    color: white;
    border: 2px solid #111827;
    border-radius: 7px;
    font-size: 16px;
    font-weight: bold;
    cursor: pointer;
    transition: .3s;
}

.submit-btn:hover {
    background: #000;
    border-color: #000;
}

.submit-btn.btn-success {
    width: auto;
    margin: 10px auto 0 0;
    padding: 11px 20px;
    background: var(--green);
    border: 2px solid var(--green);
}

.submit-btn.btn-success:hover {
    background: #15803D;
}

/* ALERT */

.alert {
    padding: 14px 18px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-weight: 600;
}

.alert-success {
    background: #DCFCE7;
    color: #166534;
    border-left: 4px solid var(--green);
}

.alert-danger {
    background: #FEE2E2;
    color: #991B1B;
    border-left: 4px solid var(--red);
}

/* EVENT INFO */

.event-info {
    background: #EAF6FF;
    border-left: 4px solid var(--blue);
    padding: 15px;
    border-radius: 7px;
    margin-bottom: 20px;
    line-height: 1.8;
}

.event-info strong {
    color: var(--dark-blue);
}

/* RESPONSIVE */

@media(max-width: 650px) {

    body {
        padding: 15px 10px;
    }

    .header {
        padding: 20px;
        align-items: flex-start;
        flex-direction: column;
    }

    .header h1 {
        font-size: 21px;
    }

    .card {
        padding: 18px;
    }

    .grid-2 {
        grid-template-columns: 1fr;
        gap: 5px;
    }

}

::selection {
    background: var(--yellow);
    color: var(--dark-blue);
}

</style>

</head>

<body>

<div class="container">

    <div class="logo-header">
        <img class="header-logo" src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg" alt="ULAB" title="ULAB">
    </div>

    <!-- HEADER -->

    <div class="header">

        <h1>
            <span class="ico">🏓</span>
            Admin Panel: Table Tennis
        </h1>
        <a href="dashboard.php">← Back to Dashboard</a>

    </div>


    <!-- ALERT -->

    <?php if ($success): ?>

        <div class="alert alert-success">
            <?= e($success) ?>
        </div>

    <?php endif; ?>

    <?php if ($err): ?>

        <div class="alert alert-danger">
            <?= e($err) ?>
        </div>

    <?php endif; ?>


    <!-- EVENT SCHEDULE -->

    <div class="card">

        <h2>Event Schedule & Venue</h2>

        <form method="POST">

            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_event">

            <div class="grid-2">

                <div class="form-group">
                    <label>Date & Time <span class="required">*</span></label>
                    <input type="datetime-local" name="start_time" value="<?= e($formatted_start) ?>" required>
                </div>

                <div class="form-group">
                    <label>Venue <span class="required">*</span></label>
                    <input type="text" name="venue" value="<?= e($event['venue'] ?? '') ?>" placeholder="e.g. Main Campus" required>
                </div>

            </div>

            <button type="submit" class="submit-btn btn-success">
                Update Event Info
            </button>

        </form>

    </div>


    <!-- FORM -->

    <div class="card">

        <h2>Player Registration Form</h2>


        <form method="POST">

            <?= csrf_field() ?>


            <!-- PLAYER INFORMATION -->

            <div class="section-title">
                01 — Player Information
            </div>

            <div class="grid-2">

                <div class="form-group">

                    <label>Full Name <span class="required">*</span></label>

                    <input
                        type="text"
                        name="player_name"
                        value="<?= old('player_name') ?>"
                        placeholder="Enter your full name"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Email <span class="required">*</span></label>

                    <input
                        type="email"
                        name="email"
                        value="<?= old('email') ?>"
                        placeholder="example@email.com"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Student ID <span class="required">*</span></label>

                    <input
                        type="text"
                        name="student_id"
                        value="<?= old('student_id') ?>"
                        pattern="[0-9]{1,9}"
                        maxlength="9"
                        placeholder="Enter Student ID"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Department <span class="required">*</span></label>

                    <input
                        type="text"
                        name="department"
                        value="<?= old('department') ?>"
                        placeholder="e.g. CSE"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Batch <span class="required">*</span></label>

                    <input
                        type="text"
                        name="batch"
                        value="<?= old('batch') ?>"
                        pattern="[0-9]{1,3}"
                        maxlength="3"
                        placeholder="Enter Batch"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Gender <span class="required">*</span></label>

                    <select name="gender" required>

                        <option value="">Select Gender</option>

                        <?php foreach (['Male','Female','Other'] as $g): ?>

                            <option
                                value="<?= $g ?>"
                                <?= old('gender') === $g ? 'selected' : '' ?>
                            >
                                <?= $g ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Phone Number <span class="required">*</span></label>

                    <input
                        type="tel"
                        name="phone"
                        value="<?= old('phone') ?>"
                        pattern="[0-9]{11}"
                        maxlength="11"
                        placeholder="01XXXXXXXXX"
                        required
                    >

                </div>

            </div>


            <!-- GAME TYPE -->

            <div class="section-title">
                02 — Game Information
            </div>

            <div class="form-group">

                <label>Game Type <span class="required">*</span></label>

                <select name="game_type" id="game_type" required>

                    <option value="">Select Game Type</option>

                    <option value="Singles"
                        <?= old('game_type') === 'Singles' ? 'selected' : '' ?>>
                        Singles
                    </option>

                    <option value="Doubles"
                        <?= old('game_type') === 'Doubles' ? 'selected' : '' ?>>
                        Doubles
                    </option>

                </select>

            </div>


            <!-- PARTNER INFORMATION -->

            <div id="partner-section">

                <h3>03 — Doubles Partner Information</h3>

                <div class="grid-2">

                    <div class="form-group">

                        <label>Partner Name <span class="required">*</span></label>

                        <input
                            type="text"
                            name="partner_name"
                            id="partner_name"
                            value="<?= old('partner_name') ?>"
                            placeholder="Partner Full Name"
                        >

                    </div>

                    <div class="form-group">

                        <label>Partner Email <span class="required">*</span></label>

                        <input
                            type="email"
                            name="partner_email"
                            id="partner_email"
                            value="<?= old('partner_email') ?>"
                            placeholder="partner@email.com"
                        >

                    </div>


                    <div class="form-group">

                        <label>Partner Student ID <span class="required">*</span></label>

                        <input
                            type="text"
                            name="partner_student_id"
                            id="partner_student_id"
                            value="<?= old('partner_student_id') ?>"
                            pattern="[0-9]{1,9}"
                            maxlength="9"
                            placeholder="Partner Student ID"
                        >

                    </div>

                    <div class="form-group">

                        <label>Partner Department <span class="required">*</span></label>

                        <input
                            type="text"
                            name="partner_department"
                            id="partner_department"
                            value="<?= old('partner_department') ?>"
                            placeholder="e.g. CSE"
                        >

                    </div>

                    <div class="form-group">

                        <label>Partner Batch <span class="required">*</span></label>

                        <input
                            type="text"
                            name="partner_batch"
                            id="partner_batch"
                            value="<?= old('partner_batch') ?>"
                            pattern="[0-9]{1,3}"
                            maxlength="3"
                            placeholder="Enter Batch"
                        >

                    </div>

                    <div class="form-group">

                        <label>Partner Gender <span class="required">*</span></label>

                        <select name="partner_gender" id="partner_gender">
                            <option value="">Select Gender</option>
                            <?php foreach (['Male','Female','Other'] as $g): ?>
                                <option value="<?= $g ?>" <?= old('partner_gender') === $g ? 'selected' : '' ?>>
                                    <?= $g ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                    </div>

                    <div class="form-group">

                        <label>Partner Phone <span class="required">*</span></label>

                        <input
                            type="tel"
                            name="partner_phone"
                            id="partner_phone"
                            value="<?= old('partner_phone') ?>"
                            pattern="[0-9]{11}"
                            maxlength="11"
                            placeholder="01XXXXXXXXX"
                        >

                    </div>

                </div>

            </div>


            <!-- SUBMIT -->

            <button type="submit" class="submit-btn">
                Add Registration
            </button>

        </form>

    </div>

</div>


<script>

const gameType = document.getElementById('game_type');
const partnerSection = document.getElementById('partner-section');

const partnerInputs = [
    document.getElementById('partner_name'),
    document.getElementById('partner_email'),
    document.getElementById('partner_student_id'),
    document.getElementById('partner_department'),
    document.getElementById('partner_batch'),
    document.getElementById('partner_gender'),
    document.getElementById('partner_phone')
];

function togglePartner() {

    const isDoubles = gameType.value === 'Doubles';

    partnerSection.style.display = isDoubles ? 'block' : 'none';

    partnerInputs.forEach(input => {
        input.required = isDoubles;
    });

}

gameType.addEventListener('change', togglePartner);

togglePartner();

</script>

</body>
</html>
