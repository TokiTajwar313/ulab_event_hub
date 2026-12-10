<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin' || ($me['user_id'] ?? -1) === 0 || isset($_SESSION['is_permanent_admin']));
if ($isAdmin) {
    flash('err', 'Students only. Use the Admin sport panel.');
    redirect('dashboard.php');
}

if (!isset($sportConfig) || !is_array($sportConfig)) {
    flash('err', 'Invalid sport registration form.');
    redirect('dashboard.php');
}

$sport = $sportConfig['name'];
$table = $sportConfig['table'];
if (isset($_GET['pending_id']) || isset($_POST['pending_id'])) {
    flash('err', 'Registration updates are not available.');
    redirect('student_registered_events.php');
}
$eventId = (int)($_GET['event_id'] ?? ($_POST['event_id'] ?? 0));
$error = '';
$uploadedStudentImages = [];

function valid_student_phone(string $phone): bool
{
    return (bool)preg_match('/^(?:01\d{9}|\+8801\d{9}|8801\d{9})$/', $phone);
}

$form = array_merge([
    'player_name' => $me['full_name'] ?? '',
    'email' => $me['email'] ?? '',
    'student_id' => $me['student_id'] ?? '',
    'phone' => $me['phone'] ?? ''
], $_POST);

$events = [];

// Prefer the exact event selected from the Dashboard/Event page.
if ($eventId > 0) {
    $exactStmt = db()->prepare("
        SELECT e.event_id, e.title, e.start_time, e.status,
               e.registration_open_at, e.registration_deadline,
               c.name AS category_name, v.name AS venue
        FROM events e
        LEFT JOIN categories c ON c.category_id = e.category_id
        LEFT JOIN venues v ON v.venue_id = e.venue_id
        WHERE e.event_id = ?
        LIMIT 1
    ");
    $exactStmt->execute([$eventId]);
    $exactEvent = $exactStmt->fetch();
    if ($exactEvent && ($exactEvent['status'] ?? '') === 'published' && event_matches_sport($exactEvent, $sport)) {
        $events = [$exactEvent];
    }
}

// Find published events by normalized category or title if no valid event was selected.
if (!$events) {
    $sportQuery = db()->prepare("
        SELECT e.event_id, e.title, e.start_time, e.status,
               e.registration_open_at, e.registration_deadline,
               c.name AS category_name, v.name AS venue
        FROM events e
        LEFT JOIN categories c ON c.category_id = e.category_id
        LEFT JOIN venues v ON v.venue_id = e.venue_id
        WHERE e.status = 'published'
        ORDER BY e.start_time ASC
    ");
    $sportQuery->execute();
    $events = array_values(array_filter(
        $sportQuery->fetchAll(),
        static function (array $event) use ($sport): bool {
            return event_matches_sport($event, $sport);
        }
    ));
}

$pendingIdValue = $_POST['pending_id'] ?? $_GET['pending_id'] ?? 0;
$pendingId = is_scalar($pendingIdValue) ? (int)$pendingIdValue : 0;
$pendingRecord = null;
$pendingData = [];
if ($pendingId > 0) {
    ensure_pending_sport_registration_schema();
    $pendingStmt = db()->prepare("
        SELECT *
        FROM pending_sport_registrations
        WHERE registration_id = ? AND user_id = ? AND sport = ? AND status = 'pending'
        LIMIT 1
    ");
    $pendingStmt->execute([$pendingId, (int)$me['user_id'], $sport]);
    $pendingRecord = $pendingStmt->fetch() ?: null;
    if (!$pendingRecord) {
        flash('err', 'Pending registration not found.');
        redirect('student_registered_events.php');
    }
    $decodedPendingData = json_decode((string)$pendingRecord['registration_data'], true);
    $pendingData = is_array($decodedPendingData) ? $decodedPendingData : [];
    $form = array_merge($form, $pendingData, $_POST);
    $eventId = 0;
    $form['event_id'] = 0;
}
$pendingMemberRows = [];
$memberNameValues = is_array($form['member_name'] ?? null) ? $form['member_name'] : [];
foreach ($memberNameValues as $index => $memberName) {
    $memberValue = static function (string $key) use ($form, $index): string {
        $values = $form[$key] ?? [];
        $value = is_array($values) ? ($values[$index] ?? '') : '';
        return is_scalar($value) ? (string)$value : '';
    };
    if (is_scalar($memberName) && ((string)$memberName !== '' || $memberValue('member_sid') !== ''
        || $memberValue('member_dept') !== '' || $memberValue('member_role') !== ''
        || $memberValue('member_jersey') !== '')) {
        $pendingMemberRows[] = [
            'name' => (string)$memberName,
            'sid' => $memberValue('member_sid'),
            'dept' => $memberValue('member_dept'),
            'role' => $memberValue('member_role'),
            'jersey' => $memberValue('member_jersey')
        ];
    }
}

function student_sport_upload(string $field, string $sportName, ?string &$error): ?string
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
        $error = 'Image upload failed or exceeds 2MB.';
        return null;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        $error = 'Images must be JPG, PNG or WEBP.';
        return null;
    }
    $folder = strtolower(str_replace(' ', '-', $sportName));
    $dir = __DIR__ . '/../uploads/' . $folder . '/';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        $error = 'Could not create upload directory.';
        return null;
    }
    $relative = 'uploads/' . $folder . '/' . bin2hex(random_bytes(10)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $relative)) {
        $error = 'Could not save uploaded image.';
        return null;
    }
    return $relative;
}

function student_sport_cleanup_uploads(array $paths): void
{
    foreach ($paths as $path) {
        $fullPath = __DIR__ . '/../' . $path;
        if (is_file($fullPath) && !unlink($fullPath)) {
            error_log('Could not remove failed student sport registration upload: ' . $path);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $events
    && !in_array($eventId, array_map('intval', array_column($events, 'event_id')), true)) {
    $eventId = (int)$events[0]['event_id'];
}

$pendingEventRegistration = (bool)$pendingRecord || !$events;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $eventId = (int)($_POST['event_id'] ?? 0);
    $playerName = trim((string)($_POST['player_name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $studentId = trim((string)($_POST['student_id'] ?? ''));
    $department = trim((string)($_POST['department'] ?? ''));
    $batch = trim((string)($_POST['batch'] ?? ''));
    $gender = trim((string)($_POST['gender'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));

    if ($pendingEventRegistration) {
        $eventId = 0;
    } elseif ($eventId < 1) {
        $error = 'Please select a published ' . $sport . ' event.';
    } else {
        $windowCheck = db()->prepare("
            SELECT e.event_id, e.status, e.registration_open_at, e.registration_deadline,
                   c.name AS category_name, e.title
            FROM events e
            LEFT JOIN categories c ON c.category_id = e.category_id
            WHERE e.event_id = ?
        ");
        $windowCheck->execute([$eventId]);
        $selectedEvent = $windowCheck->fetch();
        $availableEventIds = array_map('intval', array_column($events, 'event_id'));
        if (!$selectedEvent || !in_array($eventId, $availableEventIds, true)) {
            $error = 'The selected event is not available.';
        } elseif (($selectedEvent['status'] ?? '') !== 'published') {
            $error = 'This event is not open for registration.';
        } else {
            $windowStatus = event_registration_status($selectedEvent);
            if ($windowStatus !== 'open' && $windowStatus !== 'not_set') {
                $error = $windowStatus === 'upcoming'
                    ? 'Registration for this event has not opened yet.'
                    : 'The registration window for this event has closed.';
            }
        }
    }

    if ($error === '' && ($playerName === '' || $email === '' || $studentId === '' || $department === '' || $batch === '' || $phone === '')) {
        $error = 'Please fill all required fields.';
    } elseif ($error === '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address.';
    } elseif ($error === '' && !preg_match('/^\d{1,9}$/', $studentId)) {
        $error = 'Student IDs must be up to 9 digits.';
    } elseif ($error === '' && !preg_match('/^\d{1,3}$/', $batch)) {
        $error = 'Batch must be up to 3 digits.';
    } elseif ($error === '' && !valid_student_phone($phone)) {
        $error = 'Phone number must be 01XXXXXXXXX or +880XXXXXXXXXX.';
    } elseif ($error === '') {
        try {
            if ($pendingEventRegistration) {
                $teamName = trim((string)($_POST['team_name'] ?? ''));
                $category = trim((string)($_POST['category'] ?? ''));
                $groupName = trim((string)($_POST['group_name'] ?? ''));
                $captainName = trim((string)($_POST['captain_name'] ?? ''));
                $captainSid = trim((string)($_POST['captain_sid'] ?? ''));
                $captainPhone = trim((string)($_POST['captain_phone'] ?? ''));
                $partnerName = trim((string)($_POST['partner_name'] ?? ''));
                $partnerSid = trim((string)($_POST['partner_student_id'] ?? ''));
                $gameType = trim((string)($_POST['game_type'] ?? ''));

                if ($sport === 'Volleyball'
                    && ($teamName === '' || $category === '' || $captainName === '' || $captainSid === '' || $captainPhone === '')) {
                    $error = 'Please fill all required team fields.';
                } elseif ($sport === 'Volleyball'
                    && (!preg_match('/^\d{1,9}$/', $captainSid) || !valid_student_phone($captainPhone))) {
                    $error = 'Invalid captain Student ID or phone.';
                } elseif (in_array($sport, ['Basketball', 'Cricket'], true)
                    && ($category === '' || $groupName === '' || $teamName === '' || $captainName === '' || $captainSid === '' || $captainPhone === '')) {
                    $error = 'Please fill all required team fields.';
                } elseif (in_array($sport, ['Carrom', 'Badminton'], true)
                    && ($category === '' || $groupName === '')) {
                    $error = 'Please select a category and group.';
                } elseif (in_array($sport, ['Carrom', 'Badminton'], true)
                    && str_contains($category, 'Doubles') && ($partnerName === '' || $partnerSid === '')) {
                    $error = 'Partner information is required for doubles.';
                } elseif ($sport === 'Table Tennis' && ($gender === '' || $gameType === '')) {
                    $error = 'Please fill all required fields.';
                } elseif ($sport === 'Table Tennis' && $gameType === 'Doubles'
                    && ($partnerName === '' || !preg_match('/^\d{1,9}$/', $partnerSid))) {
                    $error = 'Please provide complete doubles partner information.';
                }

                if ($error === '') {
                    ensure_pending_sport_registration_schema();
                    $pendingCategory = $category !== '' ? $category : $gameType;
                    $duplicate = db()->prepare("
                        SELECT registration_id
                        FROM pending_sport_registrations
                        WHERE user_id = ? AND sport = ? AND student_id = ?
                          AND category = ? AND status = 'pending'
                          AND registration_id <> ?
                        LIMIT 1
                    ");
                    $duplicate->execute([$me['user_id'], $sport, $studentId, $pendingCategory, $pendingId]);
                    if ($duplicate->fetch()) {
                        $error = 'You already have a pending registration for this category.';
                    } else {
                        $registrationData = $_POST;
                        unset($registrationData['csrf'], $registrationData['action'], $registrationData['event_id'], $registrationData['pending_id']);
                        $registrationJson = json_encode($registrationData, JSON_UNESCAPED_UNICODE);
                        if ($registrationJson === false) {
                            throw new RuntimeException('Could not encode pending registration data.');
                        }
                        if ($pendingRecord) {
                            $stmt = db()->prepare("
                                UPDATE pending_sport_registrations
                                SET player_name = ?, student_id = ?, department = ?, batch = ?,
                                    email = ?, phone = ?, category = ?, registration_data = ?
                                WHERE registration_id = ? AND user_id = ? AND sport = ? AND status = 'pending'
                            ");
                            $stmt->execute([
                                $playerName,
                                $studentId,
                                $department,
                                $batch,
                                $email,
                                $phone,
                                $pendingCategory,
                                $registrationJson,
                                $pendingId,
                                (int)$me['user_id'],
                                $sport
                            ]);
                            flash('ok', $sport . ' pending registration updated successfully.');
                            redirect('student_registered_events.php');
                        } else {
                            $stmt = db()->prepare("
                                INSERT INTO pending_sport_registrations
                                    (user_id, sport, player_name, student_id, department, batch, email, phone, category, registration_data)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            $stmt->execute([
                                $me['user_id'],
                                $sport,
                                $playerName,
                                $studentId,
                                $department,
                                $batch,
                                $email,
                                $phone,
                                $pendingCategory,
                                $registrationJson
                            ]);
                            flash('ok', $sport . ' registration received and saved as pending for Admin review.');
                            redirect('dashboard.php');
                        }
                    }
                }
            } else {
            $checkColumn = $sport === 'Cricket' || $sport === 'Basketball' || $sport === 'Volleyball' ? 'student_id' : 'student_id';
            $check = db()->prepare("SELECT id FROM `{$table}` WHERE event_id = ? AND {$checkColumn} = ?");
            $check->execute([$eventId, $studentId]);
            if ($check->fetch()) {
                $error = 'You have already registered for this event.';
            } else {
                $members = [];
                if (isset($_POST['member_name']) && is_array($_POST['member_name'])) {
                    foreach ($_POST['member_name'] as $i => $name) {
                        $name = trim((string)$name);
                        if ($name !== '') {
                            $members[] = [
                                'name' => $name,
                                'sid' => trim((string)($_POST['member_sid'][$i] ?? '')),
                                'dept' => trim((string)($_POST['member_dept'][$i] ?? '')),
                                'role' => trim((string)($_POST['member_role'][$i] ?? '')),
                                'jersey' => trim((string)($_POST['member_jersey'][$i] ?? ''))
                            ];
                        }
                    }
                }
                $membersJson = json_encode($members, JSON_UNESCAPED_UNICODE);

                $teamName = trim((string)($_POST['team_name'] ?? ''));
                $category = trim((string)($_POST['category'] ?? ''));
                $groupName = trim((string)($_POST['group_name'] ?? ''));
                $captainName = trim((string)($_POST['captain_name'] ?? ''));
                $captainSid = trim((string)($_POST['captain_sid'] ?? ''));
                $captainPhone = trim((string)($_POST['captain_phone'] ?? ''));

                if ($sport === 'Volleyball') {
                    if ($teamName === '' || $category === '' || $captainName === '' || $captainSid === '' || $captainPhone === '') $error = 'Please fill all required team fields.';
                    elseif (!preg_match('/^\d{1,9}$/', $captainSid) || !valid_student_phone($captainPhone)) $error = 'Invalid captain Student ID or phone.';
                    else {
                        $stmt = db()->prepare("INSERT INTO volleyball_registrations (event_id,user_id,team_name,category,player_name,email,student_id,department,batch,phone,captain_name,captain_sid,captain_phone,members_json) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                        $stmt->execute([$eventId,$me['user_id'],$teamName,$category,$playerName,$email,$studentId,$department,$batch,$phone,$captainName,$captainSid,$captainPhone,$membersJson]);
                    }
                } elseif ($sport === 'Basketball') {
                    if ($category === '' || $groupName === '' || $teamName === '' || $captainName === '' || $captainSid === '' || $captainPhone === '') $error = 'Please fill all required team fields.';
                    else {
                        $stmt = db()->prepare("INSERT INTO basketball_registrations (event_id,player_name,student_id,department,batch,gender,email,phone,category,group_name,team_name,captain_name,captain_sid,captain_phone,members_json,emergency_name,emergency_phone,tshirt_size,jersey_size,experience) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                        $stmt->execute([$eventId,$playerName,$studentId,$department,$batch,$gender,$email,$phone,$category,$groupName,$teamName,$captainName,$captainSid,$captainPhone,$membersJson,trim((string)($_POST['emergency_name'] ?? '')),trim((string)($_POST['emergency_phone'] ?? '')),trim((string)($_POST['tshirt_size'] ?? '')),trim((string)($_POST['jersey_size'] ?? '')),trim((string)($_POST['experience'] ?? ''))]);
                    }
                } elseif ($sport === 'Cricket') {
                    if ($category === '' || $groupName === '' || $teamName === '' || $captainName === '' || $captainSid === '' || $captainPhone === '') $error = 'Please fill all required team fields.';
                    else {
                        $stmt = db()->prepare("INSERT INTO cricket_registrations (event_id,user_id,player_name,email,student_id,department,batch,gender,phone,category,group_name,match_date,match_time,venue,team_name,captain_name,captain_sid,captain_phone,members_json,emergency_name,emergency_phone,tshirt_size,jersey_size,experience) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                        $stmt->execute([$eventId,$me['user_id'],$playerName,$email,$studentId,$department,$batch,$gender,$phone,$category,$groupName,($_POST['match_date'] ?: null),($_POST['match_time'] ?: null),trim((string)($_POST['venue'] ?? '')),$teamName,$captainName,$captainSid,$captainPhone,$membersJson,trim((string)($_POST['emergency_name'] ?? '')),trim((string)($_POST['emergency_phone'] ?? '')),trim((string)($_POST['tshirt_size'] ?? '')),trim((string)($_POST['jersey_size'] ?? '')),trim((string)($_POST['experience'] ?? ''))]);
                    }
                } elseif ($sport === 'Table Tennis') {
                    $gameType = trim((string)($_POST['game_type'] ?? ''));
                    if ($gender === '' || $gameType === '') $error = 'Please fill all required fields.';
                    else {
                        $partner = $gameType === 'Doubles';
                        if ($partner && (trim((string)($_POST['partner_name'] ?? '')) === '' || !preg_match('/^\d{1,9}$/', trim((string)($_POST['partner_student_id'] ?? ''))))) $error = 'Please provide complete doubles partner information.';
                        else {
                            $stmt = db()->prepare("INSERT INTO table_tennis_registrations (event_id,user_id,player_name,email,student_id,department,batch,gender,phone,game_type,partner_name,partner_student_id,partner_phone,partner_email,partner_department,partner_gender,partner_batch) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                            $stmt->execute([$eventId,$me['user_id'],$playerName,$email,$studentId,$department,$batch,$gender,$phone,$gameType,$partner?trim((string)$_POST['partner_name']):null,$partner?trim((string)$_POST['partner_student_id']):null,$partner?trim((string)$_POST['partner_phone']):null,$partner?trim((string)$_POST['partner_email']):null,$partner?trim((string)$_POST['partner_department']):null,$partner?trim((string)$_POST['partner_gender']):null,$partner?trim((string)$_POST['partner_batch']):null]);
                        }
                    }
                } elseif (in_array($sport, ['Carrom','Badminton'], true)) {
                    $partnerRequired = str_contains($category, 'Doubles');
                    $partnerName = trim((string)($_POST['partner_name'] ?? ''));
                    $partnerSid = trim((string)($_POST['partner_student_id'] ?? ''));
                    if ($category === '' || $groupName === '') $error = 'Please select a category and group.';
                    elseif ($partnerRequired && ($partnerName === '' || $partnerSid === '')) $error = 'Partner information is required for doubles.';
                    else {
                        $table = $sport === 'Carrom' ? 'carrom_registrations' : 'tournament_registrations';
                        $relationColumn = $sport === 'Badminton' ? ', emergency_relation' : '';
                        $playerImage = student_sport_upload('player_image', $sport, $error);
                        if ($playerImage !== null) {
                            $uploadedStudentImages[] = $playerImage;
                        }
                        $partnerImage = student_sport_upload('partner_image', $sport, $error);
                        if ($partnerImage !== null) {
                            $uploadedStudentImages[] = $partnerImage;
                        }
                        if ($error !== '') {
                            student_sport_cleanup_uploads($uploadedStudentImages);
                            $uploadedStudentImages = [];
                        } else {
                            $valueCount = $sport === 'Badminton' ? 24 : 23;
                            $placeholders = implode(',', array_fill(0, $valueCount, '?'));
                            $stmt = db()->prepare("INSERT INTO `{$table}` (event_id,user_id,player_name,email,student_id,department,batch,gender,phone,category,group_name,player_image,partner_name,partner_email,partner_student_id,partner_department,partner_batch,partner_phone,partner_image,emergency_name{$relationColumn},emergency_phone,tshirt_size,experience) VALUES ({$placeholders})");
                            $values = [$eventId,$me['user_id'],$playerName,$email,$studentId,$department,$batch,$gender,$phone,$category,$groupName,$playerImage,$partnerName,trim((string)($_POST['partner_email'] ?? '')),$partnerSid,trim((string)($_POST['partner_department'] ?? '')),trim((string)($_POST['partner_batch'] ?? '')),trim((string)($_POST['partner_phone'] ?? '')),$partnerImage,trim((string)($_POST['emergency_name'] ?? ''))];
                            if ($sport === 'Badminton') {
                                $values[] = trim((string)($_POST['emergency_relation'] ?? ''));
                            }
                            $values = array_merge($values, [
                                trim((string)($_POST['emergency_phone'] ?? '')),
                                trim((string)($_POST['tshirt_size'] ?? '')),
                                trim((string)($_POST['experience'] ?? ''))
                            ]);
                            $stmt->execute($values);
                        }
                    }
                }

                if ($error === '') {
                    flash('ok', $sport . ' registration submitted successfully!');
                    redirect('dashboard.php');
                }
            }
            }
        } catch (Throwable $ex) {
            student_sport_cleanup_uploads($uploadedStudentImages);
            error_log($sport . ' registration failed: ' . $ex->getMessage());
            $error = 'Registration could not be saved. Please verify all fields.';
        }
    }
}
$v = static function(string $key) use ($form): string { return e((string)($form[$key] ?? '')); };
$activeSportEvent = null;
foreach ($events as $availableEvent) {
    if ((int)($availableEvent['event_id'] ?? 0) === $eventId) {
        $activeSportEvent = $availableEvent;
        break;
    }
}
$sportWindowStatus = $activeSportEvent ? event_registration_status($activeSportEvent) : 'not_set';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($sport) ?> Registration</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Inter, Arial, sans-serif; background: #f4f7fb; color: #1e293b; }
        .wrap { max-width: 1320px; width: 100%; margin: 28px auto; padding: 0 24px; }
        .header { display: flex; align-items: center; justify-content: space-between; gap: 15px; margin-bottom: 25px; padding: 18px 25px; border-radius: 10px; background: #0071ba; }
        .header h1 { display: flex; align-items: center; gap: 12px; margin: 0; color: #fff; font-size: 23px; }
        .header .ico { display: inline-flex; flex: 0 0 45px; align-items: center; justify-content: center; width: 45px; height: 45px; border-radius: 10px; background: #ffc928; color: #00558c; font-size: 22px; }
        .header a { color: #fff; text-decoration: none; font-weight: 600; }
        .header a:hover { color: #ffc928; }
        .card { background: #fff; border: 1px solid #dbe3ee; border-radius: 12px; padding: 32px; box-shadow: 0 8px 24px rgba(15,23,42,.08); }
        .section-title { margin: 22px -32px 18px; padding: 12px 32px; background: #eef4fb; border-block: 1px solid #dbe3ee; font-weight: 800; font-size: 17px; color: #2563eb; }
        .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 14px; }
        .full { grid-column: 1 / -1; }
        label { display: block; margin-bottom: 8px; font-size: 15px; font-weight: 700; }
        .req { color: #dc2626; }
        input, select, textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 7px; padding: 12px 14px; font-size: 16px; font: inherit; }
        textarea { resize: vertical; }
        .error { margin-bottom: 14px; padding: 10px 12px; border-radius: 7px; background: #fee2e2; color: #991b1b; }
        .actions { display: flex; align-items: center; justify-content: flex-start; gap: 10px; margin-top: 12px; }
        /* Submit and Back buttons */
        .submit-button { display: inline-flex; align-items: center; justify-content: center; background-color: #2864E8; color: #FFFFFF; border: 1px solid #2864E8; padding: 12px 20px; min-height: 44px; border-radius: 7px; font-size: 14px; font-weight: 700; cursor: pointer; text-decoration: none; }
        .submit-button:hover { background-color: #1D4ED8; border-color: #1D4ED8; }
        .submit-button:disabled { background-color: #94a3b8; border-color: #94a3b8; cursor: not-allowed; }
        .back-button { display: inline-flex; align-items: center; justify-content: center; background-color: #E2E8F0; color: #334155; border: 1px solid #E2E8F0; padding: 11px 20px; min-height: 44px; border-radius: 7px; font-size: 14px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .back-button:hover { background-color: #CBD5E1; color: #1E293B; }
        .member-add-button { padding: 9px 14px; border: 1px solid #CBD5E1; border-radius: 6px; background: #E2E8F0; color: #334155; font-weight: 700; cursor: pointer; }
        .member-row { display: grid; grid-template-columns: repeat(5, minmax(0,1fr)); gap: 8px; margin-top: 8px; }
        .partner-box { display: <?= in_array($sport, ['Carrom','Badminton','Table Tennis'], true) ? 'block' : 'none' ?>; }
        .team-box { display: <?= in_array($sport, ['Volleyball','Basketball','Cricket'], true) ? 'block' : 'none' ?>; }
        @media (max-width: 680px) {
            .wrap { padding: 0 12px; }
            .header { align-items: flex-start; flex-direction: column; padding: 17px; }
            .header h1 { font-size: 20px; }
            .grid-2, .member-row { grid-template-columns: 1fr; }
            .full { grid-column: auto; }
        }
    </style>
</head>
<body>
<div class="wrap">
    <?php
    $sportIcons = [
        'Football' => '⚽',
        'Volleyball' => '🏐',
        'Basketball' => '🏀',
        'Cricket' => '🏏',
        'Carrom' => '🎯',
        'Table Tennis' => '🏓',
        'Badminton' => '🏸'
    ];
    ?>
    <header class="header">
        <h1><span class="ico"><?= $sportIcons[$sport] ?? '🏅' ?></span><?= $pendingRecord ? 'Update ' : 'Student Panel: ' ?><?= e($sport) ?> Registration</h1>
        <a href="<?= $pendingRecord ? 'student_registered_events.php' : 'dashboard.php' ?>">&larr; <?= $pendingRecord ? 'Back to Your Registered Events' : 'Back to Dashboard' ?></a>
    </header>
    <div class="card">
        <?php if ($error): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($events && $sportWindowStatus === 'upcoming'): ?>
            <div class="error">Registration has not opened yet. Please wait until <?= e(fmt_dt($activeSportEvent['registration_open_at'])) ?>.</div>
        <?php elseif ($events && $sportWindowStatus === 'closed'): ?>
            <div class="error">The registration window has closed.</div>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" target="_top">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="event_id" id="eventIdInput" value="<?= $eventId ?>">
            <?php if ($pendingRecord): ?>
                <input type="hidden" name="pending_id" value="<?= $pendingId ?>">
            <?php endif; ?>

            <div class="section-title">01 — Player Information</div>
            <div class="grid-2">
                <div><label>Full Name <span class="req">*</span></label><input type="text" name="player_name" value="<?= $v('player_name') ?>" required></div>
                <div><label>Email Address <span class="req">*</span></label><input type="email" name="email" value="<?= $v('email') ?>" required></div>
                <div><label>Student ID <span class="req">*</span></label><input type="text" name="student_id" value="<?= $v('student_id') ?>" pattern="[0-9]{1,9}" maxlength="9" required></div>
                <div><label>Department <span class="req">*</span></label><input type="text" name="department" value="<?= $v('department') ?>" required></div>
                <div><label>Batch <span class="req">*</span></label><input type="text" name="batch" value="<?= $v('batch') ?>" pattern="[0-9]{1,3}" maxlength="3" required></div>
                <?php if ($sport !== 'Volleyball'): ?>
                <div><label>Gender <span class="req">*</span></label>
                    <select name="gender" required>
                        <option value="">Select</option>
                        <?php foreach (['Male','Female','Other'] as $gender): ?><option value="<?= $gender ?>" <?= $v('gender') === $gender ? 'selected' : '' ?>><?= $gender ?></option><?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <div class="full"><label>Phone Number <span class="req">*</span></label><input type="tel" name="phone" value="<?= $v('phone') ?>" pattern="(?:01[0-9]{9}|\+8801[0-9]{9}|8801[0-9]{9})" maxlength="14" placeholder="01XXXXXXXXX or +8801XXXXXXXXX" required></div>
                <?php if (in_array($sport,['Basketball','Cricket','Carrom','Badminton','Table Tennis'],true)): ?>
                <div><label><?= $sport === 'Table Tennis' ? 'Player' : 'Player' ?> Photo <small>(JPG/PNG/WEBP, max 2MB)</small></label><input type="file" name="<?= $sport === 'Table Tennis' ? 'player_image' : 'player_image' ?>" accept="image/jpeg,image/png,image/webp"></div>
                <?php endif; ?>
            </div>

            <div class="team-box">
                <div class="section-title">02 — Tournament Category &amp; Team</div>
                <div class="grid-2">
                    <?php if ($sport === 'Volleyball'): ?>
                    <div><label>Team Name <span class="req">*</span></label><input type="text" name="team_name" value="<?= $v('team_name') ?>" required></div>
                    <div><label>Category <span class="req">*</span></label><select name="category" required><option value="">Select Category</option><option <?= ($form['category'] ?? '') === "Men's Volleyball" ? 'selected' : '' ?>>Men's Volleyball</option><option <?= ($form['category'] ?? '') === "Women's Volleyball" ? 'selected' : '' ?>>Women's Volleyball</option><option <?= ($form['category'] ?? '') === 'Mixed Volleyball' ? 'selected' : '' ?>>Mixed Volleyball</option></select></div>
                    <?php elseif ($sport === 'Basketball'): ?>
                    <div><label>Category <span class="req">*</span></label><select name="category" required><option value="">Select Category</option><option>Men's Basketball</option><option>Women's Basketball</option></select></div>
                    <div><label>Group <span class="req">*</span></label><select name="group_name" required><option value="">Select Group</option><?php foreach(['A','B','C','D','E','F'] as $group): ?><option>Group <?= $group ?></option><?php endforeach; ?></select></div>
                    <div><label>Team Name <span class="req">*</span></label><input type="text" name="team_name" value="<?= $v('team_name') ?>" required></div>
                    <?php elseif ($sport === 'Cricket'): ?>
                    <div><label>Category <span class="req">*</span></label><select name="category" required><option value="">Select</option><option>Men's Cricket</option><option>Women's Cricket</option></select></div>
                    <div><label>Group <span class="req">*</span></label><select name="group_name" required><option value="">Select</option><?php foreach(['A','B','C','D','E','F'] as $group): ?><option><?= $group ?></option><?php endforeach; ?></select></div>
                    <div><label>Match Date</label><input type="date" name="match_date"></div>
                    <div><label>Match Time</label><input type="time" name="match_time"></div>
                    <div class="full"><label>Venue</label><input type="text" name="venue"></div>
                    <div><label>Team Name <span class="req">*</span></label><input type="text" name="team_name" value="<?= $v('team_name') ?>" required></div>
                    <?php endif; ?>
                    <div><label>Captain Name <span class="req">*</span></label><input type="text" name="captain_name" value="<?= $v('captain_name') ?>" required></div>
                    <div><label>Captain Student ID <span class="req">*</span></label><input type="text" name="captain_sid" value="<?= $v('captain_sid') ?>" pattern="[0-9]{1,9}" maxlength="9" required></div>
                    <div><label>Captain Phone <span class="req">*</span></label><input type="tel" name="captain_phone" value="<?= $v('captain_phone') ?>" pattern="(?:01[0-9]{9}|\+8801[0-9]{9}|8801[0-9]{9})" maxlength="14" placeholder="01XXXXXXXXX or +8801XXXXXXXXX" required></div>
                    <?php if (in_array($sport,['Basketball','Cricket','Volleyball'],true)): ?>
                    <div><label>Team Logo <small>(JPG/PNG/WEBP, max 2MB)</small></label><input type="file" name="team_image" accept="image/jpeg,image/png,image/webp"></div>
                    <?php if ($sport !== 'Volleyball'): ?>
                    <div><label>Captain Photo <small>(JPG/PNG/WEBP, max 2MB)</small></label><input type="file" name="captain_image" accept="image/jpeg,image/png,image/webp"></div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="section-title">03 — Team Members</div>
                <button class="member-add-button" type="button" onclick="addMember()">+ Add Player</button>
                <div id="memberRows">
                    <?php foreach ($pendingMemberRows as $member): ?>
                        <div class="member-row">
                            <input name="member_name[]" placeholder="Player Name" value="<?= e($member['name']) ?>">
                            <input name="member_sid[]" placeholder="Student ID" maxlength="9" value="<?= e($member['sid']) ?>">
                            <input name="member_dept[]" placeholder="Department" value="<?= e($member['dept']) ?>">
                            <input name="member_role[]" placeholder="Role" value="<?= e($member['role']) ?>">
                            <input name="member_jersey[]" placeholder="Jersey" value="<?= e($member['jersey']) ?>">
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (in_array($sport, ['Basketball','Cricket'], true)): ?>
                <div class="section-title">04 — Optional Information</div>
                <div class="grid-2">
                    <div><label>Emergency Contact Person</label><input type="text" name="emergency_name"></div>
                    <div><label>Emergency Phone</label><input type="tel" name="emergency_phone" pattern="(?:01[0-9]{9}|\+8801[0-9]{9}|8801[0-9]{9})" maxlength="14"></div>
                    <div><label>T-Shirt Size</label><select name="tshirt_size"><option value="">Select</option><option>S</option><option>M</option><option>L</option><option>XL</option><option>XXL</option></select></div>
                    <?php if ($sport === 'Basketball'): ?><div><label>Jersey Size</label><select name="jersey_size"><option value="">Select</option><option>S</option><option>M</option><option>L</option><option>XL</option><option>XXL</option></select></div><?php endif; ?>
                    <div class="full"><label>Previous Playing Experience</label><textarea name="experience" rows="2"></textarea></div>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($sport === 'Table Tennis'): ?>
            <div class="section-title">02 — Game Type</div>
            <div class="grid-2">
                <div><label>Game Type <span class="req">*</span></label><select name="game_type" id="gameType" required onchange="togglePartner(this.value)"><option>Singles</option><option>Doubles</option></select></div>
            </div>
            <?php endif; ?>

            <div class="partner-box">
                <div class="section-title"><?= $sport === 'Table Tennis' ? '03 — Partner Information' : '02 — Tournament Category' ?></div>
                <?php if (in_array($sport, ['Carrom','Badminton'], true)): ?>
                <div class="grid-2">
                    <div><label>Category <span class="req">*</span></label><select name="category" id="sportCategory" required onchange="toggleCategoryPartner()">
                        <?php if ($sport === 'Badminton'): ?>
                        <option value="">Select Category</option><option <?= $v('category') === "Men's Singles" ? 'selected' : '' ?>>Men's Singles</option><option <?= $v('category') === "Women's Singles" ? 'selected' : '' ?>>Women's Singles</option><option <?= $v('category') === "Men's Doubles" ? 'selected' : '' ?>>Men's Doubles</option><option <?= $v('category') === "Women's Doubles" ? 'selected' : '' ?>>Women's Doubles</option><option <?= $v('category') === 'Mixed Doubles' ? 'selected' : '' ?>>Mixed Doubles</option>
                        <?php else: ?>
                        <option value="">Select Category</option><option <?= $v('category') === "Men's Singles" ? 'selected' : '' ?>>Men's Singles</option><option <?= $v('category') === "Women's Singles" ? 'selected' : '' ?>>Women's Singles</option><option <?= $v('category') === "Men's Doubles" ? 'selected' : '' ?>>Men's Doubles</option><option <?= $v('category') === "Women's Doubles" ? 'selected' : '' ?>>Women's Doubles</option><option <?= $v('category') === 'Mixed Doubles' ? 'selected' : '' ?>>Mixed Doubles</option>
                        <?php endif; ?>
                    </select></div>
                    <div><label>Group <span class="req">*</span></label><select name="group_name" required><option value="">Select Group</option><?php foreach(['A','B','C','D','E','F'] as $group): ?><option>Group <?= $group ?></option><?php endforeach; ?></select></div>
                </div>
                <?php endif; ?>
                <?php if (in_array($sport, ['Carrom','Badminton'], true)): ?>
                <div id="categoryPartnerFields" style="display:none">
                    <div class="section-title">03 — Partner Information</div>
                <?php endif; ?>
                <div class="grid-2">
                    <div><label>Partner's Full Name <span class="req">*</span></label><input type="text" name="partner_name"></div>
                    <div><label>Partner's Email Address <span class="req">*</span></label><input type="email" name="partner_email"></div>
                    <div><label>Partner's Student ID <span class="req">*</span></label><input type="text" name="partner_student_id" pattern="[0-9]{1,9}" maxlength="9"></div>
                    <div><label>Partner's Department <span class="req">*</span></label><input type="text" name="partner_department"></div>
                    <div><label>Partner's Batch <span class="req">*</span></label><input type="text" name="partner_batch" pattern="[0-9]{1,3}" maxlength="3"></div>
                    <div><label>Partner's Contact Number <span class="req">*</span></label><input type="tel" name="partner_phone" pattern="(?:01[0-9]{9}|\+8801[0-9]{9}|8801[0-9]{9})" maxlength="14"></div>
                    <?php if ($sport === 'Table Tennis'): ?><div><label>Partner Gender</label><select name="partner_gender"><option>Male</option><option>Female</option><option>Other</option></select></div><?php endif; ?>
                    <?php if (in_array($sport,['Carrom','Badminton','Table Tennis'],true)): ?>
                    <div class="full"><label>Partner Photo <small>(JPG/PNG/WEBP, optional, max 2MB)</small></label><input type="file" name="partner_image" accept="image/jpeg,image/png,image/webp"></div>
                    <?php endif; ?>
                </div>
                <?php if (in_array($sport, ['Carrom','Badminton'], true)): ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="actions">
                <button class="submit-button" type="submit"<?= ($pendingEventRegistration || in_array($sportWindowStatus, ['open', 'not_set'], true)) ? '' : ' disabled' ?>><?= $pendingRecord ? 'Update Registration' : 'Submit Registration' ?></button>
                <a class="back-button" href="<?= $pendingRecord ? 'student_registered_events.php' : 'dashboard.php' ?>">Back</a>
            </div>
        </form>
    </div>
</div>
<script>
function syncSectionControls(section) {
    if (!section) return;
    const disabled = window.getComputedStyle(section).display === 'none';
    section.querySelectorAll('input, select, textarea, button').forEach(function (control) {
        control.disabled = disabled;
    });
}

document.querySelectorAll('.team-box, .partner-box').forEach(syncSectionControls);

function addMember() {
    const row = document.createElement('div');
    row.className = 'member-row';
    row.innerHTML = '<input name="member_name[]" placeholder="Player Name"><input name="member_sid[]" placeholder="Student ID" maxlength="9"><input name="member_dept[]" placeholder="Department"><input name="member_role[]" placeholder="Role"><input name="member_jersey[]" placeholder="Jersey">';
    document.getElementById('memberRows').appendChild(row);
}
function togglePartner(value) {
    const box = document.querySelector('.partner-box');
    if (box) {
        box.style.display = value === 'Doubles' ? 'block' : 'none';
        syncSectionControls(box);
    }
}
function toggleCategoryPartner() {
    const category = document.getElementById('sportCategory');
    const fields = document.getElementById('categoryPartnerFields');
    if (!category || !fields) return;
    fields.style.display = category.value.includes('Doubles') ? 'block' : 'none';
    syncSectionControls(fields);
}
const gameType = document.getElementById('gameType');
if (gameType) togglePartner(gameType.value);
toggleCategoryPartner();
</script>
</body>
</html>
