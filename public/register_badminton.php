<?php
require_once __DIR__ . '/../includes/functions.php';
$me = require_login();
ensure_event_registration_window_schema();

// ব্লক অ্যাডমিন
if (isset($_SESSION['is_permanent_admin']) || $me['role_name'] === 'admin') {
    flash('err', 'Admins cannot register for tournaments.');
    redirect('dashboard.php');
}

// URL থেকে event_id নিন (যেমন: register_badminton.php?event_id=1)
$event_id = (int)($_GET['event_id'] ?? 0);
if ($event_id === 0) {
    flash('err', 'Invalid event.');
    redirect('index.php');
}

$err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    // Required Fields
    $student_id = trim($_POST['student_id'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $batch      = trim($_POST['batch'] ?? '');
    $gender     = trim($_POST['gender'] ?? '');
    $phone      = trim($_POST['phone'] ?? '');
    $category   = trim($_POST['category'] ?? '');
    
    // Optional Fields
    $tshirt_size = trim($_POST['tshirt_size'] ?? '');
    $experience  = trim($_POST['experience'] ?? '');
    $em_name     = trim($_POST['emergency_name'] ?? '');
    $em_relation = trim($_POST['emergency_relation'] ?? '');
    $em_phone    = trim($_POST['emergency_phone'] ?? '');

    // Partner Fields (Doubles)
    $p_name = $p_sid = $p_dept = $p_phone = null;
    $isDoubles = in_array($category, ['Men\'s Doubles', 'Women\'s Doubles', 'Mixed Doubles']);

    if ($isDoubles) {
        $p_name  = trim($_POST['partner_name'] ?? '');
        $p_sid   = trim($_POST['partner_student_id'] ?? '');
        $p_dept  = trim($_POST['partner_department'] ?? '');
        $p_phone = trim($_POST['partner_phone'] ?? '');

        if (empty($p_name) || empty($p_sid) || empty($p_dept) || empty($p_phone)) {
            $err = 'Partner information is required for Doubles categories.';
        }
    }

    if (!$err) {
        try {
            db()->beginTransaction();

            $eventStmt = db()->prepare("
                SELECT registration_open_at, registration_deadline, status
                FROM events
                WHERE event_id = ?
                FOR UPDATE
            ");
            $eventStmt->execute([$event_id]);
            $event = $eventStmt->fetch();
            $windowStatus = $event && $event['status'] === 'published'
                ? event_registration_window_status(
                    $event['registration_open_at'] ?? null,
                    $event['registration_deadline'] ?? null
                )
                : 'not_set';

            if ($windowStatus !== 'open') {
                db()->rollBack();
                $err = $windowStatus === 'upcoming'
                    ? 'Registration has not opened yet.'
                    : ($windowStatus === 'closed'
                        ? 'Registration has closed.'
                        : 'Registration window has not been set by Admin.');
            } else {
                // ১. মেইন 'registrations' টেবিলে ডেটা ঢুকানো (যাতে ড্যাশবোর্ডে দেখায়)
                $stmt = db()->prepare("INSERT INTO registrations (event_id, user_id, status) VALUES (?, ?, 'confirmed')");
                $stmt->execute([$event_id, $me['user_id']]);

                // ২. বিস্তারিত তথ্য 'tournament_registrations' টেবিলে ঢুকানো
                $stmt = db()->prepare("
                    INSERT INTO tournament_registrations (
                        event_id, user_id, student_id, department, batch, gender, phone, category,
                        partner_name, partner_student_id, partner_department, partner_phone,
                        emergency_name, emergency_relation, emergency_phone, tshirt_size, experience
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $event_id, $me['user_id'], $student_id, $department, $batch, $gender, $phone, $category,
                    $p_name, $p_sid, $p_dept, $p_phone,
                    $em_name, $em_relation, $em_phone, $tshirt_size, $experience
                ]);

                db()->commit();
                flash('ok', 'Successfully registered for the tournament!');
                redirect('dashboard.php');
            }

        } catch (PDOException $ex) {
            if (db()->inTransaction()) db()->rollBack();
            if ($ex->errorInfo[1] === 1062) {
                $err = 'You are already registered for this tournament.';
            } else {
                $err = 'Registration failed: ' . $ex->getMessage();
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Badminton Registration</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', sans-serif; background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%); color: #e2e8f0; min-height: 100vh; padding: 40px 20px; }
        .container { max-width: 800px; margin: 0 auto; background: rgba(30, 41, 59, 0.7); backdrop-filter: blur(12px); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 16px; padding: 40px; box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.5); }
        
        h1 { font-size: 24px; color: #fff; margin-bottom: 10px; border-bottom: 2px solid #38bdf8; padding-bottom: 10px; display: inline-block; }
        .subtitle { color: #94a3b8; font-size: 14px; margin-bottom: 30px; }
        
        .section-title { font-size: 16px; font-weight: 700; color: #38bdf8; margin: 30px 0 15px; border-bottom: 1px solid #334155; padding-bottom: 5px; }
        .section-title span { color: #64748b; font-size: 12px; margin-left: 10px; font-weight: 400; }
        
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
        .form-group { margin-bottom: 15px; }
        label { display: block; font-size: 13px; color: #cbd5e1; margin-bottom: 5px; }
        .req { color: #ef4444; }
        
        input, select, textarea { width: 100%; padding: 10px 14px; border-radius: 8px; border: 1px solid #334155; background: #0f172a; color: #f8fafc; font-size: 14px; font-family: 'Inter', sans-serif; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #38bdf8; box-shadow: 0 0 0 2px rgba(56, 189, 248, 0.2); }
        input:disabled { background: #1e293b; color: #64748b; cursor: not-allowed; }
        
        .checkbox-group { display: flex; align-items: flex-start; gap: 10px; margin-bottom: 10px; }
        .checkbox-group input { width: 16px; height: 16px; margin-top: 3px; cursor: pointer; }
        .checkbox-group label { font-size: 14px; color: #e2e8f0; cursor: pointer; margin-bottom: 0; }
        
        .btn-submit { width: 100%; padding: 15px; background: #38bdf8; color: #0f172a; font-weight: 700; font-size: 16px; border: none; border-radius: 8px; cursor: pointer; margin-top: 30px; transition: background 0.2s; }
        .btn-submit:hover { background: #0ea5e9; }
        
        .error-msg { background: rgba(239, 68, 68, 0.15); border-left: 4px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 6px; margin-bottom: 20px; font-size: 14px; }
        #partner-section { display: none; background: rgba(56, 189, 248, 0.05); padding: 15px; border-radius: 8px; border: 1px dashed #38bdf8; margin-top: 15px; }
    </style>
</head>
<body>

<div class="container">
    <h1>Badminton Tournament Registration</h1>
    <p class="subtitle">Please fill out the form below to participate.</p>

    <?php if ($err): ?>
        <div class="error-msg"><?= e($err) ?></div>
    <?php endif; ?>

    <form method="post">
        <?= csrf_field() ?>
        
        <!-- 01 Player Information -->
        <div class="section-title">01 — Player Information <span>খেলোয়াড়ের ব্যক্তিগত তথ্য</span></div>
        <div class="grid-2">
            <div class="form-group">
                <label>Full Name <span class="req">*</span></label>
                <input type="text" name="full_name" value="<?= e($me['full_name']) ?>" disabled>
            </div>
            <div class="form-group">
                <label>Student ID <span class="req">*</span></label>
                <input type="text" name="student_id" value="<?= e($me['student_id'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Department <span class="req">*</span></label>
                <input type="text" name="department" value="<?= e($me['department'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Batch <span class="req">*</span></label>
                <input type="text" name="batch" placeholder="e.g. 2021-22" required>
            </div>
            <div class="form-group">
                <label>Gender <span class="req">*</span></label>
                <select name="gender" required>
                    <option value="">Select Gender</option>
                    <option value="Male">Male</option>
                    <option value="Female">Female</option>
                    <option value="Other">Other</option>
                </select>
            </div>
        </div>

        <!-- 02 Contact Information -->
        <div class="section-title">02 — Contact Information <span>যোগাযোগের তথ্য</span></div>
        <div class="grid-2">
            <div class="form-group">
                <label>Email Address <span class="req">*</span></label>
                <input type="email" name="email" value="<?= e($me['email'] ?? '') ?>" disabled>
            </div>
            <div class="form-group">
                <label>Phone Number <span class="req">*</span></label>
                <input type="text" name="phone" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" placeholder="01XXXXXXXXX" required>
            </div>
        </div>

        <!-- 03 Tournament Category -->
        <div class="section-title">03 — Tournament Category <span>যে ক্যাটাগরিতে অংশগ্রহণ করবে</span></div>
        <div class="form-group">
            <label>Category <span class="req">*</span></label>
            <select name="category" id="tournamentCategory" required onchange="togglePartnerSection()">
                <option value="">Select Category</option>
                <option value="Men's Singles">Men's Singles</option>
                <option value="Women's Singles">Women's Singles</option>
                <option value="Men's Doubles">Men's Doubles</option>
                <option value="Women's Doubles">Women's Doubles</option>
                <option value="Mixed Doubles">Mixed Doubles</option>
            </select>
        </div>

        <!-- 04 Partner Information -->
        <div id="partner-section">
            <div class="section-title" style="margin-top:0; color:#38bdf8;">04 — Partner Information <span class="req">(Required for Doubles)</span></div>
            <div class="grid-2">
                <div class="form-group">
                    <label>Partner's Full Name <span class="req">*</span></label>
                    <input type="text" name="partner_name" id="p_name">
                </div>
                <div class="form-group">
                    <label>Partner's Student ID <span class="req">*</span></label>
                    <input type="text" name="partner_student_id" id="p_sid">
                </div>
                <div class="form-group">
                    <label>Partner's Department <span class="req">*</span></label>
                    <input type="text" name="partner_department" id="p_dept">
                </div>
                <div class="form-group">
                    <label>Partner's Contact Number <span class="req">*</span></label>
                    <input type="text" name="partner_phone" id="p_phone">
                </div>
            </div>
        </div>

        <!-- 05 Emergency Contact (Optional) -->
        <div class="section-title">05 — Emergency Contact <span>জরুরি প্রয়োজনে যোগাযোগ (Optional)</span></div>
        <div class="grid-2">
            <div class="form-group">
                <label>Contact Person Name</label>
                <input type="text" name="emergency_name">
            </div>
            <div class="form-group">
                <label>Relationship with Player</label>
                <input type="text" name="emergency_relation" placeholder="e.g. Father, Brother">
            </div>
            <div class="form-group">
                <label>Emergency Phone Number</label>
                <input type="text" name="emergency_phone">
            </div>
        </div>

        <!-- Additional Info (Optional) -->
        <div class="section-title">Additional Information <span>(Optional)</span></div>
        <div class="grid-2">
            <div class="form-group">
                <label>T-shirt Size</label>
                <select name="tshirt_size">
                    <option value="">Select Size</option>
                    <option value="S">S</option>
                    <option value="M">M</option>
                    <option value="L">L</option>
                    <option value="XL">XL</option>
                    <option value="XXL">XXL</option>
                </select>
            </div>
            <div class="form-group">
                <label>Previous Experience (if any)</label>
                <textarea name="experience" rows="1" placeholder="Briefly mention..."></textarea>
            </div>
        </div>

        <!-- 06 Declaration -->
        <div class="section-title">06 — Declaration & Consent <span>নিয়মাবলীর সম্মতি</span></div>
        <div class="checkbox-group">
            <input type="checkbox" id="dec1" required>
            <label for="dec1">I agree to follow the tournament rules and regulations. <span class="req">*</span></label>
        </div>
        <div class="checkbox-group">
            <input type="checkbox" id="dec2" required>
            <label for="dec2">I confirm that the information provided is accurate. <span class="req">*</span></label>
        </div>
        <div class="checkbox-group">
            <input type="checkbox" id="dec3" required>
            <label for="dec3">I agree to the organizer's decisions regarding tournament management. <span class="req">*</span></label>
        </div>

        <button type="submit" class="btn-submit">Confirm Registration</button>
    </form>
</div>

<script>
    function togglePartnerSection() {
        const category = document.getElementById('tournamentCategory').value;
        const partnerSection = document.getElementById('partner-section');
        const partnerInputs = ['p_name', 'p_sid', 'p_dept', 'p_phone'];

        if (category.includes('Doubles')) {
            partnerSection.style.display = 'block';
            partnerInputs.forEach(id => document.getElementById(id).required = true);
        } else {
            partnerSection.style.display = 'none';
            partnerInputs.forEach(id => {
                document.getElementById(id).required = false;
                document.getElementById(id).value = ''; // Clear fields if switching back to Singles
            });
        }
    }
</script>
</body>
</html>