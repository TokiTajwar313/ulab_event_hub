<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();

$isAdmin = (
    ($me['role_name'] ?? '') === 'admin' ||
    ($me['user_id'] ?? -1) === 0 ||
    isset($_SESSION['is_permanent_admin'])
);

if (!$isAdmin) {
    flash('err', 'Access Denied. Only Admins can manage registrations.');
    redirect('dashboard.php');
}

$event_id  = (int)($_GET['event_id'] ?? 0);
$err       = null;
$edit_id   = (int)($_GET['edit_id'] ?? 0);
$edit_data = null;

/* =========================
   EVENT ID
========================= */
if ($event_id <= 0) {
    try {
        $stmt = db()->query("
            SELECT event_id
            FROM events
            WHERE title LIKE '%Football%'
            ORDER BY event_id ASC
            LIMIT 1
        ");
        $event_id = (int)$stmt->fetchColumn() ?: 1;
    } catch (Throwable $ex) {
        $event_id = 1;
    }
}

/* =========================
   IMAGE CONFIGURATION
========================= */
$uploadDir = __DIR__ . '/../uploads/football/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$allowedMime = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

$maxSizeBytes = 2 * 1024 * 1024;

/* =========================
   IMAGE UPLOAD FUNCTION
========================= */
function admin_football_upload(
    string $field,
    string $dir,
    array $mimes,
    int $max,
    ?string &$err
): ?string {

    if (
        empty($_FILES[$field]) ||
        $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    $f = $_FILES[$field];

    if ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'Upload failed (code ' . $f['error'] . ').';
        return null;
    }

    if ($f['size'] > $max) {
        $err = 'Image must be under 2MB.';
        return null;
    }

    if (!is_uploaded_file($f['tmp_name'])) {
        $err = 'Invalid uploaded file.';
        return null;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime  = finfo_file($finfo, $f['tmp_name']);
    finfo_close($finfo);

    if (!isset($mimes[$mime])) {
        $err = 'Only JPG, PNG, WEBP allowed.';
        return null;
    }

    $name = 'fb_' . date('YmdHis') . '_' .
        bin2hex(random_bytes(4)) . '.' . $mimes[$mime];

    $dest = rtrim($dir, '/') . '/' . $name;

    if (!move_uploaded_file($f['tmp_name'], $dest)) {
        $err = 'Could not save image.';
        return null;
    }

    return 'uploads/football/' . $name;
}

/* =========================
   IMAGE DELETE FUNCTION
========================= */
function admin_football_delete(?string $rel, string $dir): void
{
    if (!$rel) {
        return;
    }

    $full = __DIR__ . '/../' . ltrim($rel, '/');

    $rf = realpath($full);
    $rd = realpath($dir);

    if (
        $rf &&
        $rd &&
        strpos($rf, $rd . DIRECTORY_SEPARATOR) === 0 &&
        is_file($rf)
    ) {
        @unlink($rf);
    }
}

/* =========================
   EVENT INFORMATION
========================= */
$stmt = db()->prepare("
    SELECT title, start_time, venue
    FROM events
    WHERE event_id = ?
");
$stmt->execute([$event_id]);

$event_data = $stmt->fetch();

$formatted_start = (
    $event_data && $event_data['start_time']
)
    ? date('Y-m-d\TH:i', strtotime($event_data['start_time']))
    : '';

/* =========================
   UPDATE EVENT SCHEDULE
========================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'update_event'
) {
    verify_csrf();

    $start_time = $_POST['start_time'] ?? '';
    $venue = trim($_POST['venue'] ?? '');

    if (empty($start_time)) {
        $err = 'Event Date & Time is required.';
    } else {
        try {
            $stmt = db()->prepare("
                UPDATE events
                SET start_time = ?, venue = ?
                WHERE event_id = ?
            ");

            $stmt->execute([
                $start_time,
                $venue,
                $event_id
            ]);

            flash('ok', 'Event Schedule & Venue updated!');
            redirect("admin_football.php?event_id=$event_id");

        } catch (PDOException $ex) {
            $err = 'Error updating event information.';
        }
    }
}

/* =========================
   DELETE REGISTRATION
========================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_id'])
) {
    verify_csrf();

    $del = (int)$_POST['delete_id'];

    $stmt = db()->prepare("
        SELECT team_image, captain_image
        FROM football_registrations
        WHERE id = ? AND event_id = ?
    ");

    $stmt->execute([$del, $event_id]);

    if ($row = $stmt->fetch()) {

        admin_football_delete(
            $row['team_image'] ?? null,
            $uploadDir
        );

        admin_football_delete(
            $row['captain_image'] ?? null,
            $uploadDir
        );

        $stmt = db()->prepare("
            DELETE FROM football_registrations
            WHERE id = ? AND event_id = ?
        ");

        $stmt->execute([$del, $event_id]);

        flash('ok', 'Team deleted successfully.');
    }

    redirect("admin_football.php?event_id=$event_id&show_registered=1#registered-teams");
}

/* =========================
   LOAD EDIT DATA
========================= */
if ($edit_id) {
    $stmt = db()->prepare("
        SELECT *
        FROM football_registrations
        WHERE id = ? AND event_id = ?
    ");

    $stmt->execute([$edit_id, $event_id]);
    $edit_data = $stmt->fetch();

    if (!$edit_data) {
        $edit_id = 0;
    }
}

/* =========================
   ADD / UPDATE REGISTRATION
========================= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    in_array($_POST['action'] ?? '', ['add', 'update'], true)
) {
    verify_csrf();

    $action        = $_POST['action'];
    $reg_id        = (int)($_POST['id'] ?? 0);
    $player_name   = trim($_POST['player_name'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $student_id    = trim($_POST['student_id'] ?? '');
    $department    = trim($_POST['department'] ?? '');
    $batch         = trim($_POST['batch'] ?? '');
    $gender        = trim($_POST['gender'] ?? '');
    $phone         = trim($_POST['phone'] ?? '');
    $category      = trim($_POST['category'] ?? '');
    $group_name    = trim($_POST['group_name'] ?? '');
    $match_date    = trim($_POST['match_date'] ?? '');
    $match_time    = trim($_POST['match_time'] ?? '');
    $venue         = trim($_POST['venue'] ?? '');
    $team_name     = trim($_POST['team_name'] ?? '');
    $captain_name  = trim($_POST['captain_name'] ?? '');
    $captain_sid   = trim($_POST['captain_sid'] ?? '');
    $captain_phone = trim($_POST['captain_phone'] ?? '');
    $emergency_name  = trim($_POST['emergency_name'] ?? '');
    $emergency_phone = trim($_POST['emergency_phone'] ?? '');
    $tshirt_size   = trim($_POST['tshirt_size'] ?? '');
    $jersey_size   = trim($_POST['jersey_size'] ?? '');
    $experience    = trim($_POST['experience'] ?? '');

    /* =========================
       TEAM MEMBERS
    ========================= */
    $members = [];

    if (
        isset($_POST['member_name']) &&
        is_array($_POST['member_name'])
    ) {
        foreach ($_POST['member_name'] as $i => $n) {

            $n = trim((string)$n);

            if ($n === '') {
                continue;
            }

            $members[] = [
                'name'   => $n,
                'sid'    => trim($_POST['member_sid'][$i] ?? ''),
                'dept'   => trim($_POST['member_dept'][$i] ?? ''),
                'role'   => trim($_POST['member_role'][$i] ?? ''),
                'jersey' => trim($_POST['member_jersey'][$i] ?? '')
            ];
        }
    }

    $members_json = json_encode(
        $members,
        JSON_UNESCAPED_UNICODE
    );

    /* =========================
       REQUIRED FIELD VALIDATION
    ========================= */
    if (
        empty($player_name) ||
        empty($student_id) ||
        empty($department) ||
        empty($batch) ||
        empty($email) ||
        empty($phone) ||
        empty($category) ||
        empty($group_name) ||
        empty($team_name) ||
        empty($captain_name) ||
        empty($captain_sid) ||
        empty($captain_phone)
    ) {
        $err = 'Please fill all required fields.';
    }

    /* =========================
       VALIDATION
    ========================= */
    if (!$err) {

        $phoneRegex = '/^\d{11}$/';
        $sidRegex = '/^\d{1,9}$/';
        $batchRegex = '/^\d{1,3}$/';
        $emergencyPhoneRegex = '/^\d{1,11}$/';
        $emergencyNameRegex = '/^[\p{L}\s.\'-]+$/u';

        if (
            !preg_match($phoneRegex, $phone) ||
            !preg_match($phoneRegex, $captain_phone)
        ) {
            $err = 'Phone numbers must be exactly 11 digits.';

        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Invalid email address.';

        } elseif (
            !preg_match($sidRegex, $student_id) ||
            !preg_match($sidRegex, $captain_sid)
        ) {
            $err = 'Student IDs must be up to 9 digits.';

        } elseif (!preg_match($batchRegex, $batch)) {
            $err = 'Batch must be up to 3 digits.';

        } elseif (
            $emergency_name !== '' &&
            !preg_match($emergencyNameRegex, $emergency_name)
        ) {
            $err = 'Emergency Contact Person name is invalid.';

        } elseif (
            $emergency_phone !== '' &&
            !preg_match($emergencyPhoneRegex, $emergency_phone)
        ) {
            $err = 'Emergency phone must be up to 11 digits.';
        }
    }

    /* =========================
       IMAGE HANDLING
    ========================= */
    $uploadedTeam = null;
    $uploadedCaptain = null;

    $oldTeamImage = null;
    $oldCaptainImage = null;

    $newTeamImage = null;
    $newCaptainImage = null;

    $toDeleteAfter = [];

    if (!$err) {

        /* Load old images in edit mode */
        if ($action === 'update' && $reg_id) {

            $stmt = db()->prepare("
                SELECT team_image, captain_image
                FROM football_registrations
                WHERE id = ? AND event_id = ?
            ");

            $stmt->execute([$reg_id, $event_id]);

            $oldRow = $stmt->fetch() ?: [];

            $oldTeamImage = $oldRow['team_image'] ?? null;
            $oldCaptainImage = $oldRow['captain_image'] ?? null;
        }

        /* Team image */
        $uploadedTeam = admin_football_upload(
            'team_image',
            $uploadDir,
            $allowedMime,
            $maxSizeBytes,
            $err
        );

        if ($uploadedTeam) {

            $newTeamImage = $uploadedTeam;

            if ($oldTeamImage) {
                $toDeleteAfter[] = $oldTeamImage;
            }

        } elseif (!empty($_POST['remove_team_image'])) {

            if ($oldTeamImage) {
                $toDeleteAfter[] = $oldTeamImage;
            }

            $newTeamImage = null;

        } else {
            $newTeamImage = $oldTeamImage;
        }

        /* Captain image */
        if (!$err) {

            $uploadedCaptain = admin_football_upload(
                'captain_image',
                $uploadDir,
                $allowedMime,
                $maxSizeBytes,
                $err
            );

            if ($uploadedCaptain) {

                $newCaptainImage = $uploadedCaptain;

                if ($oldCaptainImage) {
                    $toDeleteAfter[] = $oldCaptainImage;
                }

            } elseif (!empty($_POST['remove_captain_image'])) {

                if ($oldCaptainImage) {
                    $toDeleteAfter[] = $oldCaptainImage;
                }

                $newCaptainImage = null;

            } else {
                $newCaptainImage = $oldCaptainImage;
            }
        }
    }

    /* =========================
       SAVE TO DATABASE
    ========================= */
    if (!$err) {

        try {

            /* ADD TEAM */
            if ($action === 'add') {

                $stmt = db()->prepare("
                    INSERT INTO football_registrations (
                        event_id, user_id,
                        player_name, email, student_id, department,
                        batch, gender, phone,
                        category, group_name, match_date, match_time, venue,
                        team_name, team_image,
                        captain_name, captain_sid, captain_phone, captain_image,
                        members_json, emergency_name, emergency_phone,
                        tshirt_size, jersey_size, experience
                    ) VALUES (
                        ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                    )
                ");

                $stmt->execute([
                    $event_id,
                    $player_name,
                    $email,
                    $student_id,
                    $department,
                    $batch,
                    $gender,
                    $phone,
                    $category,
                    $group_name,
                    $match_date ?: null,
                    $match_time ?: null,
                    $venue,
                    $team_name,
                    $newTeamImage,
                    $captain_name,
                    $captain_sid,
                    $captain_phone,
                    $newCaptainImage,
                    $members_json,
                    $emergency_name,
                    $emergency_phone,
                    $tshirt_size,
                    $jersey_size,
                    $experience
                ]);

                flash('ok', 'Team added successfully!');

            /* UPDATE TEAM */
            } elseif ($action === 'update' && $reg_id) {

                $stmt = db()->prepare("
                    UPDATE football_registrations SET
                        player_name = ?,
                        email = ?,
                        student_id = ?,
                        department = ?,
                        batch = ?,
                        gender = ?,
                        phone = ?,
                        category = ?,
                        group_name = ?,
                        match_date = ?,
                        match_time = ?,
                        venue = ?,
                        team_name = ?,
                        team_image = ?,
                        captain_name = ?,
                        captain_sid = ?,
                        captain_phone = ?,
                        captain_image = ?,
                        members_json = ?,
                        emergency_name = ?,
                        emergency_phone = ?,
                        tshirt_size = ?,
                        jersey_size = ?,
                        experience = ?
                    WHERE id = ? AND event_id = ?
                ");

                $stmt->execute([
                    $player_name,
                    $email,
                    $student_id,
                    $department,
                    $batch,
                    $gender,
                    $phone,
                    $category,
                    $group_name,
                    $match_date ?: null,
                    $match_time ?: null,
                    $venue,
                    $team_name,
                    $newTeamImage,
                    $captain_name,
                    $captain_sid,
                    $captain_phone,
                    $newCaptainImage,
                    $members_json,
                    $emergency_name,
                    $emergency_phone,
                    $tshirt_size,
                    $jersey_size,
                    $experience,
                    $reg_id,
                    $event_id
                ]);

                flash('ok', 'Team updated successfully!');
            }

            /* Delete old images after successful save */
            foreach ($toDeleteAfter as $img) {
                admin_football_delete($img, $uploadDir);
            }

            $redirectUrl = "admin_football.php?event_id=$event_id";
            if ($action === 'update') {
                $redirectUrl .= '&show_registered=1#registered-teams';
            }
            redirect($redirectUrl);

        } catch (PDOException $ex) {

            /* Remove newly uploaded files if database operation fails */
            if ($uploadedTeam) {
                admin_football_delete($uploadedTeam, $uploadDir);
            }

            if ($uploadedCaptain) {
                admin_football_delete($uploadedCaptain, $uploadDir);
            }

            $err = 'Error saving registration.';
        }
    }
}

/* =========================
   LOAD REGISTRATIONS
========================= */
$stmt = db()->prepare("
    SELECT *
    FROM football_registrations
    WHERE event_id = ?
    ORDER BY id DESC
");

$stmt->execute([$event_id]);
$registrations = $stmt->fetchAll();

/* =========================
   FORM VALUE HELPER
========================= */
$v = function ($key) use ($edit_data) {
    return (
        $edit_data &&
        isset($edit_data[$key])
    ) ? e($edit_data[$key]) : '';
};

/* =========================
   LOAD EXISTING MEMBERS
========================= */
$existing_members = [];

if ($edit_data && !empty($edit_data['members_json'])) {
    $existing_members = json_decode(
        $edit_data['members_json'],
        true
    ) ?: [];
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Admin - Manage Football</title>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
   
/* =========================================
   ULAB COLOR VARIABLES
========================================= */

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
    font-size: 20px;
    padding-bottom: 12px;
    border-bottom: none;
    line-height: 1.4;
}

/* =========================================
   SECTION TITLES
========================================= */

.section-title {
    font-size: 15px;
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
    font-size: 13px;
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

.add-registration-btn {
    display: block;
    width: 220px;
    margin: 10px auto 0;
    background: #111827;
    border: 2px solid #111827;
    color: #fff;
}

.add-registration-btn:hover {
    background: #000;
    border-color: #000;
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
        font-size: 20px;
    }

    .card {
        padding: 17px;
        border-radius: 10px;
    }

    .card h2 {
        font-size: 20px;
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
        font-size: 15px;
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
        font-size: 22px;
    }

    .card {
        padding: 14px;
        margin-bottom: 17px;
    }

    .card h2 {
        font-size: 20px;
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
        font-size: 15px;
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
            <span class="ico">⚽</span>
            Admin Panel: Manage Football
            <?= $edit_id ? '(Edit Mode)' : '' ?>
        </h1>

        <a href="dashboard.php">
            &larr; Back to Dashboard
        </a>
    </div>

    <!-- ALERTS -->
    <?php if ($m = flash('ok')): ?>
        <div class="alert alert-success"><?= e($m) ?></div>
    <?php endif; ?>

    <?php if ($err): ?>
        <div class="alert alert-danger"><?= e($err) ?></div>
    <?php endif; ?>

    <!-- EVENT SCHEDULE -->
    <div class="card">
        <h2>Event Schedule & Venue</h2>

        <form method="post" style="margin-top: 15px;">
            <?= csrf_field() ?>

            <input type="hidden" name="action" value="update_event">

            <div class="grid-2">

                <div class="form-group">
                    <label>Date & Time <span class="req">*</span></label>
                    <input
                        type="datetime-local"
                        name="start_time"
                        value="<?= e($formatted_start) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Venue</label>
                    <input
                        type="text"
                        name="venue"
                        value="<?= e($event_data['venue'] ?? '') ?>"
                        placeholder="e.g., Main Ground"
                    >
                </div>

            </div>

            <button type="submit" class="btn btn-success">
                Update Event Info
            </button>
        </form>
    </div>

    <!-- ADD / EDIT REGISTRATION -->
    <div class="card">

        <h2>
            <?= $edit_id ? 'Update Team Registration' : 'Add Team Manually' ?>
        </h2>

        <form method="post" enctype="multipart/form-data" style="margin-top: 15px;">

            <?= csrf_field() ?>

            <input type="hidden" name="action" value="<?= $edit_id ? 'update' : 'add' ?>">
            <input type="hidden" name="id" value="<?= $edit_id ?>">

            <!-- REPRESENTATIVE INFO -->
            <div class="section-title">01 — Representative Info</div>

            <div class="grid-2">

                <div class="form-group">
                    <label>Full Name <span class="req">*</span></label>
                    <input type="text" name="player_name" value="<?= $v('player_name') ?>" required>
                </div>

                <div class="form-group">
                    <label>Email <span class="req">*</span></label>
                    <input type="email" name="email" value="<?= $v('email') ?>" required>
                </div>

                <div class="form-group">
                    <label>Student ID <span class="req">*</span></label>
                    <input type="text" name="student_id" value="<?= $v('student_id') ?>" pattern="[0-9]{1,9}" maxlength="9" required>
                </div>

                <div class="form-group">
                    <label>Department <span class="req">*</span></label>
                    <input type="text" name="department" value="<?= $v('department') ?>" required>
                </div>

                <div class="form-group">
                    <label>Batch <span class="req">*</span></label>
                    <input type="text" name="batch" value="<?= $v('batch') ?>" pattern="[0-9]{1,3}" maxlength="3" required>
                </div>

                <div class="form-group">
                    <label>Gender <span class="req">*</span></label>

                    <select name="gender" required>
                        <option value="">Select</option>

                        <?php foreach (['Male', 'Female', 'Other'] as $g): ?>
                            <option value="<?= e($g) ?>" <?= $v('gender') == $g ? 'selected' : '' ?>>
                                <?= e($g) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="grid-column: span 2;">
                    <label>Phone <span class="req">*</span></label>
                    <input
                        type="text"
                        name="phone"
                        value="<?= $v('phone') ?>"
                        pattern="[0-9]{11}"
                        maxlength="11"
                        placeholder="01XXXXXXXXX"
                        required
                    >
                </div>

            </div>

            <!-- CATEGORY AND SCHEDULE -->
            <div class="section-title">02 — Category, Schedule & Venue</div>

            <div class="grid-2">

                <div class="form-group">
                    <label>Category <span class="req">*</span></label>

                    <select name="category" required>
                        <option value="">Select</option>

                        <?php foreach (["Men's Football", "Women's Football"] as $c): ?>
                            <option value="<?= e($c) ?>" <?= $v('category') == $c ? 'selected' : '' ?>>
                                <?= e($c) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Group <span class="req">*</span></label>

                    <select name="group_name" required>
                        <option value="">Select</option>

                        <?php foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $grp): ?>
                            <option value="<?= e($grp) ?>" <?= $v('group_name') == $grp ? 'selected' : '' ?>>
                                Group <?= e($grp) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Match Date</label>
                    <input type="date" name="match_date" value="<?= $v('match_date') ?>">
                </div>

                <div class="form-group">
                    <label>Match Time</label>
                    <input type="time" name="match_time" value="<?= $v('match_time') ?>">
                </div>

                <div class="form-group" style="grid-column: span 2;">
                    <label>Venue</label>
                    <input type="text" name="venue" value="<?= $v('venue') ?>" maxlength="255" placeholder="Ground / Stadium">
                </div>

            </div>

            <!-- TEAM AND CAPTAIN -->
            <div class="section-title">03 — Team & Captain</div>

            <div class="grid-2">

                <div class="form-group">
                    <label>Team Name <span class="req">*</span></label>
                    <input type="text" name="team_name" value="<?= $v('team_name') ?>" required>
                </div>

                <div class="form-group">
                    <label>Captain Name <span class="req">*</span></label>
                    <input type="text" name="captain_name" value="<?= $v('captain_name') ?>" required>
                </div>

                <div class="form-group">
                    <label>Captain Student ID <span class="req">*</span></label>
                    <input type="text" name="captain_sid" value="<?= $v('captain_sid') ?>" pattern="[0-9]{1,9}" maxlength="9" required>
                </div>

                <div class="form-group">
                    <label>Captain Phone <span class="req">*</span></label>
                    <input type="text" name="captain_phone" value="<?= $v('captain_phone') ?>" pattern="[0-9]{11}" maxlength="11" placeholder="01XXXXXXXXX" required>
                </div>

                <!-- TEAM LOGO -->
                <div class="form-group">

                    <label>
                        Team Logo
                        <span class="hint">(JPG/PNG/WEBP, max 2MB)</span>
                    </label>

                    <input
                        type="file"
                        name="team_image"
                        accept="image/jpeg,image/png,image/webp"
                        onchange="previewImage(this,'teamPreview')"
                    >

                    <div style="margin-top:8px;">

                        <?php if ($edit_data && !empty($edit_data['team_image'])): ?>

                            <img
                                id="teamPreview"
                                src="../<?= e($edit_data['team_image']) ?>"
                                class="img-preview-logo"
                                alt="Team"
                            >

                            <br>

                            <label class="remove-label">
                                <input type="checkbox" name="remove_team_image" value="1">
                                Remove logo
                            </label>

                        <?php else: ?>

                            <img
                                id="teamPreview"
                                src=""
                                class="img-preview-logo"
                                style="display:none;"
                                alt="Preview"
                            >

                        <?php endif; ?>

                    </div>
                </div>

                <!-- CAPTAIN PHOTO -->
                <div class="form-group">

                    <label>
                        Captain Photo
                        <span class="hint">(optional)</span>
                    </label>

                    <input
                        type="file"
                        name="captain_image"
                        accept="image/jpeg,image/png,image/webp"
                        onchange="previewImage(this,'captainPreview')"
                    >

                    <div style="margin-top:8px;">

                        <?php if ($edit_data && !empty($edit_data['captain_image'])): ?>

                            <img
                                id="captainPreview"
                                src="../<?= e($edit_data['captain_image']) ?>"
                                class="img-preview"
                                alt="Captain"
                            >

                            <br>

                            <label class="remove-label">
                                <input type="checkbox" name="remove_captain_image" value="1">
                                Remove photo
                            </label>

                        <?php else: ?>

                            <img
                                id="captainPreview"
                                src=""
                                class="img-preview"
                                style="display:none;"
                                alt="Preview"
                            >

                        <?php endif; ?>

                    </div>
                </div>

            </div>

            <!-- TEAM ROSTER -->
            <div class="section-title">
                <span>04 — Team Roster</span>

                <span class="member-badge">
                    Players:
                    <span id="member-count"><?= count($existing_members) ?></span>
                </span>
            </div>

            <button type="button" class="btn btn-add" onclick="addMemberRow()">
                + Add Player
            </button>

            <datalist id="football-roles">
                <option value="Goalkeeper">
                <option value="Defender">
                <option value="Midfielder">
                <option value="Forward">
            </datalist>

            <div id="members-container">

                <?php foreach ($existing_members as $idx => $m): ?>

                    <div class="member-row">

                        <div class="grid-5">

                            <span class="row-num"><?= $idx + 1 ?></span>

                            <input type="text" name="member_name[]" placeholder="Name" value="<?= e($m['name'] ?? '') ?>">

                            <input type="text" name="member_sid[]" placeholder="ID" pattern="[0-9]{1,9}" maxlength="9" value="<?= e($m['sid'] ?? '') ?>">

                            <input type="text" name="member_dept[]" placeholder="Dept" value="<?= e($m['dept'] ?? '') ?>">

                            <input type="text" name="member_role[]" list="football-roles" placeholder="Role" value="<?= e($m['role'] ?? '') ?>">

                            <input type="text" name="member_jersey[]" placeholder="Jersey" maxlength="4" value="<?= e($m['jersey'] ?? '') ?>">

                            <button type="button" class="remove-btn" onclick="removeMember(this)">
                                &times;
                            </button>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

            <!-- OPTIONAL INFORMATION -->
            <div class="section-title">05 — Optional Information</div>

            <div class="grid-2">

                <div class="form-group">
                    <label>Emergency Contact Person <span class="hint">(Name)</span></label>
                    <input
                        type="text"
                        name="emergency_name"
                        value="<?= $v('emergency_name') ?>"
                        placeholder="Contact person's name"
                    >
                </div>

                <div class="form-group">
                    <label>Emergency Phone <span class="hint">(Up to 11 digits)</span></label>
                    <input
                        type="text"
                        name="emergency_phone"
                        value="<?= $v('emergency_phone') ?>"
                        pattern="[0-9]{1,11}"
                        maxlength="11"
                        inputmode="numeric"
                        placeholder="01XXXXXXXXX"
                    >
                </div>

                <div class="form-group">
                    <label>T-Shirt Size</label>

                    <select name="tshirt_size">
                        <option value="">Select</option>

                        <?php foreach (['S', 'M', 'L', 'XL', 'XXL'] as $s): ?>
                            <option value="<?= e($s) ?>" <?= $v('tshirt_size') == $s ? 'selected' : '' ?>>
                                <?= e($s) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Jersey Size</label>

                    <select name="jersey_size">
                        <option value="">Select</option>

                        <?php foreach (['S', 'M', 'L', 'XL', 'XXL'] as $s): ?>
                            <option value="<?= e($s) ?>" <?= $v('jersey_size') == $s ? 'selected' : '' ?>>
                                <?= e($s) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="grid-column: span 2;">
                    <label>Playing Experience</label>
                    <textarea name="experience" rows="2"><?= $v('experience') ?></textarea>
                </div>

            </div>

            <!-- SUBMIT -->
            <button
                type="submit"
                class="btn add-registration-btn"
            >
                <?= $edit_id ? 'Update Registration' : 'Add Registration' ?>
            </button>

            <?php if ($edit_id): ?>

                <a
                    href="admin_football.php?event_id=<?= $event_id ?>&amp;show_registered=1#registered-teams"
                    class="btn btn-cancel"
                >
                    Cancel Edit
                </a>

            <?php endif; ?>

        </form>

    </div>


    <?php if (($_GET['show_registered'] ?? '') === '1'): ?>
    <!-- REGISTERED TEAMS TABLE -->
    <div class="card" id="registered-teams">

        <h2>Registered Teams & Players</h2>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Team & Captain</th>
                        <th>Group</th>
                        <th>Category</th>
                        <th>Members</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (!$registrations): ?>

                        <tr>
                            <td colspan="5" style="text-align:center; padding:30px;">
                                No teams registered yet.
                            </td>
                        </tr>

                    <?php endif; ?>

                    <?php foreach ($registrations as $reg):

                        $members = json_decode(
                            $reg['members_json'] ?? '[]',
                            true
                        ) ?: [];

                    ?>

                        <tr>

                            <!-- TEAM AND CAPTAIN -->
                            <td>

                                <div class="team-cell">

                                    <?php if (!empty($reg['team_image'])): ?>

                                        <img
                                            src="../<?= e($reg['team_image']) ?>"
                                            class="img-thumb-logo"
                                            alt="Logo"
                                        >

                                    <?php else: ?>

                                        <div class="img-ph-logo">⚽</div>

                                    <?php endif; ?>

                                    <div>

                                        <strong style="color:var(--ulab-blue); font-size:15px;">
                                            <?= e($reg['team_name']) ?>
                                        </strong>

                                        <br>

                                        <span style="font-size:12px; color:#64748B;">
                                            C: <?= e($reg['captain_name']) ?>
                                            (ID: <?= e($reg['captain_sid']) ?>)
                                        </span>

                                    </div>

                                    <?php if (!empty($reg['captain_image'])): ?>

                                        <img
                                            src="../<?= e($reg['captain_image']) ?>"
                                            class="img-thumb"
                                            alt="Captain"
                                        >

                                    <?php else: ?>

                                        <div class="img-ph">👤</div>

                                    <?php endif; ?>

                                </div>

                                <div style="font-size:12px; color:#64748B;">
                                    Rep: <?= e($reg['player_name']) ?>
                                    • <?= e($reg['department']) ?>
                                    • Batch <?= e($reg['batch']) ?>
                                </div>

                            </td>

                            <!-- GROUP -->
                            <td>
                                <span class="group-badge">
                                    <?= e($reg['group_name'] ?? '—') ?>
                                </span>
                            </td>

                            <!-- CATEGORY -->
                            <td>
                                <span class="cat-badge">
                                    <?= e($reg['category'] ?? '—') ?>
                                </span>
                            </td>

                            <!-- MEMBERS -->
                            <td>

                                <span
                                    class="members-pill"
                                    onclick="toggleMembers(<?= (int)$reg['id'] ?>)"
                                >
                                    <?= count($members) ?> Players ▾
                                </span>

                                <div class="member-list" id="members-<?= (int)$reg['id'] ?>">

                                    <?php if (empty($members)): ?>

                                        <span>No members.</span>

                                    <?php else: ?>

                                        <?php foreach ($members as $i => $m): ?>

                                            <div>
                                                <?= $i + 1 ?>.
                                                <strong><?= e($m['name'] ?? '') ?></strong>
                                                (ID: <?= e($m['sid'] ?? '') ?>)
                                                — <?= e($m['role'] ?? '') ?>

                                                <?= !empty($m['jersey'])
                                                    ? ' • #' . e($m['jersey'])
                                                    : '' ?>
                                            </div>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </div>

                            </td>

                            <!-- ACTIONS -->
                            <td>

                                <div style="display:flex; gap:6px; flex-wrap:wrap;">

                                    <a
                                        href="admin_football.php?event_id=<?= $event_id ?>&amp;edit_id=<?= (int)$reg['id'] ?>&amp;show_registered=1#registered-teams"
                                        class="btn btn-edit"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="post"
                                        onsubmit="return confirm('Delete this team?');"
                                        style="margin:0;"
                                    >

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="delete_id"
                                            value="<?= (int)$reg['id'] ?>"
                                        >

                                        <button type="submit" class="btn btn-danger">
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>
    <?php endif; ?>

</div>

<!-- =========================
     JAVASCRIPT
========================= -->
<script>
    /* Update roster player count and numbering */
    function updateCount() {
        const rows = document.querySelectorAll(
            '#members-container .member-row'
        );

        document.getElementById('member-count').textContent = rows.length;

        rows.forEach((r, i) => {
            const n = r.querySelector('.row-num');
            if (n) {
                n.textContent = i + 1;
            }
        });
    }

    /* Add new roster member */
    function addMemberRow() {
        const c = document.getElementById('members-container');
        const d = document.createElement('div');

        d.className = 'member-row';

        d.innerHTML = `
            <div class="grid-5">
                <span class="row-num"></span>

                <input type="text" name="member_name[]" placeholder="Name">

                <input
                    type="text"
                    name="member_sid[]"
                    placeholder="ID"
                    pattern="[0-9]{1,9}"
                    maxlength="9"
                >

                <input type="text" name="member_dept[]" placeholder="Dept">

                <input
                    type="text"
                    name="member_role[]"
                    list="football-roles"
                    placeholder="Role"
                >

                <input
                    type="text"
                    name="member_jersey[]"
                    placeholder="Jersey"
                    maxlength="4"
                >

                <button
                    type="button"
                    class="remove-btn"
                    onclick="removeMember(this)"
                >
                    &times;
                </button>
            </div>
        `;

        c.appendChild(d);
        updateCount();
    }

    /* Remove roster member */
    function removeMember(btn) {
        btn.closest('.member-row').remove();
        updateCount();
    }

    /* Toggle roster visibility */
    function toggleMembers(id) {
        const el = document.getElementById('members-' + id);

        if (el) {
            el.style.display =
                (el.style.display === 'block')
                ? 'none'
                : 'block';
        }
    }

    /* Image preview and validation */
    function previewImage(input, previewId) {
        const p = document.getElementById(previewId);
        const file = input.files && input.files[0];

        if (!file) return;

        const ok = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        if (!ok.includes(file.type)) {
            alert('Only JPG/PNG/WEBP allowed.');
            input.value = '';
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            alert('Max 2MB.');
            input.value = '';
            return;
        }

        const r = new FileReader();

        r.onload = e => {
            p.src = e.target.result;
            p.style.display = 'block';
        };

        r.readAsDataURL(file);
    }

    /* Initialize on page load */
    document.addEventListener('DOMContentLoaded', function () {
        updateCount();
    });
</script>

</body>
</html>