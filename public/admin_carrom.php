
<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_login();

// অ্যাডমিন চেক
$isAdmin = (($me['role_name'] ?? '') === 'admin' || ($me['user_id'] ?? -1) === 0 || isset($_SESSION['is_permanent_admin']));
if (!$isAdmin) {
    flash('err', 'Access Denied. Only Admins can manage registrations.');
    redirect('dashboard.php');
}

$event_id  = (int)($_GET['event_id'] ?? 3);
$err       = null;
$edit_id   = (int)($_GET['edit_id'] ?? 0);
$edit_data = null;

// ============ IMAGE UPLOAD CONFIG ============
$uploadDir = __DIR__ . '/../uploads/carrom/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$allowedMime = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

$maxSizeBytes = 2 * 1024 * 1024;

function carrom_handle_image_upload($fieldName, $uploadDir, $allowedMime, $maxSizeBytes, &$err)
{
    if (empty($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $file = $_FILES[$fieldName];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $err = 'Image upload failed (error code: ' . $file['error'] . ').';
        return null;
    }

    if ($file['size'] > $maxSizeBytes) {
        $err = 'Image size must be under 2MB.';
        return null;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!isset($allowedMime[$mime])) {
        $err = 'Only JPG, PNG, WEBP images are allowed.';
        return null;
    }

    $ext = $allowedMime[$mime];
    $newName = 'c_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = rtrim($uploadDir, '/') . '/' . $newName;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        $err = 'Could not save uploaded image.';
        return null;
    }

    return 'uploads/carrom/' . $newName;
}

function carrom_delete_old_image($relPath, $uploadDir)
{
    if (!$relPath) return;

    $full = __DIR__ . '/../' . ltrim($relPath, '/');
    $realFull = realpath($full);
    $realDir = realpath($uploadDir);

    if ($realFull && $realDir && strpos($realFull, $realDir) === 0 && is_file($realFull)) {
        @unlink($realFull);
    }
}

// ============ EVENT INFO ============
$stmt = db()->prepare("SELECT title, start_time, venue FROM events WHERE event_id = ?");
$stmt->execute([$event_id]);
$event_data = $stmt->fetch();

$formatted_start = $event_data && $event_data['start_time']
    ? date('Y-m-d\TH:i', strtotime($event_data['start_time']))
    : '';

// ============ UPDATE EVENT ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_event') {
    verify_csrf();

    $start_time = $_POST['start_time'] ?? '';
    $venue = trim($_POST['venue'] ?? '');

    if (empty($start_time)) {
        $err = 'Event Date & Time is required.';
    } else {
        try {
            $stmt = db()->prepare("UPDATE events SET start_time = ?, venue = ? WHERE event_id = ?");
            $stmt->execute([$start_time, $venue, $event_id]);

            flash('ok', 'Event Schedule & Venue updated successfully!');
            redirect("admin_carrom.php?event_id=$event_id");

        } catch (PDOException $ex) {
            $err = 'Error: ' . $ex->getMessage();
        }
    }
}

// ============ DELETE REGISTRATION ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    verify_csrf();

    $delete_id = (int)$_POST['delete_id'];

    $stmt = db()->prepare("SELECT player_image, partner_image FROM carrom_registrations WHERE id = ? AND event_id = ?");
    $stmt->execute([$delete_id, $event_id]);

    if ($row = $stmt->fetch()) {
        carrom_delete_old_image($row['player_image'] ?? null, $uploadDir);
        carrom_delete_old_image($row['partner_image'] ?? null, $uploadDir);
    }

    $stmt = db()->prepare("DELETE FROM carrom_registrations WHERE id = ?");
    $stmt->execute([$delete_id]);

    flash('ok', 'Registration deleted successfully.');
    redirect("admin_carrom.php?event_id=$event_id");
}

// ============ LOAD EDIT DATA ============
if ($edit_id) {
    $stmt = db()->prepare("SELECT * FROM carrom_registrations WHERE id = ? AND event_id = ?");
    $stmt->execute([$edit_id, $event_id]);

    $edit_data = $stmt->fetch();

    if (!$edit_data) {
        $edit_id = 0;
    }
}

// ============ ADD / UPDATE REGISTRATION ============
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['action']) &&
    in_array($_POST['action'], ['add', 'update'])
) {
    verify_csrf();

    $action = $_POST['action'];
    $reg_id = (int)($_POST['id'] ?? 0);

    $player_name = trim($_POST['player_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $student_id = trim($_POST['student_id'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $batch = trim($_POST['batch'] ?? '');
    $group_name = trim($_POST['group_name'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $category = trim($_POST['category'] ?? '');

    $p_name = $p_email = $p_sid = $p_dept = $p_batch = $p_phone = null;

    $isDoubles = in_array($category, [
        "Men's Doubles",
        "Women's Doubles",
        "Mixed Doubles"
    ]);

    if ($isDoubles) {
        $p_name = trim($_POST['partner_name'] ?? '');
        $p_email = trim($_POST['partner_email'] ?? '');
        $p_sid = trim($_POST['partner_student_id'] ?? '');
        $p_dept = trim($_POST['partner_department'] ?? '');
        $p_batch = trim($_POST['partner_batch'] ?? '');
        $p_phone = trim($_POST['partner_phone'] ?? '');

        if (empty($p_name) || empty($p_email) || empty($p_sid) || empty($p_dept) || empty($p_batch) || empty($p_phone)) {
            $err = 'Partner information is required for Doubles categories.';
        }
    }

    if (
        empty($player_name) ||
        empty($student_id) ||
        empty($department) ||
        empty($phone) ||
        empty($category) ||
        empty($group_name)
    ) {
        $err = 'Please fill all required fields.';
    }

    $phoneRegex = '/^\d{11}$/';
    $sidRegex = '/^\d{1,9}$/';
    $batchRegex = '/^\d{1,3}$/';
    $emergencyRegex = '/^\d{1,11}$/';

    if (!$err) {
        if (!preg_match($phoneRegex, $phone)) {
            $err = 'Player Phone Number must be exactly 11 digits.';
        } elseif ($isDoubles && !preg_match($phoneRegex, $p_phone)) {
            $err = 'Partner Phone Number must be exactly 11 digits.';
        } elseif (!empty($_POST['emergency_phone']) && !preg_match($emergencyRegex, $_POST['emergency_phone'])) {
            $err = 'Emergency Phone must be up to 11 digits.';
        } elseif (!empty($_POST['emergency_name']) && !preg_match($emergencyRegex, $_POST['emergency_name'])) {
            $err = 'Emergency Contact Person must be up to 11 digits.';
        } elseif (!preg_match($sidRegex, $student_id)) {
            $err = 'Player Student ID must be up to 9 digits.';
        } elseif ($isDoubles && !preg_match($sidRegex, $p_sid)) {
            $err = 'Partner Student ID must be up to 9 digits.';
        } elseif (!preg_match($batchRegex, $batch)) {
            $err = 'Player Batch must be up to 3 digits.';
        } elseif ($isDoubles && !preg_match($batchRegex, $p_batch)) {
            $err = 'Partner Batch must be up to 3 digits.';
        }
    }

    // ===== IMAGE UPLOAD LOGIC =====
    $newPlayerImage = null;
    $newPartnerImage = null;

    $uploadedPlayer = null;
    $uploadedPartner = null;

    $oldPlayerImage = null;
    $oldPartnerImage = null;

    $imagesToDeleteAfterSuccess = [];

    if (!$err) {

        if ($action === 'update' && $reg_id) {
            $stmt = db()->prepare("SELECT player_image, partner_image FROM carrom_registrations WHERE id = ? AND event_id = ?");
            $stmt->execute([$reg_id, $event_id]);

            $oldRow = $stmt->fetch() ?: [];

            $oldPlayerImage = $oldRow['player_image'] ?? null;
            $oldPartnerImage = $oldRow['partner_image'] ?? null;
        }

        $uploadedPlayer = carrom_handle_image_upload(
            'player_image',
            $uploadDir,
            $allowedMime,
            $maxSizeBytes,
            $err
        );

        if ($uploadedPlayer) {
            $newPlayerImage = $uploadedPlayer;

            if ($oldPlayerImage) {
                $imagesToDeleteAfterSuccess[] = $oldPlayerImage;
            }

        } elseif (!empty($_POST['remove_player_image'])) {
            $newPlayerImage = null;

            if ($oldPlayerImage) {
                $imagesToDeleteAfterSuccess[] = $oldPlayerImage;
            }

        } else {
            $newPlayerImage = $oldPlayerImage;
        }

        if ($isDoubles) {

            $uploadedPartner = carrom_handle_image_upload(
                'partner_image',
                $uploadDir,
                $allowedMime,
                $maxSizeBytes,
                $err
            );

            if ($uploadedPartner) {
                $newPartnerImage = $uploadedPartner;

                if ($oldPartnerImage) {
                    $imagesToDeleteAfterSuccess[] = $oldPartnerImage;
                }

            } elseif (!empty($_POST['remove_partner_image'])) {
                $newPartnerImage = null;

                if ($oldPartnerImage) {
                    $imagesToDeleteAfterSuccess[] = $oldPartnerImage;
                }

            } else {
                $newPartnerImage = $oldPartnerImage;
            }

        } else {

            if ($oldPartnerImage) {
                $imagesToDeleteAfterSuccess[] = $oldPartnerImage;
            }

            $newPartnerImage = null;
        }
    }

    if (!$err) {
        try {

            if ($action === 'add') {

                $stmt = db()->prepare("
                    INSERT INTO carrom_registrations (
                        event_id, user_id, player_name, email, student_id, department,
                        batch, group_name, gender, phone, category, player_image,
                        partner_name, partner_email, partner_student_id,
                        partner_department, partner_batch, partner_phone, partner_image,
                        emergency_name, emergency_phone, tshirt_size, experience
                    ) VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $event_id,
                    $player_name,
                    $email,
                    $student_id,
                    $department,
                    $batch,
                    $group_name,
                    $gender,
                    $phone,
                    $category,
                    $newPlayerImage,
                    $p_name,
                    $p_email,
                    $p_sid,
                    $p_dept,
                    $p_batch,
                    $p_phone,
                    $newPartnerImage,
                    trim($_POST['emergency_name'] ?? ''),
                    trim($_POST['emergency_phone'] ?? ''),
                    trim($_POST['tshirt_size'] ?? ''),
                    trim($_POST['experience'] ?? '')
                ]);

                flash('ok', 'Registration added manually successfully!');

            } elseif ($action === 'update' && $reg_id) {

                $stmt = db()->prepare("
                    UPDATE carrom_registrations SET
                        player_name=?, email=?, student_id=?, department=?,
                        batch=?, group_name=?, gender=?, phone=?, category=?,
                        player_image=?,
                        partner_name=?, partner_email=?, partner_student_id=?,
                        partner_department=?, partner_batch=?, partner_phone=?, partner_image=?,
                        emergency_name=?, emergency_phone=?, tshirt_size=?, experience=?
                    WHERE id = ? AND event_id = ?
                ");

                $stmt->execute([
                    $player_name,
                    $email,
                    $student_id,
                    $department,
                    $batch,
                    $group_name,
                    $gender,
                    $phone,
                    $category,
                    $newPlayerImage,
                    $p_name,
                    $p_email,
                    $p_sid,
                    $p_dept,
                    $p_batch,
                    $p_phone,
                    $newPartnerImage,
                    trim($_POST['emergency_name'] ?? ''),
                    trim($_POST['emergency_phone'] ?? ''),
                    trim($_POST['tshirt_size'] ?? ''),
                    trim($_POST['experience'] ?? ''),
                    $reg_id,
                    $event_id
                ]);

                flash('ok', 'Registration updated successfully!');

            } elseif ($action === 'update' && !$reg_id) {
                $err = 'Invalid registration ID for update.';
            }

            if (!$err) {

                foreach ($imagesToDeleteAfterSuccess as $oldImg) {
                    carrom_delete_old_image($oldImg, $uploadDir);
                }

                redirect("admin_carrom.php?event_id=$event_id");
            }

        } catch (PDOException $ex) {

            if ($uploadedPlayer) {
                carrom_delete_old_image($uploadedPlayer, $uploadDir);
            }

            if ($uploadedPartner) {
                carrom_delete_old_image($uploadedPartner, $uploadDir);
            }

            $err = 'Error: ' . $ex->getMessage();
        }
    }
}

// ============ LOAD ALL REGISTRATIONS ============
$stmt = db()->prepare("SELECT * FROM carrom_registrations WHERE event_id = ? ORDER BY created_at DESC");
$stmt->execute([$event_id]);

$registrations = $stmt->fetchAll();

$v = function($key) use ($edit_data) {
    return $edit_data && isset($edit_data[$key]) ? e($edit_data[$key]) : '';
};
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>Admin - Manage Carrom</title>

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
    font-family: 'Inter', Arial, sans-serif;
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
    font-family: inherit;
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

.img-thumb-placeholder {
    width: 44px;
    height: 44px;
    border: 2px solid var(--ulab-border);
    border-radius: 8px;
    background: var(--ulab-light-bg);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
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

</style>

</head>

<body>

<div class="container">

    <div class="logo-header">
        <img class="header-logo" src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg" alt="ULAB" title="ULAB">
    </div>

    <div class="header">
        <h1>
            <span class="ico">🎯</span>
            Admin Panel: Manage Carrom <?= $edit_id ? '(Edit Mode)' : '' ?>
        </h1>

        <a href="dashboard.php">
            &larr; Back to Dashboard
        </a>
    </div>

    <?php if ($m = flash('ok')): ?>
        <div class="alert alert-success"><?= e($m) ?></div>
    <?php endif; ?>

    <?php if ($err): ?>
        <div class="alert alert-danger"><?= e($err) ?></div>
    <?php endif; ?>

    <!-- Event Schedule & Venue -->
    <div class="card" style="border-color: #f59e0b;">

        <h2>Event Schedule & Venue</h2>

        <form method="post" style="margin-top: 15px;">

            <?= csrf_field() ?>

            <input type="hidden" name="action" value="update_event">

            <div class="grid-2">

                <div class="form-group">
                    <label>Date & Time <span class="req">*</span></label>
                    <input type="datetime-local" name="start_time" value="<?= e($formatted_start) ?>" required>
                </div>

                <div class="form-group">
                    <label>Venue / Location</label>
                    <input type="text" name="venue" value="<?= e($event_data['venue'] ?? '') ?>" placeholder="e.g., Indoor Court">
                </div>

            </div>

            <button type="submit" class="btn btn-success">
                Update Event Info
            </button>

        </form>
    </div>

    <!-- Add / Edit Registration -->
    <div class="card" style="<?= $edit_id ? 'border-color: #f59e0b;' : '' ?>">

        <h2><?= $edit_id ? 'Update Registration' : 'Add Player Manually' ?></h2>

        <form method="post" enctype="multipart/form-data" style="margin-top: 15px;">

            <?= csrf_field() ?>

            <input type="hidden" name="action" value="<?= $edit_id ? 'update' : 'add' ?>">
            <input type="hidden" name="id" value="<?= $edit_id ?>">

            <div class="section-title">01 — Player Information</div>

            <div class="grid-2">

                <div class="form-group">
                    <label>Full Name <span class="req">*</span></label>
                    <input type="text" name="player_name" value="<?= $v('player_name') ?>" required>
                </div>

                <div class="form-group">
                    <label>Email Address <span class="req">*</span></label>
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
                        <option value="Male" <?= $v('gender') == 'Male' ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= $v('gender') == 'Female' ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= $v('gender') == 'Other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Phone Number <span class="req">*</span></label>
                    <input type="text" name="phone" value="<?= $v('phone') ?>" pattern="[0-9]{11}" maxlength="11" placeholder="01XXXXXXXXX" required>
                </div>

                <!-- Player Photo -->
                <div class="form-group">

                    <label>
                        Player Photo
                        <small style="color:#94a3b8;">(JPG/PNG/WEBP, max 2MB)</small>
                    </label>

                    <input type="file" name="player_image" accept="image/jpeg,image/png,image/webp" onchange="previewImage(this, 'playerPreview')">

                    <div style="margin-top: 8px;">

                        <?php if ($edit_data && !empty($edit_data['player_image'])): ?>

                            <img id="playerPreview" src="../<?= e($edit_data['player_image']) ?>" class="img-preview" alt="Player">

                            <br>

                            <label class="remove-label">
                                <input type="checkbox" name="remove_player_image" value="1">
                                Remove current photo
                            </label>

                        <?php else: ?>

                            <img id="playerPreview" src="" class="img-preview" style="display:none;" alt="Preview">

                        <?php endif; ?>

                    </div>
                </div>

            </div>

            <div class="section-title">02 — Tournament Category & Group</div>

            <div class="grid-2">

                <div class="form-group">

                    <label>Category <span class="req">*</span></label>

                    <select name="category" id="categorySelect" required onchange="togglePartner()">

                        <option value="">Select Category</option>

                        <?php
                        $cats = [
                            "Men's Singles",
                            "Women's Singles",
                            "Men's Doubles",
                            "Women's Doubles",
                            "Mixed Doubles"
                        ];

                        foreach ($cats as $cat) {
                            $sel = $v('category') == $cat ? 'selected' : '';
                            echo "<option value=\"$cat\" $sel>$cat</option>";
                        }
                        ?>

                    </select>
                </div>

                <div class="form-group">

                    <label>Group <span class="req">*</span></label>

                    <select name="group_name" required>

                        <option value="">Select Group</option>

                        <?php
                        foreach (['A','B','C','D','E','F'] as $grp) {
                            $sel = $v('group_name') == $grp ? 'selected' : '';
                            echo "<option value=\"$grp\" $sel>Group $grp</option>";
                        }
                        ?>

                    </select>
                </div>

            </div>

            <!-- Partner Information -->
            <div id="partner-section">

                <div class="section-title" style="margin-top:0; color:#f59e0b;">
                    03 — Partner Information
                </div>

                <div class="grid-2">

                    <div class="form-group">
                        <label>Partner's Full Name <span class="req">*</span></label>
                        <input type="text" name="partner_name" id="p_name" value="<?= $v('partner_name') ?>">
                    </div>

                    <div class="form-group">
                        <label>Partner's Email Address <span class="req">*</span></label>
                        <input type="email" name="partner_email" id="p_email" value="<?= $v('partner_email') ?>">
                    </div>

                    <div class="form-group">
                        <label>Partner's Student ID <span class="req">*</span></label>
                        <input type="text" name="partner_student_id" id="p_sid" value="<?= $v('partner_student_id') ?>" pattern="[0-9]{1,9}" maxlength="9">
                    </div>

                    <div class="form-group">
                        <label>Partner's Department <span class="req">*</span></label>
                        <input type="text" name="partner_department" id="p_dept" value="<?= $v('partner_department') ?>">
                    </div>

                    <div class="form-group">
                        <label>Partner's Batch <span class="req">*</span></label>
                        <input type="text" name="partner_batch" id="p_batch" value="<?= $v('partner_batch') ?>" pattern="[0-9]{1,3}" maxlength="3">
                    </div>

                    <div class="form-group">
                        <label>Partner's Contact Number <span class="req">*</span></label>
                        <input type="text" name="partner_phone" id="p_phone" value="<?= $v('partner_phone') ?>" pattern="[0-9]{11}" maxlength="11" placeholder="01XXXXXXXXX">
                    </div>

                    <!-- Partner Photo -->
                    <div class="form-group" style="grid-column: span 2;">

                        <label>
                            Partner Photo
                            <small style="color:#94a3b8;">(optional, max 2MB)</small>
                        </label>

                        <input type="file" name="partner_image" accept="image/jpeg,image/png,image/webp" onchange="previewImage(this, 'partnerPreview')">

                        <div style="margin-top: 8px;">

                            <?php if ($edit_data && !empty($edit_data['partner_image'])): ?>

                                <img id="partnerPreview" src="../<?= e($edit_data['partner_image']) ?>" class="img-preview" alt="Partner">

                                <br>

                                <label class="remove-label">
                                    <input type="checkbox" name="remove_partner_image" value="1">
                                    Remove current photo
                                </label>

                            <?php else: ?>

                                <img id="partnerPreview" src="" class="img-preview" style="display:none;" alt="Preview">

                            <?php endif; ?>

                        </div>
                    </div>

                </div>
            </div>

            <!-- Optional Information -->
            <div class="section-title">04 — Optional Information</div>

            <div class="grid-2">

                <div class="form-group">
                    <label>Emergency Contact Person</label>
                    <input type="text" name="emergency_name" value="<?= $v('emergency_name') ?>" pattern="[0-9]{1,11}" maxlength="11" inputmode="numeric" placeholder="01XXXXXXXXX">
                </div>

                <div class="form-group">
                    <label>Emergency Phone Number</label>
                    <input type="text" name="emergency_phone" value="<?= $v('emergency_phone') ?>" pattern="[0-9]{1,11}" maxlength="11" inputmode="numeric" placeholder="01XXXXXXXXX">
                </div>

                <div class="form-group">

                    <label>T-Shirt Size</label>

                    <select name="tshirt_size">
                        <option value="">Select</option>

                        <?php
                        foreach (['S','M','L','XL','XXL'] as $size) {
                            $sel = $v('tshirt_size') == $size ? 'selected' : '';
                            echo "<option value=\"$size\" $sel>$size</option>";
                        }
                        ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Previous Playing Experience</label>
                    <textarea name="experience" rows="2" placeholder="Any prior carrom experience..."><?= $v('experience') ?></textarea>
                </div>

            </div>

            <button type="submit" class="btn add-registration-btn">
                <?= $edit_id ? 'Update Registration' : 'Add Registration' ?>
            </button>

            <?php if ($edit_id): ?>

                <a href="admin_carrom.php?event_id=<?= $event_id ?>" class="btn btn-cancel">
                    Cancel Edit
                </a>

            <?php endif; ?>

        </form>
    </div>
    <?php if (($_GET['show_registered'] ?? '') === '1'): ?>
    <!-- Registrations Table -->
    <div class="card">

        <h2>Registered Players</h2>

        <div class="table-wrapper">
        <table>

            <thead>
                <tr>
                    <th>Player Details</th>
                    <th>Group</th>
                    <th>Category</th>
                    <th>Contact</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

                <?php if (!$registrations): ?>

                    <tr>
                        <td colspan="5" style="text-align:center; color:#94a3b8;">
                            No registrations found.
                        </td>
                    </tr>

                <?php endif; ?>

                <?php foreach ($registrations as $reg): ?>

                    <tr>

                        <td>

                            <div style="display:flex; align-items:center; gap:10px;">

                                <?php if (!empty($reg['player_image'])): ?>

                                    <img src="../<?= e($reg['player_image']) ?>" alt="Player" class="img-thumb">

                                <?php else: ?>

                                    <div class="img-thumb-placeholder">🎯</div>

                                <?php endif; ?>

                                <div>

                                    <strong><?= e($reg['player_name']) ?></strong>

                                    <?php if (!empty($reg['partner_name'])): ?>
                                        <br>
                                        <span style="font-size:11px; color:#0071BA;">
                                            🤝 <?= e($reg['partner_name']) ?>
                                        </span>
                                    <?php endif; ?>

                                    <br>
                                    <span style="font-size:12px; color:#64748b;">
                                        SID: <?= e($reg['student_id']) ?>
                                    </span>

                                    <br>
                                    <span style="font-size:12px; color:#64748b;">
                                        Batch: <?= e($reg['batch']) ?>
                                    </span>

                                </div>

                            </div>

                        </td>

                        <td>
                            <span class="group-badge">
                                <?= e($reg['group_name']) ?>
                            </span>
                        </td>

                        <td>
                            <span class="cat-badge">
                                <?= e($reg['category']) ?>
                            </span>
                        </td>

                        <td>
                            <span style="font-size:12px; color:#243746;">
                                <?= e($reg['phone']) ?>
                            </span>
                        </td>

                        <td>

                            <div style="display:flex; gap:8px;">

                                <a href="admin_carrom.php?event_id=<?= $event_id ?>&edit_id=<?= $reg['id'] ?>" class="btn btn-edit">
                                    Edit
                                </a>

                                <form method="post" onsubmit="return confirm('Are you sure you want to delete this registration?');" style="margin:0;">

                                    <?= csrf_field() ?>

                                    <input type="hidden" name="delete_id" value="<?= $reg['id'] ?>">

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

<script>

    function togglePartner() {

        const cat = document.getElementById('categorySelect').value;
        const sec = document.getElementById('partner-section');

        const inputs = [
            'p_name',
            'p_email',
            'p_sid',
            'p_dept',
            'p_batch',
            'p_phone'
        ];

        if (cat.includes('Doubles')) {

            sec.style.display = 'block';

            inputs.forEach(id => {
                document.getElementById(id).required = true;
            });

        } else {

            sec.style.display = 'none';

            inputs.forEach(id => {
                document.getElementById(id).required = false;
            });

        }
    }

    function previewImage(input, previewId) {

        const preview = document.getElementById(previewId);

        if (input.files && input.files[0]) {

            const reader = new FileReader();

            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
            };

            reader.readAsDataURL(input.files[0]);
        }
    }

    document.addEventListener("DOMContentLoaded", function() {
        togglePartner();
    });

</script>

</body>
</html>
