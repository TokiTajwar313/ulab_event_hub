<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin'
    || ($me['user_id'] ?? -1) === 0
    || isset($_SESSION['is_permanent_admin']));
if ($isAdmin) {
    flash('err', 'Students only. Admin accounts cannot register for Football.');
    redirect('dashboard.php');
}
if (isset($_GET['edit_id']) || isset($_POST['edit_id'])) {
    flash('err', 'Registration updates are not available.');
    redirect('student_registered_events.php');
}

function valid_football_phone(string $phone): bool
{
    return (bool)preg_match('/^01[3-9]\d{8}$/', $phone);
}

function student_football_upload(string $field, string $uploadDir, ?string &$error): ?string
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
        $error = 'Image upload failed or exceeds 2MB.';
        return null;
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        $error = 'Invalid image upload.';
        return null;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if (!$finfo) {
        $error = 'Could not verify the uploaded image type.';
        return null;
    }
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        $error = 'Images must be JPG, PNG or WEBP.';
        return null;
    }

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        $error = 'Could not create the Football image directory.';
        return null;
    }
    $fileName = 'student_fb_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $fileName)) {
        $error = 'Could not save the uploaded image.';
        return null;
    }

    return 'uploads/football/' . $fileName;
}

function student_football_delete_upload(?string $relativePath): void
{
    if (!$relativePath || strpos($relativePath, 'uploads/football/student_fb_') !== 0) {
        return;
    }

    $path = __DIR__ . '/../' . $relativePath;
    if (is_file($path)) {
        unlink($path);
    }
}

$eventsStmt = db()->query("
    SELECT e.event_id, e.title, e.start_time, e.venue, e.capacity,
           e.status, e.registration_open_at, e.registration_deadline,
           c.name AS category_name
    FROM events e
    LEFT JOIN categories c ON c.category_id = e.category_id
    WHERE e.status = 'published'
    ORDER BY e.start_time ASC
");
$events = array_values(array_filter(
    $eventsStmt->fetchAll(),
    static function (array $event): bool {
        return event_matches_sport($event, 'Football');
    }
));
foreach ($events as &$footballEvent) {
    $footballEvent['is_football_event'] = true;
}
unset($footballEvent);
$eventsById = [];
foreach ($events as $footballEvent) {
    $eventsById[(int)$footballEvent['event_id']] = $footballEvent;
}
$footballWindows = [];
foreach ($events as $footballEvent) {
    $opensAt = strtotime((string)($footballEvent['registration_open_at'] ?? ''));
    $closesAt = strtotime((string)($footballEvent['registration_deadline'] ?? ''));
    $footballWindows[(string)(int)$footballEvent['event_id']] = [
        'opensAt' => $opensAt !== false ? $opensAt : null,
        'closesAt' => $closesAt !== false ? $closesAt : null
    ];
}
$editIdValue = $_POST['edit_id'] ?? $_GET['edit_id'] ?? 0;
$editId = is_scalar($editIdValue) ? (int)$editIdValue : 0;
$editRecord = null;
if ($editId > 0) {
    $editStmt = db()->prepare('SELECT * FROM football_registrations WHERE id = ? AND user_id = ? LIMIT 1');
    $editStmt->execute([$editId, (int)$me['user_id']]);
    $editRecord = $editStmt->fetch() ?: null;
    if (!$editRecord) {
        flash('err', 'Football registration not found.');
        redirect('student_registered_events.php');
    }
}
$pendingEventRegistration = !$events && !$editRecord;

$postValue = static function (string $key, string $default = ''): string {
    $value = $_POST[$key] ?? $default;
    return is_scalar($value) ? (string)$value : $default;
};
$eventIdValue = $_POST['event_id'] ?? $_GET['event_id'] ?? ($editRecord['event_id'] ?? ($events[0]['event_id'] ?? 0));
$requestedEventId = is_scalar($eventIdValue) ? (int)$eventIdValue : (int)($events[0]['event_id'] ?? 0);
$form = [
    'event_id' => $requestedEventId,
    'player_name' => $postValue('player_name', (string)($editRecord['player_name'] ?? '')),
    'email' => $postValue('email', (string)($editRecord['email'] ?? '')),
    'student_id' => $postValue('student_id', (string)($editRecord['student_id'] ?? '')),
    'department' => $postValue('department', (string)($editRecord['department'] ?? '')),
    'batch' => $postValue('batch', (string)($editRecord['batch'] ?? '')),
    'gender' => $postValue('gender', (string)($editRecord['gender'] ?? '')),
    'phone' => $postValue('phone', (string)($editRecord['phone'] ?? '')),
    'category' => $postValue('category', (string)($editRecord['category'] ?? '')),
    'group_name' => $postValue('group_name', (string)($editRecord['group_name'] ?? '')),
    'match_date' => $postValue('match_date', (string)($editRecord['match_date'] ?? '')),
    'match_time' => $postValue('match_time', substr((string)($editRecord['match_time'] ?? ''), 0, 5)),
    'venue' => $postValue('venue', (string)($editRecord['venue'] ?? '')),
    'team_name' => $postValue('team_name', (string)($editRecord['team_name'] ?? '')),
    'captain_name' => $postValue('captain_name', (string)($editRecord['captain_name'] ?? '')),
    'captain_sid' => $postValue('captain_sid', (string)($editRecord['captain_sid'] ?? '')),
    'captain_phone' => $postValue('captain_phone', (string)($editRecord['captain_phone'] ?? '')),
    'emergency_name' => $postValue('emergency_name', (string)($editRecord['emergency_name'] ?? '')),
    'emergency_phone' => $postValue('emergency_phone', (string)($editRecord['emergency_phone'] ?? '')),
    'tshirt_size' => $postValue('tshirt_size', (string)($editRecord['tshirt_size'] ?? '')),
    'jersey_size' => $postValue('jersey_size', (string)($editRecord['jersey_size'] ?? '')),
    'experience' => $postValue('experience', (string)($editRecord['experience'] ?? ''))
];
$members = [];
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $editRecord) {
    $existingMembers = json_decode((string)($editRecord['members_json'] ?? '[]'), true);
    $members = is_array($existingMembers) ? $existingMembers : [];
} elseif (isset($_POST['member_name']) && is_array($_POST['member_name'])) {
    foreach ($_POST['member_name'] as $index => $memberName) {
        $memberName = is_scalar($memberName) ? trim((string)$memberName) : '';
        $memberValue = static function (string $field) use ($index): string {
            $values = $_POST[$field] ?? [];
            $value = is_array($values) ? ($values[$index] ?? '') : '';
            return is_scalar($value) ? trim((string)$value) : '';
        };
        if ($memberName !== '' || $memberValue('sid') !== '' || $memberValue('dept') !== '' ||
            $memberValue('role') !== '' || $memberValue('jersey') !== '') {
            $members[] = [
                'name' => $memberName,
                'sid' => $memberValue('sid'),
                'dept' => $memberValue('dept'),
                'role' => $memberValue('role'),
                'jersey' => $memberValue('jersey')
            ];
        }
    }
}
$error = '';
$membersJson = '[]';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    foreach ($form as $key => $value) {
        if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
            $form[$key] = trim((string)$_POST[$key]);
        }
    }
    $eventId = (int)$form['event_id'];

    if ($editRecord) {
        $eventId = (int)$editRecord['event_id'];
        $form['event_id'] = $eventId;
    } elseif ($pendingEventRegistration) {
        $eventId = 0;
        $form['event_id'] = 0;
    } elseif (!isset($eventsById[$eventId])) {
        $error = 'Choose an available Football event.';
    } else {
        $selectedFootballEvent = $eventsById[$eventId];
        $windowStatus = event_registration_status($selectedFootballEvent);
        if (($selectedFootballEvent['status'] ?? '') !== 'published') {
            $error = 'This Football event is not open for registration.';
        } elseif ($windowStatus !== 'open' && $windowStatus !== 'not_set') {
            $error = $windowStatus === 'upcoming'
                ? 'Football registration has not opened yet.'
                : 'The Football registration window has closed.';
        }
    }

    if ($error === '' && (
        strlen($form['player_name']) < 2 ||
        !filter_var($form['email'], FILTER_VALIDATE_EMAIL) ||
        !preg_match('/^\d{1,9}$/', $form['student_id']) ||
        $form['department'] === '' ||
        !preg_match('/^\d{1,3}$/', $form['batch']) ||
        !in_array($form['gender'], ['Male', 'Female', 'Other'], true) ||
        !valid_football_phone($form['phone']) ||
        !in_array($form['category'], ["Men's Football", "Women's Football"], true) ||
        !in_array($form['group_name'], ['A', 'B', 'C', 'D', 'E', 'F'], true) ||
        ($form['match_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $form['match_date'])) ||
        ($form['match_time'] !== '' && !preg_match('/^\d{2}:\d{2}$/', $form['match_time'])) ||
        strlen($form['venue']) > 255 ||
        $form['team_name'] === '' ||
        $form['captain_name'] === '' ||
        !preg_match('/^\d{1,9}$/', $form['captain_sid']) ||
        !valid_football_phone($form['captain_phone'])
    )) {
        $error = 'Please complete all fields with valid student ID and phone numbers.';
    }
    if ($error === '' && $form['emergency_name'] !== '' &&
        !preg_match('/^[\p{L}\p{M}\s.\'-]+$/u', $form['emergency_name'])
    ) {
        $error = 'Emergency contact name contains unsupported characters.';
    }
    if ($error === '' && $form['emergency_phone'] !== '' &&
        !valid_football_phone($form['emergency_phone'])
    ) {
        $error = 'Emergency phone must be an 11-digit Bangladeshi mobile number starting with 01.';
    }
    if ($error === '' && (
        !in_array($form['tshirt_size'], ['', 'S', 'M', 'L', 'XL', 'XXL'], true) ||
        !in_array($form['jersey_size'], ['', 'S', 'M', 'L', 'XL', 'XXL'], true)
    )) {
        $error = 'Choose a valid T-shirt and jersey size.';
    }

    if ($error === '') {
        foreach ($members as $member) {
            if ($member['sid'] !== '' && !preg_match('/^\d{1,9}$/', $member['sid'])) {
                $error = 'Player student IDs must contain up to 11 digits.';
                break;
            }
        }

    }

    if ($error === '') {
        $membersJson = json_encode($members, JSON_UNESCAPED_UNICODE);
        if ($membersJson === false) {
            $error = 'Could not process the team roster.';
        }
    }

    $uploadDir = __DIR__ . '/../uploads/football/';
    $teamImage = null;
    $captainImage = null;
    if ($error === '') {
        $teamImage = student_football_upload('team_image', $uploadDir, $error);
        if ($error === '') {
            $captainImage = student_football_upload('captain_image', $uploadDir, $error);
        }
    }
    $storedTeamImage = $teamImage ?: ($editRecord['team_image'] ?? null);
    $storedCaptainImage = $captainImage ?: ($editRecord['captain_image'] ?? null);

    if ($error !== '') {
        student_football_delete_upload($teamImage);
        student_football_delete_upload($captainImage);
    } else {
            if ($pendingEventRegistration) {
                ensure_pending_sport_registration_schema();
            }
            $pdo = null;
            try {
                $pdo = db();
                $pdo->beginTransaction();
                if ($pendingEventRegistration) {
                    $duplicateStmt = $pdo->prepare("
                        SELECT registration_id
                        FROM pending_sport_registrations
                        WHERE user_id = ? AND sport = 'Football' AND student_id = ?
                          AND category = ? AND status = 'pending'
                        LIMIT 1
                    ");
                    $duplicateStmt->execute([
                        (int)$me['user_id'],
                        $form['student_id'],
                        $form['category']
                    ]);
                    if ($duplicateStmt->fetchColumn()) {
                        throw new RuntimeException('You already have a pending Football registration for this category.');
                    }

                    $registrationData = $form;
                    unset($registrationData['event_id']);
                    $registrationData['members'] = $members;
                    $registrationData['team_image'] = $teamImage;
                    $registrationData['captain_image'] = $captainImage;
                    $registrationJson = json_encode($registrationData, JSON_UNESCAPED_UNICODE);
                    if ($registrationJson === false) {
                        throw new RuntimeException('Could not process your pending Football registration.');
                    }

                    $pendingStmt = $pdo->prepare("
                        INSERT INTO pending_sport_registrations
                            (user_id, sport, player_name, student_id, department, batch, email, phone, category, registration_data)
                        VALUES (?, 'Football', ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $pendingStmt->execute([
                        (int)$me['user_id'],
                        $form['player_name'],
                        $form['student_id'],
                        $form['department'],
                        $form['batch'],
                        $form['email'],
                        $form['phone'],
                        $form['category'],
                        $registrationJson
                    ]);
                } elseif ($editRecord) {
                    $updateStmt = $pdo->prepare("
                        UPDATE football_registrations
                        SET player_name = ?, email = ?, student_id = ?, department = ?,
                            batch = ?, gender = ?, phone = ?, category = ?, group_name = ?,
                            match_date = ?, match_time = ?, venue = ?, team_name = ?, team_image = ?,
                            captain_name = ?, captain_sid = ?, captain_phone = ?, captain_image = ?,
                            members_json = ?, emergency_name = ?, emergency_phone = ?,
                            tshirt_size = ?, jersey_size = ?, experience = ?
                        WHERE id = ? AND user_id = ?
                    ");
                    $updateStmt->execute([
                        $form['player_name'],
                        $form['email'],
                        $form['student_id'],
                        $form['department'],
                        $form['batch'],
                        $form['gender'],
                        $form['phone'],
                        $form['category'],
                        $form['group_name'],
                        $form['match_date'] ?: null,
                        $form['match_time'] ?: null,
                        $form['venue'],
                        $form['team_name'],
                        $storedTeamImage,
                        $form['captain_name'],
                        $form['captain_sid'],
                        $form['captain_phone'],
                        $storedCaptainImage,
                        $membersJson,
                        $form['emergency_name'] ?: null,
                        $form['emergency_phone'] ?: null,
                        $form['tshirt_size'] ?: null,
                        $form['jersey_size'] ?: null,
                        $form['experience'] ?: null,
                        $editId,
                        (int)$me['user_id']
                    ]);
                } else {
                $eventStmt = $pdo->prepare("
                    SELECT e.event_id, e.start_time, e.venue, e.capacity,
                           e.registration_open_at, e.registration_deadline
                    FROM events e
                    WHERE e.event_id = ? AND e.status = 'published'
                    LIMIT 1
                    FOR UPDATE
                ");
                $eventStmt->execute([$eventId]);
                $event = $eventStmt->fetch();

                if (!$event) {
                    throw new RuntimeException('This Football registration is not available.');
                }
                $isFootballEvent = !empty($eventsById[$eventId]['is_football_event']);

                $existingStmt = $pdo->prepare('SELECT id FROM football_registrations WHERE event_id = ? AND user_id = ? LIMIT 1');
                $existingStmt->execute([$eventId, (int)$me['user_id']]);
                if ($existingStmt->fetchColumn()) {
                    throw new RuntimeException('You are already registered for this Football event.');
                }

                $capacity = (int)($event['capacity'] ?? 0);
                if ($isFootballEvent && $capacity > 0) {
                    $capacityStmt = $pdo->prepare("
                        SELECT
                            (SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'confirmed')
                            + (SELECT COUNT(*) FROM football_registrations WHERE event_id = ?)
                    ");
                    $capacityStmt->execute([$eventId, $eventId]);
                    if ((int)$capacityStmt->fetchColumn() >= $capacity) {
                        throw new RuntimeException('This Football event is fully booked.');
                    }
                }

                $insertStmt = $pdo->prepare("
                    INSERT INTO football_registrations (
                        event_id, user_id, player_name, email, student_id, department,
                        batch, gender, phone, category, group_name, match_date, match_time,
                        venue, team_name, team_image, captain_name, captain_sid,
                        captain_phone, captain_image, members_json, emergency_name,
                        emergency_phone, tshirt_size, jersey_size, experience
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $insertStmt->execute([
                    $eventId,
                    (int)$me['user_id'],
                    $form['player_name'],
                    $form['email'],
                    $form['student_id'],
                    $form['department'],
                    $form['batch'],
                    $form['gender'],
                    $form['phone'],
                    $form['category'],
                    $form['group_name'],
                    $form['match_date'] ?: null,
                    $form['match_time'] ?: null,
                    $form['venue'],
                    $form['team_name'],
                    $storedTeamImage,
                    $form['captain_name'],
                    $form['captain_sid'],
                    $form['captain_phone'],
                    $storedCaptainImage,
                    $membersJson,
                    $form['emergency_name'] ?: null,
                    $form['emergency_phone'] ?: null,
                    $form['tshirt_size'] ?: null,
                    $form['jersey_size'] ?: null,
                    $form['experience'] ?: null
                ]);
                }
                $pdo->commit();
                if ($editRecord) {
                    if ($teamImage) {
                        student_football_delete_upload($editRecord['team_image'] ?? null);
                    }
                    if ($captainImage) {
                        student_football_delete_upload($editRecord['captain_image'] ?? null);
                    }
                    flash('ok', 'Football registration updated successfully.');
                    redirect('student_registered_events.php');
                }
                flash('ok', $pendingEventRegistration
                    ? 'Football registration submitted. It is pending Admin review until a matching event is published.'
                    : 'Football registration completed successfully.');
                redirect('dashboard.php');
            } catch (RuntimeException $ex) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                student_football_delete_upload($teamImage);
                student_football_delete_upload($captainImage);
                $error = $ex->getMessage();
            } catch (PDOException $ex) {
                if ($pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
                student_football_delete_upload($teamImage);
                student_football_delete_upload($captainImage);
                $error = (string)($ex->errorInfo[1] ?? '') === '1062'
                    ? 'You are already registered for this Football event.'
                    : 'Could not save your Football registration. Please try again.';
            }
        }
    }
$activeFootballEvent = $eventsById[(int)$form['event_id']] ?? null;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Student Football Registration</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        
:root {
    --ulab-blue: #0071BA;
    --ulab-yellow: #FFC00E;
    --ulab-light-blue: #32A1DA;
    --ulab-white: #FFFFFF;

    --ulab-dark-blue: #004B7A;
    --ulab-light-bg: #F4F8FB;
    --ulab-text: #243746;
    --ulab-border: #DCE8F0;

    --success: #16A34A;
    --danger: #DC2626;
    --warning: #F59E0B;
}

/* =========================================
   RESET
========================================= */

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

/* =========================================
   BODY & CONTAINER
========================================= */

body {
    background-color: var(--ulab-light-bg);
    color: var(--ulab-text);
    font-family: Arial, sans-serif;
    margin: 0;
    padding: 30px 2.5%;
}

.container {
    width: 100%;
    max-width: 1500px;
    margin: 0 auto;
}

/* =========================================
   HEADER
========================================= */

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 25px;
    flex-wrap: wrap;
    background: var(--ulab-blue);
    padding: 20px 25px;
    border-radius: 10px;
}

h1 {
    color: var(--ulab-white);
    font-size: 23px;
    display: flex;
    align-items: center;
    gap: 12px;
}

h1 .ico {
    background: var(--ulab-yellow);
    color: var(--ulab-dark-blue);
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
    color: var(--ulab-white);
    text-decoration: none;
    font-weight: 600;
}

.header a:hover {
    color: var(--ulab-yellow);
}

/* =========================================
   CARDS
========================================= */

.card {
    width: 100%;
    background-color: var(--ulab-white);
    border: 1px solid var(--ulab-border);
    border-radius: 13px;
    padding: 27px;
    margin-bottom: 27px;
    box-shadow: 0 3px 12px rgba(0, 71, 122, 0.07);
    overflow: hidden;
}

.card h2 {
    color: var(--ulab-blue);
    font-size: 23px;
    padding-bottom: 12px;
    border-bottom: none;
    line-height: 1.4;
}

/* =========================================
   SECTION TITLES
========================================= */

.section-title {
    font-size: 17px;
    font-weight: 700;
    color: var(--ulab-blue);
    margin: 25px 0 18px;
    border-bottom: 2px solid var(--ulab-yellow);
    padding-bottom: 11px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
}

.member-badge {
    background: var(--ulab-yellow);
    color: var(--ulab-dark-blue);
    padding: 6px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

/* =========================================
   FORM GRID
========================================= */

.grid-2 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 15px 17px;
    width: 100%;
}

.grid-5 {
    display: grid;
    grid-template-columns:
        34px
        minmax(130px, 1.5fr)
        minmax(90px, 1fr)
        minmax(100px, 1fr)
        minmax(110px, 1fr)
        minmax(75px, 0.7fr)
        34px;
    gap: 9px;
    align-items: center;
    width: 100%;
}

.form-group {
    width: 100%;
    min-width: 0;
    margin-bottom: 15px;
}

label {
    display: block;
    font-size: 14px;
    color: var(--ulab-text);
    margin-bottom: 8px;
    font-weight: 600;
}

.req {
    color: var(--danger);
}

.hint {
    font-size: 11px;
    color: #718096;
    font-weight: normal;
}

/* =========================================
   INPUT FIELDS
========================================= */

input,
select,
textarea {
    display: block;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    padding: 12px 14px;
    height: 44px;
    border-radius: 7px;
    border: 1px solid var(--ulab-border);
    background: var(--ulab-white);
    color: var(--ulab-text);
    font-size: 14px;
    font-family: Arial, sans-serif;
    outline: none;
    transition: 0.2s;
}

input:focus,
select:focus,
textarea:focus {
    border-color: var(--ulab-blue);
    box-shadow: 0 0 0 3px rgba(0, 113, 186, 0.10);
}

input::placeholder,
textarea::placeholder {
    color: #94A3B8;
}

input[type="file"] {
    height: auto;
    padding: 9px;
    background: var(--ulab-light-bg);
    cursor: pointer;
}

input[type="checkbox"] {
    width: auto;
    height: auto;
    accent-color: var(--ulab-blue);
}

input[type="datetime-local"],
input[type="date"],
input[type="time"] {
    cursor: pointer;
}

textarea {
    height: auto;
    min-height: 90px;
    resize: vertical;
    line-height: 1.5;
}

/* =========================================
   BUTTONS
========================================= */

button,
.btn {
    background-color: var(--ulab-blue);
    color: var(--ulab-white);
    border: 2px solid var(--ulab-yellow);
    padding: 11px 20px;
    border-radius: 7px;
    cursor: pointer;
    transition: 0.25s;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    display: inline-block;
    text-align: center;
}

button:hover,
.btn:hover {
    background-color: var(--ulab-dark-blue);
    color: var(--ulab-white);
}

.btn-success {
    background: var(--success);
    border-color: var(--success);
    color: var(--ulab-white);
}

.btn-success:hover {
    background: #15803D;
}

.btn-danger {
    background: var(--danger);
    border-color: var(--danger);
    color: var(--ulab-white);
    padding: 7px 12px;
    font-size: 12px;
}

.btn-danger:hover {
    background: #991B1B;
}

.btn-edit {
    background: var(--ulab-light-blue);
    border-color: var(--ulab-light-blue);
    color: var(--ulab-white);
    padding: 7px 12px;
    font-size: 12px;
}

.btn-add {
    background: var(--ulab-blue);
    margin-bottom: 12px;
    padding: 9px 14px;
}

.btn-cancel {
    background: #64748B;
    border-color: #64748B;
    color: white;
    margin-top: 10px;
    width: 100%;
}

/* =========================================
   ALERTS
========================================= */

.alert {
    padding: 13px 16px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-weight: 600;
}

.alert-success {
    background: #DCFCE7;
    border-left: 4px solid var(--success);
    color: #166534;
}

.alert-danger {
    background: #FEE2E2;
    border-left: 4px solid var(--danger);
    color: #991B1B;
}

/* =========================================
   TEAM MEMBERS
========================================= */

.member-row {
    width: 100%;
    background: #F4F8FB;
    padding: 13px;
    border-radius: 8px;
    border: 1px dashed var(--ulab-blue);
    margin-bottom: 12px;
}

.row-num {
    width: 28px;
    height: 28px;
    border-radius: 6px;
    background: var(--ulab-yellow);
    color: var(--ulab-dark-blue);
    font-size: 12px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
}

.remove-btn {
    width: 30px;
    height: 30px;
    padding: 0;
    background: var(--danger);
    border: none;
    color: white;
    border-radius: 6px;
}

/* =========================================
   IMAGE PREVIEW
========================================= */

.img-preview {
    width: 80px;
    height: 80px;
    object-fit: cover;
    border-radius: 8px;
    border: 2px solid var(--ulab-blue);
}

.img-preview-logo {
    width: 80px;
    height: 80px;
    object-fit: cover;
    border-radius: 50%;
    border: 2px solid var(--ulab-yellow);
}

.remove-label {
    font-size: 12px;
    color: var(--danger);
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-top: 7px;
    cursor: pointer;
}

.remove-label input {
    width: auto;
}

/* =========================================
   REGISTRATION TABLE
========================================= */

.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
    min-width: 750px;
}

th,
td {
    padding: 13px;
    text-align: left;
    border-bottom: 1px solid var(--ulab-border);
    font-size: 13px;
    vertical-align: top;
}

th {
    background: var(--ulab-blue);
    color: var(--ulab-white);
    font-weight: 600;
}

tbody tr:hover {
    background: #F4F8FB;
}

.team-cell {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 8px;
}

.img-thumb-logo {
    width: 44px;
    height: 44px;
    object-fit: cover;
    border-radius: 50%;
    border: 2px solid var(--ulab-blue);
    flex-shrink: 0;
}

.img-thumb {
    width: 44px;
    height: 44px;
    object-fit: cover;
    border-radius: 8px;
    border: 2px solid var(--ulab-yellow);
    flex-shrink: 0;
}

.img-ph-logo,
.img-ph {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: var(--ulab-light-bg);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.img-ph {
    border-radius: 8px;
}

.group-badge {
    background: var(--ulab-yellow);
    color: var(--ulab-dark-blue);
    font-weight: 700;
    padding: 5px 10px;
    border-radius: 6px;
    font-size: 12px;
}

.cat-badge {
    background: #E0F2FE;
    color: var(--ulab-dark-blue);
    padding: 5px 10px;
    border-radius: 6px;
    font-size: 12px;
}

.members-pill {
    display: inline-block;
    background: #E0F2FE;
    color: var(--ulab-blue);
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
}

.members-pill:hover {
    background: var(--ulab-blue);
    color: white;
}

.member-list {
    display: none;
    margin-top: 8px;
    padding: 10px;
    background: var(--ulab-light-bg);
    border-radius: 6px;
    border: 1px solid var(--ulab-border);
    font-size: 12px;
}

.member-list div {
    padding: 5px 0;
    border-bottom: 1px solid var(--ulab-border);
}

.member-list div:last-child {
    border-bottom: none;
}

/* =========================================
   TABLET RESPONSIVE
========================================= */

@media (max-width: 992px) {

    body {
        padding: 20px 2%;
    }

    .container {
        max-width: 100%;
    }

    .card {
        padding: 22px;
    }

    .grid-5 {
        grid-template-columns: 30px repeat(3, minmax(0, 1fr));
    }

    .grid-5 .row-num {
        grid-row: span 2;
    }

    .grid-5 .remove-btn {
        justify-self: end;
    }
}

/* =========================================
   MOBILE RESPONSIVE
========================================= */

@media (max-width: 768px) {

    body {
        padding: 15px 10px;
    }

    .header {
        flex-direction: column;
        align-items: flex-start;
        padding: 17px;
    }

    h1 {
        font-size: 19px;
    }

    .card {
        padding: 17px;
        border-radius: 10px;
    }

    .card h2 {
        font-size: 19px;
    }

    .grid-2 {
        grid-template-columns: minmax(0, 1fr);
        gap: 5px;
    }

    /* Full width fields on mobile */
    .grid-2 > .form-group[style*="grid-column"] {
        grid-column: 1 / -1 !important;
    }

    .grid-5 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .grid-5 .row-num {
        display: none;
    }

    .grid-5 .remove-btn {
        justify-self: start;
    }

    .section-title {
        font-size: 14px;
    }

    input,
    select {
        height: 44px;
    }

    .table-wrapper {
        margin-top: 10px;
    }
}

/* =========================================
   SMALL MOBILE
========================================= */

@media (max-width: 480px) {

    body {
        padding: 10px 8px;
    }

    .header {
        padding: 14px;
    }

    .header h1 {
        font-size: 16px;
    }

    .card {
        padding: 14px;
        margin-bottom: 17px;
    }

    .card h2 {
        font-size: 17px;
    }

    .grid-2 {
        grid-template-columns: 1fr;
    }

    .grid-5 {
        grid-template-columns: 1fr;
        gap: 9px;
    }

    .grid-5 .row-num {
        display: none;
    }

    .section-title {
        font-size: 13px;
        margin: 20px 0 14px;
    }

    .member-row {
        padding: 10px;
    }

    .team-cell {
        flex-wrap: wrap;
    }

    .btn {
        padding: 9px 12px;
        font-size: 12px;
    }

    .alert {
        font-size: 13px;
    }
}

/* =========================================
   SELECTION
========================================= */

::selection {
    background-color: var(--ulab-yellow);
    color: var(--ulab-dark-blue);
}

/* Match the student form markup to the Football registration layout. */
body {
    padding: 30px 2.5%;
}

.container {
    width: 100%;
    max-width: 1500px;
}

.header {
    margin-bottom: 16px;
    padding: 13px 18px;
    border-radius: 7px;
}

.header h1 {
    display: block;
    font-size: 20px;
}

.card {
    padding: 20px;
    margin-bottom: 16px;
    border-radius: 7px;
}

.card h2 {
    margin-bottom: 14px;
    padding: 0 0 10px;
    font-size: 20px;
}

.grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.full {
    grid-column: 1 / -1;
}

.section-title {
    display: block;
    margin: 14px 0 3px;
    padding-bottom: 6px;
    font-size: 15px;
}

.member-count {
    float: right;
}

label {
    margin-bottom: 5px;
    font-size: 13px;
}

input,
select,
textarea {
    min-height: 36px;
    height: auto;
    padding: 8px 10px;
    border-radius: 4px;
    font-size: 14px;
}

textarea {
    min-height: 80px;
}

.roster-row {
    display: grid;
    grid-template-columns: 1.4fr 1fr 1fr 1fr .8fr auto;
    gap: 8px;
    align-items: center;
    margin-bottom: 8px;
    padding: 9px;
    border: 1px solid var(--ulab-border);
    border-radius: 4px;
    background: var(--ulab-light-bg);
}

.remove-button {
    width: auto;
    height: auto;
    padding: 7px 10px;
}

.image-preview {
    display: none;
    width: 76px;
    height: 76px;
    margin-top: 8px;
    object-fit: cover;
    border-radius: 4px;
}

.secondary-button {
    margin-bottom: 10px;
}

/* Submit Button */
.submit-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: #2864E8;
    color: #FFFFFF;
    border: 1px solid #2864E8;
    padding: 12px 20px;
    min-height: 44px;
    border-radius: 7px;
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    text-decoration: none;
}

.submit-button:hover {
    background-color: #1D4ED8;
    border-color: #1D4ED8;
}

/* Back Button */
.back-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: #E2E8F0;
    color: #334155;
    border: 1px solid #E2E8F0;
    padding: 11px 20px;
    min-height: 44px;
    border-radius: 7px;
    font-size: 14px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}

.back-button:hover {
    background-color: #CBD5E1;
    color: #1E293B;
}

/* Button Alignment */
.actions {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 10px;
    margin-top: 12px;
}

.error {
    margin-bottom: 16px;
    padding: 12px;
    border: 1px solid #e6a3a3;
    border-radius: 4px;
    background: #fff0f0;
    color: #8d2020;
}

.help {
    margin: -8px 0 16px;
    color: #60798f;
    font-size: 14px;
}



@media (max-width: 760px) {
    .roster-row {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 600px) {
    body {
        padding: 15px 10px;
    }

    .grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .full {
        grid-column: auto;
    }

    .header {
        align-items: flex-start;
        flex-direction: column;
    }
}

.registration-countdown {
    margin-bottom: 16px;
    padding: 12px 14px;
    border: 1px solid #bfdbfe;
    border-radius: 7px;
    background: #eff6ff;
    color: #1e40af;
    font-weight: 700;
}

.registration-countdown.expired {
    border-color: #fecaca;
    background: #fef2f2;
    color: #b91c1c;
}

.expired-submit {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 12px 20px;
    min-height: 44px;
    border: 1px solid #b91c1c;
    border-radius: 7px;
    background: #b91c1c;
    color: #fff;
    font-size: 14px;
    font-weight: 700;
}

.submit-button[hidden],
.expired-submit[hidden] {
    display: none;
}


</style>
</head>
<body>
<main class="container">
    <header class="header">
        <h1><span class="ico">⚽</span><?= $editRecord ? 'Update Football Registration' : 'Student Panel: Football Registration' ?></h1>
        <a href="<?= $editRecord ? 'student_registered_events.php' : 'dashboard.php' ?>">&larr; <?= $editRecord ? 'Back to Your Registered Events' : 'Back to Dashboard' ?></a>
    </header>

    <section class="card">
        <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
            <form method="post" enctype="multipart/form-data" autocomplete="off" target="_top">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="register">
                <?php if ($editRecord): ?>
                    <input type="hidden" name="edit_id" value="<?= $editId ?>">
                <?php endif; ?>
                <?php if ($editRecord || count($events) <= 1): ?>
                    <input type="hidden" name="event_id" value="<?= (int)$form['event_id'] ?>">
                <?php endif; ?>
                <div class="grid">
                    <?php if (!$editRecord && count($events) > 1): ?>
                        <div class="full">
                            <label for="event_id">Football Event</label>
                            <select id="event_id" name="event_id" required>
                                <?php foreach ($events as $footballEvent): ?>
                                    <option value="<?= (int)$footballEvent['event_id'] ?>" <?= (int)$form['event_id'] === (int)$footballEvent['event_id'] ? 'selected' : '' ?>>
                                        <?= e($footballEvent['title'] ?: 'Football Registration') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                    <div class="section-title full">01 — Representative Info</div>
                    <div><label for="player_name">Full Name</label><input id="player_name" name="player_name" required minlength="2" value="<?= e($form['player_name']) ?>"></div>
                    <div><label for="email">Email</label><input id="email" type="email" name="email" required value="<?= e($form['email']) ?>"></div>
                    <div><label for="student_id">Student ID (up to 9 digits)</label><input id="student_id" name="student_id" inputmode="numeric" pattern="[0-9]{1,9}" maxlength="9" required value="<?= e($form['student_id']) ?>"></div>
                    <div><label for="department">Department</label><input id="department" name="department" required value="<?= e($form['department']) ?>"></div>
                    <div><label for="batch">Batch</label><input id="batch" name="batch" inputmode="numeric" pattern="[0-9]{1,3}" maxlength="3" required value="<?= e($form['batch']) ?>"></div>
                    <div>
                        <label for="gender">Gender</label>
                        <select id="gender" name="gender" required>
                            <option value="">Select</option>
                            <?php foreach (['Male', 'Female', 'Other'] as $gender): ?>
                                <option value="<?= e($gender) ?>" <?= $form['gender'] === $gender ? 'selected' : '' ?>><?= e($gender) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div><label for="phone">Phone Number</label><input id="phone" type="tel" name="phone" inputmode="numeric" pattern="01[3-9][0-9]{8}" minlength="11" maxlength="11" placeholder="01XXXXXXXXX" required value="<?= e($form['phone']) ?>"></div>
                    <div class="section-title full">02 — Category, Schedule &amp; Venue</div>
                    <div>
                        <label for="category">Category</label>
                        <select id="category" name="category" required>
                            <option value="">Select</option>
                            <?php foreach (["Men's Football", "Women's Football"] as $category): ?>
                                <option value="<?= e($category) ?>" <?= $form['category'] === $category ? 'selected' : '' ?>><?= e($category) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="group_name">Group</label>
                        <select id="group_name" name="group_name" required>
                            <option value="">Select</option>
                            <?php foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $group): ?>
                                <option value="<?= e($group) ?>" <?= $form['group_name'] === $group ? 'selected' : '' ?>>Group <?= e($group) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div><label for="match_date">Match Date</label><input id="match_date" type="date" name="match_date" value="<?= e($form['match_date']) ?>"></div>
                    <div><label for="match_time">Match Time</label><input id="match_time" type="time" name="match_time" value="<?= e($form['match_time']) ?>"></div>
                    <div class="full"><label for="venue">Venue</label><input id="venue" name="venue" maxlength="255" placeholder="Ground / Stadium" value="<?= e($form['venue']) ?>"></div>
                    <div class="section-title full">03 — Team &amp; Captain</div>
                    <div><label for="team_name">Team Name</label><input id="team_name" name="team_name" required value="<?= e($form['team_name']) ?>"></div>
                    <div><label for="captain_name">Captain Name</label><input id="captain_name" name="captain_name" required value="<?= e($form['captain_name']) ?>"></div>
                    <div><label for="captain_sid">Captain Student ID (up to 9 digits)</label><input id="captain_sid" name="captain_sid" inputmode="numeric" pattern="[0-9]{1,9}" maxlength="9" required value="<?= e($form['captain_sid']) ?>"></div>
                    <div><label for="captain_phone">Captain Phone</label><input id="captain_phone" type="tel" name="captain_phone" inputmode="numeric" pattern="01[3-9][0-9]{8}" minlength="11" maxlength="11" placeholder="01XXXXXXXXX" required value="<?= e($form['captain_phone']) ?>"></div>
                    <div>
                        <label for="team_image">Team Logo (JPG/PNG/WEBP, max 2MB)</label>
                        <input id="team_image" type="file" name="team_image" accept="image/jpeg,image/png,image/webp" onchange="previewFootballImage(this, 'teamPreview')">
                        <img id="teamPreview" class="image-preview" alt="Team logo preview"<?= !empty($editRecord['team_image']) ? ' src="../' . e($editRecord['team_image']) . '" style="display:block"' : '' ?>>
                    </div>
                    <div>
                        <label for="captain_image">Captain Photo (optional, max 2MB)</label>
                        <input id="captain_image" type="file" name="captain_image" accept="image/jpeg,image/png,image/webp" onchange="previewFootballImage(this, 'captainPreview')">
                        <img id="captainPreview" class="image-preview" alt="Captain photo preview"<?= !empty($editRecord['captain_image']) ? ' src="../' . e($editRecord['captain_image']) . '" style="display:block"' : '' ?>>
                    </div>
                    <div class="section-title full">
                        04 — Team Roster <span class="member-count">Players: <span id="memberCount"><?= count($members) ?></span></span>
                    </div>
                    <div class="full">
                        <button class="secondary-button" type="button" onclick="addFootballMember()">+ Add Player</button>
                        <datalist id="footballRoles">
                            <option value="Goalkeeper"><option value="Defender"><option value="Midfielder"><option value="Forward">
                        </datalist>
                        <div id="membersContainer">
                            <?php foreach ($members as $member): ?>
                                <div class="roster-row">
                                    <input name="member_name[]" placeholder="Name" value="<?= e($member['name']) ?>">
                                    <input name="member_sid[]" placeholder="Student ID" inputmode="numeric" pattern="[0-9]{1,9}" maxlength="9" value="<?= e($member['sid']) ?>">
                                    <input name="member_dept[]" placeholder="Department" value="<?= e($member['dept']) ?>">
                                    <input name="member_role[]" list="footballRoles" placeholder="Position" value="<?= e($member['role']) ?>">
                                    <input name="member_jersey[]" placeholder="Jersey #" maxlength="4" value="<?= e($member['jersey']) ?>">
                                    <button class="remove-button" type="button" onclick="removeFootballMember(this)" aria-label="Remove player">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="section-title full">05 — Optional Information</div>
                    <div><label for="emergency_name">Emergency Contact Person</label><input id="emergency_name" name="emergency_name" value="<?= e($form['emergency_name']) ?>"></div>
                    <div><label for="emergency_phone">Emergency Phone</label><input id="emergency_phone" type="tel" name="emergency_phone" inputmode="numeric" pattern="01[3-9][0-9]{8}" minlength="11" maxlength="11" placeholder="01XXXXXXXXX" value="<?= e($form['emergency_phone']) ?>"></div>
                    <div>
                        <label for="tshirt_size">T-Shirt Size</label>
                        <select id="tshirt_size" name="tshirt_size">
                            <option value="">Select</option>
                            <?php foreach (['S', 'M', 'L', 'XL', 'XXL'] as $size): ?>
                                <option value="<?= e($size) ?>" <?= $form['tshirt_size'] === $size ? 'selected' : '' ?>><?= e($size) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="jersey_size">Jersey Size</label>
                        <select id="jersey_size" name="jersey_size">
                            <option value="">Select</option>
                            <?php foreach (['S', 'M', 'L', 'XL', 'XXL'] as $size): ?>
                                <option value="<?= e($size) ?>" <?= $form['jersey_size'] === $size ? 'selected' : '' ?>><?= e($size) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="full"><label for="experience">Playing Experience</label><textarea id="experience" name="experience" rows="3"><?= e($form['experience']) ?></textarea></div>
                    <div class="full">
                        <div class="actions">
                            <button class="submit-button" type="submit"><?= $editRecord ? 'Update Registration' : 'Submit Registration' ?></button>
                            <a class="back-button" href="<?= $editRecord ? 'student_registered_events.php' : 'dashboard.php' ?>">Back</a>
                        </div>
                    </div>
                </div>
            </form>
    </section>
</main>
<script>
const footballWindows = <?= json_encode($footballWindows, JSON_FORCE_OBJECT) ?>;
const footballCountdown = document.getElementById('registrationCountdown');
const footballSubmit = document.querySelector('.submit-button');
const footballTimeOver = document.getElementById('footballTimeOver');
const footballEventSelect = document.getElementById('event_id');

function formatFootballRemaining(remaining) {
    const days = Math.floor(remaining / 86400);
    const hours = Math.floor((remaining % 86400) / 3600);
    const minutes = Math.floor((remaining % 3600) / 60);
    const seconds = remaining % 60;
    return `${days}d ${hours}h ${minutes}m ${seconds}s`;
}

function updateFootballCountdown() {
    if (!footballCountdown) return;
    const eventId = footballEventSelect ? footballEventSelect.value : document.querySelector('[name="event_id"]').value;
    const registrationWindow = footballWindows[eventId];
    footballCountdown.replaceChildren();

    if (!registrationWindow || !registrationWindow.opensAt || !registrationWindow.closesAt) {
        footballCountdown.textContent = 'Registration is available.';
        footballCountdown.classList.remove('waiting', 'expired');
        if (footballSubmit) footballSubmit.hidden = false;
        if (footballTimeOver) footballTimeOver.hidden = true;
        return;
    }

    const now = Math.floor(Date.now() / 1000);
    const opensAt = Number(registrationWindow.opensAt);
    const closesAt = Number(registrationWindow.closesAt);
    if (now < opensAt) {
        footballCountdown.textContent = `Registration opens in ${formatFootballRemaining(opensAt - now)}`;
        footballCountdown.classList.add('waiting');
        footballCountdown.classList.remove('expired');
        if (footballSubmit) footballSubmit.hidden = true;
        if (footballTimeOver) {
            footballTimeOver.textContent = 'NOT OPEN YET';
            footballTimeOver.hidden = false;
        }
        return;
    }

    if (now >= closesAt) {
        footballCountdown.textContent = 'Registration has closed.';
        footballCountdown.classList.remove('waiting');
        footballCountdown.classList.add('expired');
        if (footballSubmit) footballSubmit.hidden = true;
        if (footballTimeOver) {
            footballTimeOver.textContent = 'Registration has closed.';
            footballTimeOver.hidden = false;
        }
        return;
    }

    footballCountdown.classList.remove('waiting', 'expired');
    if (footballSubmit) footballSubmit.hidden = false;
    if (footballTimeOver) footballTimeOver.hidden = true;
    footballCountdown.textContent = `Registration closes in ${formatFootballRemaining(closesAt - now)}`;
}

if (footballEventSelect) footballEventSelect.addEventListener('change', updateFootballCountdown);
updateFootballCountdown();
window.setInterval(updateFootballCountdown, 1000);

function updateFootballMemberCount() {
    const rows = document.querySelectorAll('#membersContainer .roster-row');
    document.getElementById('memberCount').textContent = rows.length;
}

function addFootballMember() {
    const row = document.createElement('div');
    row.className = 'roster-row';
    row.innerHTML = '<input name="member_name[]" placeholder="Name">'
        + '<input name="member_sid[]" placeholder="Student ID" inputmode="numeric" pattern="[0-9]{1,9}" maxlength="9">'
        + '<input name="member_dept[]" placeholder="Department">'
        + '<input name="member_role[]" list="footballRoles" placeholder="Position">'
        + '<input name="member_jersey[]" placeholder="Jersey #" maxlength="4">'
        + '<button class="remove-button" type="button" onclick="removeFootballMember(this)" aria-label="Remove player">&times;</button>';
    document.getElementById('membersContainer').appendChild(row);
    updateFootballMemberCount();
}

function removeFootballMember(button) {
    button.closest('.roster-row').remove();
    updateFootballMemberCount();
}

function previewFootballImage(input, previewId) {
    const preview = document.getElementById(previewId);
    const file = input.files && input.files[0];
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 2 * 1024 * 1024) {
        alert('Choose a JPG, PNG or WEBP image under 2MB.');
        input.value = '';
        preview.removeAttribute('src');
        preview.style.display = 'none';
        return;
    }
    preview.src = URL.createObjectURL(file);
    preview.style.display = 'block';
}

updateFootballMemberCount();
</script>
</body>
</html>
