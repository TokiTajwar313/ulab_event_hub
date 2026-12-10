<?php
require_once __DIR__ . '/../config/db.php';

function e(?string $s): string {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never {
    header('Location: ' . $url);
    exit;
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void {
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'])) {
        http_response_code(419); exit('Invalid CSRF token');
    }
}

function flash(string $key, ?string $msg = null): ?string {
    if ($msg !== null) { $_SESSION['flash'][$key] = $msg; return null; }
    $m = $_SESSION['flash'][$key] ?? null; unset($_SESSION['flash'][$key]); return $m;
}

function ensure_user_ban_schema(): void {
    static $checked = false;
    if ($checked) return;

    $columns = [];
    foreach (db()->query('SHOW COLUMNS FROM users')->fetchAll() as $column) {
        $columns[strtolower($column['Field'])] = true;
    }

    if (!isset($columns['banned_until'])) {
        db()->exec('ALTER TABLE users ADD COLUMN banned_until DATETIME NULL');
    }
    if (!isset($columns['ban_reason'])) {
        db()->exec('ALTER TABLE users ADD COLUMN ban_reason VARCHAR(255) NULL');
    }
    if (!isset($columns['student_id'])) {
        db()->exec('ALTER TABLE users ADD COLUMN student_id VARCHAR(9) NULL');
    }
    if (!isset($columns['phone'])) {
        db()->exec('ALTER TABLE users ADD COLUMN phone VARCHAR(14) NULL');
    }
    if (!isset($columns['profile_image'])) {
        db()->exec('ALTER TABLE users ADD COLUMN profile_image VARCHAR(255) NULL');
    }

    $checked = true;
}

function ensure_event_registration_window_schema(): void {
    static $checked = false;
    if ($checked) return;

    $columns = [];
    foreach (db()->query('SHOW COLUMNS FROM events')->fetchAll() as $column) {
        $columns[strtolower($column['Field'])] = true;
    }

    if (!isset($columns['registration_open_at'])) {
        db()->exec('ALTER TABLE events ADD COLUMN registration_open_at DATETIME NULL');
    }
    if (!isset($columns['registration_deadline'])) {
        db()->exec('ALTER TABLE events ADD COLUMN registration_deadline DATETIME NULL');
    }

    $checked = true;
}

function ensure_event_progress_schema(): void {
    static $checked = false;
    if ($checked) return;

    $columns = [];
    foreach (db()->query('SHOW COLUMNS FROM events')->fetchAll() as $column) {
        $columns[strtolower($column['Field'])] = true;
    }

    if (!isset($columns['progress_status'])) {
        db()->exec('ALTER TABLE events ADD COLUMN progress_status VARCHAR(20) NULL');
    }

    $checked = true;
}

function ensure_pending_sport_registration_schema(): void {
    static $checked = false;
    if ($checked) return;

    db()->exec("
        CREATE TABLE IF NOT EXISTS pending_sport_registrations (
            registration_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NOT NULL,
            sport VARCHAR(40) NOT NULL,
            player_name VARCHAR(150) NOT NULL,
            student_id VARCHAR(9) NOT NULL,
            department VARCHAR(120) NOT NULL,
            batch VARCHAR(3) NOT NULL,
            email VARCHAR(254) NOT NULL,
            phone VARCHAR(14) NOT NULL,
            category VARCHAR(100) NULL,
            registration_data LONGTEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (registration_id),
            KEY idx_pending_sport_status (status, sport)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $checked = true;
}

function registration_admin_sources(): array {
    return [
        'football_registrations' => ['id_column' => 'id', 'event_scoped' => true, 'sport' => 'Football'],
        'cricket_registrations' => ['id_column' => 'id', 'event_scoped' => true, 'sport' => 'Cricket'],
        'basketball_registrations' => ['id_column' => 'id', 'event_scoped' => true, 'sport' => 'Basketball'],
        'volleyball_registrations' => ['id_column' => 'id', 'event_scoped' => true, 'sport' => 'Volleyball'],
        'carrom_registrations' => ['id_column' => 'id', 'event_scoped' => true, 'sport' => 'Carrom'],
        'table_tennis_registrations' => ['id_column' => 'id', 'event_scoped' => true, 'sport' => 'Table Tennis'],
        'tournament_registrations' => ['id_column' => 'id', 'event_scoped' => true, 'sport' => 'Badminton'],
        'registrations' => ['id_column' => 'registration_id', 'event_scoped' => true, 'sport' => null],
        'pending_sport_registrations' => ['id_column' => 'registration_id', 'event_scoped' => false, 'sport' => null]
    ];
}

function event_registration_window_status(?string $opensAt, ?string $closesAt, ?int $now = null): string {
    if (!$opensAt || !$closesAt) return 'not_set';

    $openTimestamp = strtotime($opensAt);
    $closeTimestamp = strtotime($closesAt);
    if ($openTimestamp === false || $closeTimestamp === false || $openTimestamp >= $closeTimestamp) {
        return 'not_set';
    }

    $now = $now ?? time();
    if ($now < $openTimestamp) return 'upcoming';
    if ($now >= $closeTimestamp) return 'closed';
    return 'open';
}

function is_sports_registration_event(array $event): bool {
    $sports = ['Football', 'Volleyball', 'Basketball', 'Cricket', 'Carrom', 'Table Tennis', 'Badminton'];
    $category = strtolower(trim((string)($event['category_name'] ?? '')));

    if (in_array($category, ['sports', 'sports & games'], true)) return true;

    foreach ($sports as $sport) {
        if (event_matches_sport($event, $sport)) {
            return true;
        }
    }

    return false;
}

function event_matches_sport(array $event, string $sport): bool {
    $normalize = static function (string $value): string {
        return preg_replace('/[^a-z0-9]/i', '', strtolower($value)) ?? '';
    };

    $sportName = $normalize($sport);
    if ($sportName === '') return false;

    $category = $normalize((string)($event['category_name'] ?? ''));
    $title = $normalize((string)($event['title'] ?? ''));

    return strpos($category, $sportName) !== false || strpos($title, $sportName) !== false;
}

function event_registration_status(array $event, ?int $now = null): string {
    if (is_sports_registration_event($event)) {
        return event_registration_window_status(
            $event['registration_open_at'] ?? null,
            $event['registration_deadline'] ?? null,
            $now
        );
    }

    if (empty($event['registration_deadline'])) return 'open';

    $deadline = strtotime((string)$event['registration_deadline']);
    if ($deadline === false) return 'closed';

    return $deadline <= ($now ?? time()) ? 'closed' : 'open';
}

function ensure_password_reset_schema(): void {
    static $checked = false;
    if ($checked) return;

    db()->exec("
        CREATE TABLE IF NOT EXISTS password_resets (
            reset_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT NOT NULL,
            token_hash CHAR(64) NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            verified_at DATETIME NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (reset_id),
            UNIQUE KEY uq_password_resets_token (token_hash),
            KEY idx_password_resets_user (user_id),
            KEY idx_password_resets_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $columns = [];
    foreach (db()->query('SHOW COLUMNS FROM password_resets')->fetchAll() as $column) {
        $columns[strtolower($column['Field'])] = true;
    }
    $migratingResetRecords = !isset($columns['verified_at']) || !isset($columns['attempts']);
    if (!isset($columns['verified_at'])) {
        db()->exec('ALTER TABLE password_resets ADD COLUMN verified_at DATETIME NULL');
    }
    if (!isset($columns['attempts'])) {
        db()->exec('ALTER TABLE password_resets ADD COLUMN attempts TINYINT UNSIGNED NOT NULL DEFAULT 0');
    }
    if ($migratingResetRecords) {
        db()->exec('DELETE FROM password_resets');
    }

    $checked = true;
}

function current_user(): ?array {
    // Permanent Admin Check
    if (isset($_SESSION['is_permanent_admin']) && $_SESSION['is_permanent_admin'] === true) {
        return [
            'user_id'   => 0,
            'full_name' => 'System Admin',
            'role_name' => 'admin'
        ];
    }

    if (empty($_SESSION['user_id'])) return null;
    ensure_user_ban_schema();
    static $user = false;
    if ($user === false) {
        $stmt = db()->prepare('SELECT u.*, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND u.is_active = 1');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
    }

    if ($user && !empty($user['banned_until']) && strtotime($user['banned_until']) > time()) {
        unset($_SESSION['user_id']);
        return null;
    }

    return $user;
}

function require_login(): array {
    $u = current_user();
    if (!$u) redirect('/public/login.php');
    return $u;
}

function fmt_dt(?string $dt): string {
    return $dt ? date('M j, Y g:i A', strtotime($dt)) : '—';
}