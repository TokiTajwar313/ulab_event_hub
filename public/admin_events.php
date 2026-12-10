<?php
require_once __DIR__ . '/../includes/functions.php';

$me = require_login();
$isAdmin = (($me['role_name'] ?? '') === 'admin'
    || ($me['user_id'] ?? -1) === 0
    || isset($_SESSION['is_permanent_admin']));

if (!$isAdmin) {
    flash('err', 'Access denied. Only admins can manage events.');
    redirect('dashboard.php');
}

ensure_event_registration_window_schema();
ensure_event_progress_schema();

$err = null;
$success = flash('ok');
$categories = db()->query("SELECT category_id, name FROM categories ORDER BY name")->fetchAll();
$editId = (int)($_GET['edit_id'] ?? 0);
$editEvent = null;

if ($editId > 0) {
    $stmt = db()->prepare("SELECT * FROM events WHERE event_id = ?");
    $stmt->execute([$editId]);
    $editEvent = $stmt->fetch() ?: null;
    if (!$editEvent) {
        $err = 'The selected event could not be found.';
        $editId = 0;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action = $_POST['action'] ?? 'create';
    $postedEventId = (int)($_POST['event_id'] ?? 0);

    if ($action === 'delete') {
        if ($postedEventId <= 0) {
            $err = 'Invalid event selected for deletion.';
        } else {
            try {
                $referenceTables = db()->prepare("
                    SELECT DISTINCT TABLE_NAME
                    FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE()
                      AND COLUMN_NAME = 'event_id'
                      AND TABLE_NAME <> 'events'
                ");
                $referenceTables->execute();
                $hasRegistrations = false;

                foreach ($referenceTables->fetchAll(PDO::FETCH_COLUMN) as $tableName) {
                    if (!preg_match('/^[A-Za-z0-9_]+$/', $tableName)) {
                        continue;
                    }
                    $check = db()->prepare("SELECT 1 FROM `{$tableName}` WHERE event_id = ? LIMIT 1");
                    $check->execute([$postedEventId]);
                    if ($check->fetchColumn()) {
                        $hasRegistrations = true;
                        break;
                    }
                }

                if ($hasRegistrations) {
                    $err = 'This event has registrations or related records and cannot be deleted.';
                } else {
                    $stmt = db()->prepare("DELETE FROM events WHERE event_id = ?");
                    $stmt->execute([$postedEventId]);
                    flash('ok', 'Event deleted successfully.');
                    redirect('admin_recent_events.php');
                }
            } catch (PDOException $ex) {
                $err = 'Could not delete the event. It may have related records.';
            }
        }
    } elseif (!in_array($action, ['create', 'update'], true)) {
        $err = 'Invalid event action.';
    } else {
    $title = trim($_POST['title'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $startValue = trim($_POST['start_time'] ?? '');
    $openDateValue = trim($_POST['registration_open_date'] ?? '');
    $openTimeValue = trim($_POST['registration_open_time'] ?? '');
    $closeDateValue = trim($_POST['registration_close_date'] ?? '');
    $closeTimeValue = trim($_POST['registration_close_time'] ?? '');
    $openValue = $openDateValue !== '' && $openTimeValue !== '' ? $openDateValue . 'T' . $openTimeValue : '';
    $deadlineValue = $closeDateValue !== '' && $closeTimeValue !== '' ? $closeDateValue . 'T' . $closeTimeValue : '';
    $progressStatus = trim($_POST['progress_status'] ?? '');
    $openFieldsComplete = ($openDateValue === '' && $openTimeValue === '') || ($openDateValue !== '' && $openTimeValue !== '');
    $closeFieldsComplete = ($closeDateValue === '' && $closeTimeValue === '') || ($closeDateValue !== '' && $closeTimeValue !== '');
    $venue = trim($_POST['venue'] ?? '');
    $capacity = filter_var($_POST['capacity'] ?? null, FILTER_VALIDATE_INT);
    $description = trim($_POST['description'] ?? '');
    $organizer = trim($_POST['organizer'] ?? '');
    $eventImage = trim($_POST['event_image'] ?? '');
    $status = $_POST['status'] ?? 'draft';
    $featured = isset($_POST['featured']) ? 1 : 0;
    $categoryCheck = db()->prepare("SELECT name FROM categories WHERE category_id = ?");
    $categoryCheck->execute([$categoryId]);
    $categoryName = $categoryCheck->fetchColumn();
    $requiresRegistrationWindow = $categoryName !== false
        && is_sports_registration_event(['title' => $title, 'category_name' => $categoryName]);

    $start = DateTime::createFromFormat('Y-m-d\TH:i', $startValue);
    $startErrors = DateTime::getLastErrors();
    $startValid = $start && ($startErrors === false
        || ($startErrors['warning_count'] === 0 && $startErrors['error_count'] === 0));
    $registrationOpen = $openValue === ''
        ? null
        : DateTime::createFromFormat('Y-m-d\TH:i', $openValue);
    $openErrors = DateTime::getLastErrors();
    $openValid = $openFieldsComplete && ($openValue === '' || ($registrationOpen && ($openErrors === false
        || ($openErrors['warning_count'] === 0 && $openErrors['error_count'] === 0))));
    $deadline = $deadlineValue === ''
        ? null
        : DateTime::createFromFormat('Y-m-d\TH:i', $deadlineValue);
    $deadlineErrors = DateTime::getLastErrors();
    $deadlineValid = $closeFieldsComplete && ($deadlineValue === '' || ($deadline && ($deadlineErrors === false
        || ($deadlineErrors['warning_count'] === 0 && $deadlineErrors['error_count'] === 0))));

    if ($title === '' || $categoryId <= 0 || !$startValid || $venue === '' || $capacity === false || $capacity < 0) {
        $err = 'Please provide a valid title, category, date/time, venue and non-negative seat capacity.';
    } elseif (!$openValid || !$deadlineValid) {
        $err = 'Please enter valid registration date/time values.';
    } elseif ($requiresRegistrationWindow && (!$registrationOpen || !$deadline)) {
        $err = 'Please set a registration opening and closing time for this sports event.';
    } elseif ($requiresRegistrationWindow && !in_array($progressStatus, ['ongoing', 'finished'], true)) {
        $err = 'Please select a progress status for this sports event.';
    } elseif ($progressStatus !== '' && !in_array($progressStatus, ['ongoing', 'finished'], true)) {
        $err = 'Please select a valid event progress status.';
    } elseif ($registrationOpen && $deadline && $registrationOpen >= $deadline) {
        $err = 'Registration must open before it closes.';
    } elseif ($deadline && $deadline > $start) {
        $err = 'Registration must close before the event starts.';
    } elseif (!in_array($status, ['draft', 'published'], true)) {
        $err = 'Invalid event status.';
    } elseif ($eventImage !== '' && !preg_match('~^(https?://|/|uploads/)~i', $eventImage)) {
        $err = 'Banner must be an HTTP(S) URL or a path beginning with / or uploads/.';
    } else {
        if ($categoryName === false) {
            $err = 'Please select a valid category.';
        } else {
            try {
                $values = [
                    $title,
                    $categoryId,
                    $start->format('Y-m-d H:i:s'),
                    $venue,
                    $capacity,
                    $description,
                    $status,
                    $registrationOpen ? $registrationOpen->format('Y-m-d H:i:s') : null,
                    $deadline ? $deadline->format('Y-m-d H:i:s') : null,
                    $progressStatus !== '' ? $progressStatus : null,
                    $organizer ?: null,
                    $eventImage ?: null,
                    $featured
                ];

                if ($action === 'update' && $postedEventId > 0) {
                    $stmt = db()->prepare("
                        UPDATE events
                        SET title = ?, category_id = ?, start_time = ?, venue = ?, capacity = ?,
                            description = ?, status = ?, registration_open_at = ?, registration_deadline = ?, progress_status = ?, organizer = ?,
                            event_image = ?, featured = ?
                        WHERE event_id = ?
                    ");
                    $stmt->execute(array_merge($values, [$postedEventId]));
                    $message = 'Event updated successfully.';
                } else {
                    $stmt = db()->prepare("
                        INSERT INTO events (
                            title, category_id, start_time, venue, capacity, description,
                            status, registration_open_at, registration_deadline, progress_status, organizer, event_image, featured
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute($values);
                    $message = 'Event created successfully.';
                }

                flash('ok', $message);
                redirect('admin_events.php');
            } catch (PDOException $ex) {
                $err = $action === 'update'
                    ? 'Could not update the event. Please check the event fields and database schema.'
                    : 'Could not create the event. Please check the event fields and database schema.';
            }
        }
    }
    }
}

$old = static function (string $key): string {
    if (array_key_exists($key, $_POST)) {
        $value = $_POST[$key];
        return e(is_scalar($value) ? (string)$value : '');
    }

    global $editEvent;
    $dateTimeParts = [
        'registration_open_date' => ['registration_open_at', 'Y-m-d'],
        'registration_open_time' => ['registration_open_at', 'H:i'],
        'registration_close_date' => ['registration_deadline', 'Y-m-d'],
        'registration_close_time' => ['registration_deadline', 'H:i']
    ];
    if (isset($dateTimeParts[$key])) {
        [$field, $format] = $dateTimeParts[$key];
        $storedValue = $editEvent[$field] ?? '';
        $timestamp = $storedValue !== '' ? strtotime((string)$storedValue) : false;
        return $timestamp === false ? '' : e(date($format, $timestamp));
    }

    $value = $editEvent[$key] ?? '';
    if ($value !== '' && $key === 'start_time') {
        $value = date('Y-m-d\TH:i', strtotime($value));
    }
    return e(is_scalar($value) ? (string)$value : '');
};
$selectedCategory = (int)($_POST['category_id'] ?? ($editEvent['category_id'] ?? 0));
$selectedCategoryName = '';
foreach ($categories as $category) {
    if ((int)$category['category_id'] === $selectedCategory) {
        $selectedCategoryName = $category['name'];
        break;
    }
}
$registrationWindowRequired = is_sports_registration_event([
    'title' => (string)($_POST['title'] ?? ($editEvent['title'] ?? '')),
    'category_name' => $selectedCategoryName
]);
$selectedStatus = $_POST['status'] ?? ($editEvent['status'] ?? 'draft');
$selectedProgressStatus = $_POST['progress_status'] ?? ($editEvent['progress_status'] ?? '');
$featuredChecked = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? isset($_POST['featured'])
    : !empty($editEvent['featured']);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Events</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 60px 30px; background: #f4f7fb; color: #1e293b; font-family: Inter, system-ui, sans-serif; }
        .container { width: 100%; max-width: 1400px; margin: auto; }
        .header, .logo-header, .card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 36px; margin-bottom: 36px; box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08); }
        .logo-header { display: flex; align-items: center; min-height: 112px; }
        .header { display: flex; align-items: center; justify-content: space-between; gap: 14px; }
        .header-logo { height: 64px; width: auto; display: block; object-fit: contain; }
        h1, h2 { margin: 0; color: #1e293b; }
        h1 { font-size: 26px; }
        h2 { font-size: 24px; margin-bottom: 24px; }
        a { color: #2563eb; text-decoration: none; }
        nav { font-size: 16px; }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
        .field { min-width: 0; }
        .field.full { grid-column: 1 / -1; }
        .datetime-parts { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); gap: 8px; }
        .datetime-parts input { min-width: 0; }
        .subfield-label { display: block; margin: -2px 0 6px; color: #64748b; font-size: 12px; font-weight: 500; }
        label { display: block; margin-bottom: 8px; color: #475569; font-size: 15px; font-weight: 600; }
        input, select, textarea { width: 100%; padding: 13px 14px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #1e293b; font: inherit; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.12); }
        textarea { min-height: 120px; resize: vertical; }
        .checkbox { display: flex; align-items: center; gap: 9px; }
        .checkbox input { width: auto; }
        .button { display: inline-block; border: 0; border-radius: 8px; padding: 13px 20px; background: #2563eb; color: white; font: inherit; font-weight: 700; cursor: pointer; }
        .button:hover { background: #1d4ed8; }
        .button.danger { background: #b91c1c; }
        .button.danger:hover { background: #991b1b; }
        .actions { display: flex; align-items: center; gap: 8px; }
        .actions form { margin: 0; }
        .actions .button { padding: 7px 10px; font-size: 12px; }
        .alert { padding: 14px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert.error { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .alert.success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 13px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 14px; }
        th { color: #64748b; }
        @media (max-width: 640px) { body { padding: 24px 14px; } .grid { grid-template-columns: 1fr; } .field.full { grid-column: auto; } .header { align-items: flex-start; flex-direction: column; } .header-logo { height: 52px; } .table-wrap { overflow-x: auto; } table { min-width: 560px; } }
    </style>
</head>
<body>
<main class="container">
    <div class="logo-header">
        <img class="header-logo" src="https://ulab.edu.bd/sites/all/themes/sloth/logo.svg" alt="University of Liberal Arts Bangladesh" title="ULAB">
    </div>
    <header class="header">
        <h1><?= $editEvent ? 'Edit Event' : 'Create Event' ?></h1>
        <nav><a href="dashboard.php">Dashboard</a> · <a href="index.php">View Events</a></nav>
    </header>

    <?php if ($success): ?><div class="alert success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert error"><?= e($err) ?></div><?php endif; ?>

    <section class="card">
        <h2><?= $editEvent ? 'Update Event Information' : 'Event Information' ?></h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $editEvent ? 'update' : 'create' ?>">
            <?php if ($editEvent): ?>
                <input type="hidden" name="event_id" value="<?= (int)$editEvent['event_id'] ?>">
            <?php endif; ?>
            <div class="grid">
                <div class="field">
                    <label for="title">Event name *</label>
                    <input id="title" name="title" value="<?= $old('title') ?>" maxlength="255" required>
                </div>
                <div class="field">
                    <label for="category_id">Category *</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">Select category</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int)$category['category_id'] ?>" data-sports-category="<?= is_sports_registration_event(['category_name' => $category['name']]) ? 'true' : 'false' ?>" <?= $selectedCategory === (int)$category['category_id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="start_time">Event date & time *</label>
                    <input id="start_time" type="datetime-local" name="start_time" value="<?= $old('start_time') ?>" required>
                </div>
                <div class="field">
                    <label for="registration_open_date">Registration opens at <span class="registration-window-required"><?= $registrationWindowRequired ? '*' : '(Sports events only)' ?></span></label>
                    <div class="datetime-parts">
                        <div>
                            <span class="subfield-label">Date</span>
                            <input id="registration_open_date" type="date" name="registration_open_date" value="<?= $old('registration_open_date') ?>" aria-label="Registration opening date">
                        </div>
                        <div>
                            <span class="subfield-label">Time</span>
                            <input id="registration_open_time" type="time" name="registration_open_time" value="<?= $old('registration_open_time') ?>" aria-label="Registration opening time">
                        </div>
                    </div>
                </div>
                <div class="field">
                    <label for="registration_close_date">Registration closes at <span class="registration-window-required"><?= $registrationWindowRequired ? '*' : '(Sports events only)' ?></span></label>
                    <div class="datetime-parts">
                        <div>
                            <span class="subfield-label">Date</span>
                            <input id="registration_close_date" type="date" name="registration_close_date" value="<?= $old('registration_close_date') ?>" aria-label="Registration closing date">
                        </div>
                        <div>
                            <span class="subfield-label">Time</span>
                            <input id="registration_close_time" type="time" name="registration_close_time" value="<?= $old('registration_close_time') ?>" aria-label="Registration closing time">
                        </div>
                    </div>
                </div>
                <div class="field">
                    <label for="venue">Venue *</label>
                    <input id="venue" name="venue" value="<?= $old('venue') ?>" maxlength="255" required>
                </div>
                <div class="field">
                    <label for="capacity">Available seats *</label>
                    <input id="capacity" type="number" name="capacity" min="0" value="<?= $old('capacity') ?>" required>
                </div>
                <div class="field">
                    <label for="organizer">Organizer</label>
                    <input id="organizer" name="organizer" value="<?= $old('organizer') ?>" maxlength="255">
                </div>
                <div class="field">
                    <label for="event_image">Banner image URL or path</label>
                    <input id="event_image" name="event_image" value="<?= $old('event_image') ?>" placeholder="https://... or uploads/...">
                </div>
                <div class="field">
                    <label for="status">Publication status</label>
                    <select id="status" name="status">
                        <option value="draft" <?= $selectedStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                        <option value="published" <?= $selectedStatus === 'published' ? 'selected' : '' ?>>Published</option>
                    </select>
                </div>
                <div class="field">
                    <label for="progress_status">Sports progress status <span class="progress-status-required"><?= $registrationWindowRequired ? '*' : '(Sports events only)' ?></span></label>
                    <select id="progress_status" name="progress_status">
                        <option value="">Select status</option>
                        <option value="ongoing" <?= $selectedProgressStatus === 'ongoing' ? 'selected' : '' ?>>On going</option>
                        <option value="finished" <?= $selectedProgressStatus === 'finished' ? 'selected' : '' ?>>Finished</option>
                    </select>
                </div>
                <div class="field checkbox">
                    <input id="featured" type="checkbox" name="featured" value="1" <?= $featuredChecked ? 'checked' : '' ?>>
                    <label for="featured">Feature this event</label>
                </div>
                <div class="field full">
                    <label for="description">Description</label>
                    <textarea id="description" name="description"><?= $old('description') ?></textarea>
                </div>
            </div>
            <p>
                <button class="button" type="submit"><?= $editEvent ? 'Save Changes' : 'Create Event' ?></button>
                <?php if ($editEvent): ?>
                    <a href="admin_events.php">Cancel Edit</a>
                <?php endif; ?>
            </p>
        </form>
    </section>

</main>
<script>
const categorySelect = document.getElementById('category_id');
const eventTitleInput = document.getElementById('title');
const registrationOpenInputs = [
    document.getElementById('registration_open_date'),
    document.getElementById('registration_open_time')
];
const registrationCloseInputs = [
    document.getElementById('registration_close_date'),
    document.getElementById('registration_close_time')
];
const registrationWindowHints = document.querySelectorAll('.registration-window-required');
const progressStatusInput = document.getElementById('progress_status');
const progressStatusHint = document.querySelector('.progress-status-required');
const sportNames = ['football', 'volleyball', 'basketball', 'cricket', 'carrom', 'table tennis', 'badminton'];

function updateRegistrationWindowRequirement() {
    const selectedCategory = categorySelect.options[categorySelect.selectedIndex];
    const eventTitle = eventTitleInput.value.toLowerCase();
    const required = (selectedCategory && selectedCategory.dataset.sportsCategory === 'true')
        || sportNames.some(sport => eventTitle.includes(sport));
    registrationOpenInputs.concat(registrationCloseInputs).forEach(function (input) {
        input.required = required;
    });
    progressStatusInput.required = required;
    progressStatusHint.textContent = required ? '*' : '(Sports events only)';
    registrationWindowHints.forEach(function (hint) {
        hint.textContent = required ? '*' : '(Sports events only)';
    });
}

categorySelect.addEventListener('change', updateRegistrationWindowRequirement);
eventTitleInput.addEventListener('input', updateRegistrationWindowRequirement);
updateRegistrationWindowRequirement();
</script>
</body>
</html>
