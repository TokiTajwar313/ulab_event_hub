<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_login();
ensure_event_registration_window_schema();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');

verify_csrf();
$event_id = (int)($_POST['event_id'] ?? 0);

try {
    $stmt = db()->prepare("
        SELECT e.capacity, e.registration_open_at, e.registration_deadline, e.status,
               e.title, c.name AS category_name
        FROM events e
        LEFT JOIN categories c ON c.category_id = e.category_id
        WHERE e.event_id = ?
    ");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch();

    if (!$event || $event['status'] !== 'published') {
        flash('err', 'এই ইভেন্টটি এখন রেজিস্ট্রেশনের জন্য উপলভ্য নয়!');
        redirect('dashboard.php');
    }

    $windowStatus = event_registration_status($event);
    if ($windowStatus !== 'open') {
        $message = $windowStatus === 'upcoming'
            ? 'এই ইভেন্টের রেজিস্ট্রেশন এখনো শুরু হয়নি!'
            : ($windowStatus === 'not_set'
                ? 'এই ইভেন্টের রেজিস্ট্রেশন সময়সূচি Admin সেট করেননি!'
                : 'এই ইভেন্টের রেজিস্ট্রেশন সময় শেষ!');
        flash('err', $message);
        redirect('dashboard.php');
    }

    $capacity = (int)($event['capacity'] ?? 0);
    if ($capacity > 0) {
        $stmt = db()->prepare("SELECT COUNT(*) FROM registrations WHERE event_id = ? AND status = 'confirmed'");
        $stmt->execute([$event_id]);
        if ((int)$stmt->fetchColumn() >= $capacity) {
            flash('err', 'সব Available Seat পূর্ণ হয়েছে!');
            redirect('dashboard.php');
        }
    }

    $stmt = db()->prepare("INSERT INTO registrations (event_id, user_id) VALUES (?, ?)");
    $stmt->execute([$event_id, $me['user_id']]);
    flash('ok', 'সফলভাবে রেজিস্ট্রেশন সম্পন্ন হয়েছে!');
} catch (PDOException $ex) {
    if ($ex->errorInfo[1] === 1062) {
        flash('err', 'আপনি ইতিমধ্যে এই ইভেন্টে রেজিস্টার করেছেন!');
    } else {
        flash('err', 'রেজিস্ট্রেশন ব্যর্থ হয়েছে!');
    }
}

redirect('dashboard.php');
