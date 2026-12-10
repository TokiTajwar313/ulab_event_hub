
<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();

$isAdmin = (($me['role_name'] ?? '') === 'admin' || ($me['user_id'] ?? -1) === 0 || isset($_SESSION['is_permanent_admin']));
if (!$isAdmin) {
    flash('err', 'Access Denied. Only Admins can manage registrations.');
    redirect('dashboard.php');
}

$event_id = (int)($_GET['event_id'] ?? 0);
$err = null;

// FIND VOLLEYBALL EVENT
if ($event_id <= 0) {
    $stmt = db()->query("
        SELECT event_id
        FROM events
        WHERE title LIKE '%Volleyball%'
        ORDER BY event_id ASC
        LIMIT 1
    ");

    $event_id = (int)$stmt->fetchColumn();
}

if ($event_id <= 0) {
    $stmt = db()->query("
        SELECT event_id
        FROM events
        WHERE title LIKE '%Volleyball%'
        ORDER BY event_id ASC
        LIMIT 1
    ");
    $event_id = (int)$stmt->fetchColumn();
}

// LOAD EVENT
$stmt = db()->prepare("
    SELECT event_id, title, start_time, venue
    FROM events
    WHERE event_id = ?
");
$stmt->execute([$event_id]);
$event = $stmt->fetch();

if (!$event) {
    $event = [
        'event_id' => 0,
        'title' => 'Volleyball',
        'start_time' => null,
        'venue' => 'To be announced'
    ];
    $event_id = 0;
}

// OLD FORM VALUE
function volleyball_old($key) {
    return e($_POST[$key] ?? '');
}

// EVENT SCHEDULE UPDATE
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') === 'update_event'
) {
    verify_csrf();

    $start_time = trim($_POST['start_time'] ?? '');
    $venue = trim($_POST['venue'] ?? '');

    if ($start_time === '') {
        $err = 'Event Date & Time is required.';
    } else {
        try {
            $stmt = db()->prepare("
                UPDATE events
                SET start_time = ?, venue = ?
                WHERE event_id = ?
            ");
            $stmt->execute([$start_time, $venue, $event_id]);

            flash('ok', 'Event Schedule & Venue updated successfully!');
            redirect("admin_volleyball.php?event_id=$event_id");
        } catch (PDOException $ex) {
            $err = 'Could not update the event schedule.';
        }
    }
}

// REGISTRATION SUBMIT
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['action'] ?? '') !== 'update_event'
) {

    verify_csrf();

    $team_name = trim($_POST['team_name'] ?? '');
    $category = trim($_POST['category'] ?? '');

    $player_name = trim($_POST['player_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $student_id = trim($_POST['student_id'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $batch = trim($_POST['batch'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    $captain_name = trim($_POST['captain_name'] ?? '');
    $captain_sid = trim($_POST['captain_sid'] ?? '');
    $captain_phone = trim($_POST['captain_phone'] ?? '');

    // TEAM MEMBERS
    $members = [];

    if (isset($_POST['member_name']) && is_array($_POST['member_name'])) {

        foreach ($_POST['member_name'] as $i => $name) {

            $name = trim((string)$name);

            if ($name === '') {
                continue;
            }

            $members[] = [
                'name' => $name,
                'sid' => trim($_POST['member_sid'][$i] ?? ''),
                'dept' => trim($_POST['member_dept'][$i] ?? ''),
                'jersey' => trim($_POST['member_jersey'][$i] ?? '')
            ];
        }
    }

    $members_json = json_encode(
        $members,
        JSON_UNESCAPED_UNICODE
    );

    // REQUIRED VALIDATION
    if (
        !$team_name ||
        !$category ||
        !$player_name ||
        !$email ||
        !$student_id ||
        !$department ||
        !$batch ||
        !$phone ||
        !$captain_name ||
        !$captain_sid ||
        !$captain_phone
    ) {

        $err = 'Please fill all required fields.';

    } elseif (!in_array($category, [
        "Men's Volleyball",
        "Women's Volleyball",
        "Mixed Volleyball"
    ], true)) {

        $err = 'Invalid category.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $err = 'Invalid email address.';

    } elseif (
        !preg_match('/^\d{11}$/', $phone) ||
        !preg_match('/^\d{11}$/', $captain_phone)
    ) {

        $err = 'Phone numbers must be exactly 11 digits.';

    } elseif (
        !preg_match('/^\d{1,9}$/', $student_id) ||
        !preg_match('/^\d{1,9}$/', $captain_sid)
    ) {

        $err = 'Student IDs must be up to 9 digits.';

    } elseif (!preg_match('/^\d{1,3}$/', $batch)) {

        $err = 'Batch must be up to 3 digits.';

    } else {

        // VALIDATE MEMBER IDS
        foreach ($members as $member) {

            if (
                $member['sid'] !== '' &&
                !preg_match('/^\d{1,9}$/', $member['sid'])
            ) {
                $err = 'Player Student ID must be up to 9 digits.';
                break;
            }

            if (
                $member['jersey'] !== '' &&
                !preg_match('/^\d{1,3}$/', $member['jersey'])
            ) {
                $err = 'Jersey number must be up to 3 digits.';
                break;
            }
        }
    }

    // SAVE DATABASE
    if (!$err) {

        try {

            // CHECK DUPLICATE TEAM
            $check = db()->prepare("
                SELECT id
                FROM volleyball_registrations
                WHERE event_id = ?
                AND team_name = ?
            ");

            $check->execute([
                $event_id,
                $team_name
            ]);

            if ($check->fetch()) {

                $err = 'This team is already registered.';

            } else {

                $stmt = db()->prepare("
                    INSERT INTO volleyball_registrations (
                        event_id,
                        user_id,
                        team_name,
                        category,
                        player_name,
                        email,
                        student_id,
                        department,
                        batch,
                        phone,
                        captain_name,
                        captain_sid,
                        captain_phone,
                        members_json
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                    )
                ");

                $stmt->execute([
                    $event_id,
                    $me['user_id'] ?? null,
                    $team_name,
                    $category,
                    $player_name,
                    $email,
                    $student_id,
                    $department,
                    $batch,
                    $phone,
                    $captain_name,
                    $captain_sid,
                    $captain_phone,
                    $members_json
                ]);

                flash('ok', 'Volleyball team registered successfully!');

                redirect(
                    "admin_volleyball.php?event_id=$event_id"
                );
            }

        } catch (PDOException $ex) {

            $err = 'Registration failed. Please try again.';

        }
    }
}

$success = flash('ok');

$formatted_start = $event['start_time']
    ? date('Y-m-d\TH:i', strtotime($event['start_time']))
    : '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Volleyball Registration | ULAB</title>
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
    box-shadow: 0 3px 12px rgba(0,71,122,.07);
}

.card h2 {
    font-size: 21px;
    color: var(--blue);
    margin-bottom: 20px;
}

/* EVENT INFO */

.event-info {
    background: #EAF6FF;
    border-left: 4px solid var(--blue);
    padding: 15px;
    border-radius: 7px;
    margin-bottom: 25px;
    line-height: 1.9;
}

.event-info strong {
    color: var(--dark-blue);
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
    grid-template-columns: repeat(2, minmax(0, 1fr));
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

/* TEAM MEMBER */

.member-row {
    background: #F4F8FB;
    border: 1px dashed var(--blue);
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 12px;
}

.member-grid {
    display: grid;
    grid-template-columns: 1.4fr 1fr 1fr .7fr 38px;
    gap: 10px;
    align-items: center;
}

.remove-btn {
    width: 38px;
    height: 38px;
    background: var(--red);
    border: none;
    border-radius: 6px;
    color: white;
    font-size: 20px;
    cursor: pointer;
}

.add-btn {
    background: var(--light-blue);
    color: white;
    border: none;
    border-radius: 6px;
    padding: 10px 15px;
    font-weight: bold;
    cursor: pointer;
    margin-bottom: 15px;
}

/* SUBMIT */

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

/* RESPONSIVE */

@media(max-width: 768px) {

    body {
        padding: 15px 10px;
    }

    .header {
        padding: 20px;
        flex-direction: column;
        align-items: flex-start;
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

    .member-grid {
        grid-template-columns: 1fr 1fr;
    }

    .remove-btn {
        width: 100%;
    }

}

@media(max-width: 480px) {

    .member-grid {
        grid-template-columns: 1fr;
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
            <span class="ico">🏐</span>
            Admin Panel: Manage Volleyball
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

            <button type="submit" class="submit-btn" style="width:auto;margin:10px auto 0 0;padding:11px 20px;background:var(--green);border-color:var(--green);">
                Update Event Info
            </button>

        </form>

    </div>


    <!-- FORM CARD -->

    <div class="card">

        <h2>Team Registration Form</h2>


        <form method="POST">

            <?= csrf_field() ?>


            <!-- TEAM INFORMATION -->

            <div class="section-title">
                01 — Team Information
            </div>

            <div class="grid-2">

                <div class="form-group">

                    <label>
                        Team Name <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        name="team_name"
                        value="<?= volleyball_old('team_name') ?>"
                        placeholder="Enter Team Name"
                        maxlength="150"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Category <span class="required">*</span>
                    </label>

                    <select name="category" required>

                        <option value="">Select Category</option>

                        <?php foreach ([
                            "Men's Volleyball",
                            "Women's Volleyball",
                            "Mixed Volleyball"
                        ] as $c): ?>

                            <option
                                value="<?= e($c) ?>"
                                <?= volleyball_old('category') === $c ? 'selected' : '' ?>
                            >
                                <?= e($c) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

            </div>


            <!-- REPRESENTATIVE INFORMATION -->

            <div class="section-title">
                02 — Representative Information
            </div>

            <div class="grid-2">

                <div class="form-group">

                    <label>
                        Full Name <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        name="player_name"
                        value="<?= volleyball_old('player_name') ?>"
                        placeholder="Representative Name"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Email <span class="required">*</span>
                    </label>

                    <input
                        type="email"
                        name="email"
                        value="<?= volleyball_old('email') ?>"
                        placeholder="example@email.com"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Student ID <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        name="student_id"
                        value="<?= volleyball_old('student_id') ?>"
                        pattern="[0-9]{1,9}"
                        maxlength="9"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Department <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        name="department"
                        value="<?= volleyball_old('department') ?>"
                        placeholder="e.g. CSE"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Batch <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        name="batch"
                        value="<?= volleyball_old('batch') ?>"
                        pattern="[0-9]{1,3}"
                        maxlength="3"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Phone Number <span class="required">*</span>
                    </label>

                    <input
                        type="tel"
                        name="phone"
                        value="<?= volleyball_old('phone') ?>"
                        pattern="[0-9]{11}"
                        maxlength="11"
                        placeholder="01XXXXXXXXX"
                        required
                    >

                </div>

            </div>


            <!-- CAPTAIN INFORMATION -->

            <div class="section-title">
                03 — Captain Information
            </div>

            <div class="grid-2">

                <div class="form-group">

                    <label>
                        Captain Name <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        name="captain_name"
                        value="<?= volleyball_old('captain_name') ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Captain Student ID <span class="required">*</span>
                    </label>

                    <input
                        type="text"
                        name="captain_sid"
                        value="<?= volleyball_old('captain_sid') ?>"
                        pattern="[0-9]{1,9}"
                        maxlength="9"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>
                        Captain Phone <span class="required">*</span>
                    </label>

                    <input
                        type="tel"
                        name="captain_phone"
                        value="<?= volleyball_old('captain_phone') ?>"
                        pattern="[0-9]{11}"
                        maxlength="11"
                        placeholder="01XXXXXXXXX"
                        required
                    >

                </div>

            </div>


            <!-- TEAM ROSTER -->

            <div class="section-title">

                04 — Team Players

            </div>

            <p style="font-size:13px;color:#718096;margin-bottom:15px;">
                Add your team players below. Enter the captain in this list too if the captain is playing.
            </p>

            <button
                type="button"
                class="add-btn"
                onclick="addPlayer()"
            >
                + Add Player
            </button>


            <div id="players-container">

                <?php
                $oldNames = $_POST['member_name'] ?? [];
                $oldSids = $_POST['member_sid'] ?? [];
                $oldDepts = $_POST['member_dept'] ?? [];
                $oldJerseys = $_POST['member_jersey'] ?? [];

                if (is_array($oldNames)):
                    foreach ($oldNames as $i => $name):
                ?>

                    <div class="member-row">

                        <div class="member-grid">

                            <input
                                type="text"
                                name="member_name[]"
                                placeholder="Player Name"
                                value="<?= e($name) ?>"
                            >

                            <input
                                type="text"
                                name="member_sid[]"
                                placeholder="Student ID"
                                pattern="[0-9]{1,9}"
                                maxlength="9"
                                value="<?= e($oldSids[$i] ?? '') ?>"
                            >

                            <input
                                type="text"
                                name="member_dept[]"
                                placeholder="Department"
                                value="<?= e($oldDepts[$i] ?? '') ?>"
                            >

                            <input
                                type="text"
                                name="member_jersey[]"
                                placeholder="Jersey No."
                                maxlength="3"
                                value="<?= e($oldJerseys[$i] ?? '') ?>"
                            >

                            <button
                                type="button"
                                class="remove-btn"
                                onclick="removePlayer(this)"
                            >
                                &times;
                            </button>

                        </div>

                    </div>

                <?php
                    endforeach;
                endif;
                ?>

            </div>


            <!-- SUBMIT -->

            <button type="submit" class="submit-btn">

                Add Registration

            </button>

        </form>

    </div>

</div>


<!-- JAVASCRIPT -->

<script>

function addPlayer() {

    const container = document.getElementById('players-container');

    const row = document.createElement('div');

    row.className = 'member-row';

    row.innerHTML = `
        <div class="member-grid">

            <input
                type="text"
                name="member_name[]"
                placeholder="Player Name"
            >

            <input
                type="text"
                name="member_sid[]"
                placeholder="Student ID"
                pattern="[0-9]{1,9}"
                maxlength="9"
            >

            <input
                type="text"
                name="member_dept[]"
                placeholder="Department"
            >

            <input
                type="text"
                name="member_jersey[]"
                placeholder="Jersey No."
                maxlength="3"
            >

            <button
                type="button"
                class="remove-btn"
                onclick="removePlayer(this)"
            >
                &times;
            </button>

        </div>
    `;

    container.appendChild(row);

}

function removePlayer(btn) {

    btn.closest('.member-row').remove();

}

</script>

</body>
</html>
