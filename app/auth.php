<?php
/*
 * SELHOMES — staff authentication, sessions, roles and one-time tokens.
 * There is no public registration. Staff are invited by an admin (or the
 * first admin is created from the command line), set their own password
 * through a single-use link, then log in here.
 * AI contribution declaration (supplied estimate; not independently verified): AI 45%, Human 55%.
 * AI-assisted sections, reasons and implications: Assisted with authentication, password handling, session management and access control. Security testing remains necessary.
 * Human contribution (as reported): Defined staff roles, account restrictions and authentication requirements.
 */

declare(strict_types=1);

const SESSION_IDLE_SECONDS = 1800;      // 30 minutes without activity
const SESSION_ABSOLUTE_SECONDS = 28800; // 8 hours after login, whatever happens
const ACTIVATION_TTL = 86400;           // 24 hours
const RESET_TTL = 1800;                 // 30 minutes

const STAFF_ROLES = ['admin' => 'Administrator', 'property_manager' => 'Property manager', 'support' => 'Support'];

/** Server-side permission matrix. Menus use it too, but every controller checks it. */
const ROLE_PERMISSIONS = [
    'admin'            => ['overview', 'properties', 'publish', 'media', 'inquiries', 'payments', 'settings', 'staff', 'activity'],
    'property_manager' => ['overview', 'properties', 'publish', 'media', 'inquiries', 'payments'],
    'support'          => ['overview', 'inquiries'],
];

function preferred_password_algo(): string|int|null
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
}

function hash_password(string $password): string
{
    return password_hash($password, preferred_password_algo());
}

/** Password policy: 12+ characters, spaces allowed, length cap for the hash algorithm. */
function validate_new_password(string $password, string $confirm, array &$errors): void
{
    $maxBytes = preferred_password_algo() === PASSWORD_BCRYPT ? 72 : 1024;
    if (mb_strlen($password) < 12) {
        $errors['password'] = 'Use at least 12 characters. A passphrase of several words works well.';
    } elseif (strlen($password) > $maxBytes) {
        $errors['password'] = "Use at most $maxBytes bytes.";
    } elseif (!hash_equals($password, $confirm)) {
        $errors['password_confirm'] = 'The two passwords do not match.';
    }
}

/** The logged-in staff member, re-checked against the database on every request. */
function current_user(): ?array
{
    if (array_key_exists('selhomes_user', $GLOBALS)) {
        return $GLOBALS['selhomes_user'];
    }
    $GLOBALS['selhomes_user'] = null;
    if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_ACTIVE || empty($_SESSION['staff_id'])) {
        return null;
    }

    $now = time();
    $idle = $now - (int) ($_SESSION['last_activity'] ?? 0);
    $age = $now - (int) ($_SESSION['login_at'] ?? 0);
    if ($idle > SESSION_IDLE_SECONDS || $age > SESSION_ABSOLUTE_SECONDS) {
        end_staff_session();
        flash('info', 'Your session expired. Please log in again.');
        return null;
    }

    $staff = db_one(
        'SELECT id, email, display_name, role, status, session_version FROM staff WHERE id = ?',
        [(int) $_SESSION['staff_id']]
    );
    // Disabled accounts, role changes and password resets bump session_version,
    // which ends every existing session for that person.
    if ($staff === null || $staff['status'] !== 'active'
        || (int) $staff['session_version'] !== (int) ($_SESSION['session_version'] ?? -1)) {
        end_staff_session();
        return null;
    }

    $_SESSION['last_activity'] = $now;
    $staff['id'] = (int) $staff['id'];
    return $GLOBALS['selhomes_user'] = $staff;
}

function end_staff_session(): void
{
    unset($_SESSION['staff_id'], $_SESSION['session_version'], $_SESSION['login_at'], $_SESSION['last_activity']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    csrf_rotate();
    $GLOBALS['selhomes_user'] = null;
}

function logout_staff(): void
{
    $user = current_user();
    if ($user) {
        audit('logout', 'staff', $user['id'], 'success', $user['id']);
    }
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $params['path'], 'secure' => $params['secure'],
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_destroy();
    $GLOBALS['selhomes_user'] = null;
}

function can(string $permission, ?array $user = null): bool
{
    $user ??= current_user();
    return $user !== null && in_array($permission, ROLE_PERMISSIONS[$user['role']] ?? [], true);
}

/** Every admin page starts with this: login + permission, and private caching headers. */
function require_permission(string $permission): array
{
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    $user = current_user();
    if ($user === null) {
        redirect('login.php', ['next' => current_admin_path()]);
    }
    if (!can($permission, $user)) {
        audit('access_denied:' . $permission, null, null, 'denied', $user['id']);
        abort(403);
    }
    return $user;
}

function dummy_password_hash(): string
{
    static $hash = null;
    return $hash ??= password_hash('not-a-real-account-' . bin2hex(random_bytes(4)), preferred_password_algo());
}

/**
 * Check credentials. Unknown emails still run password_verify against a
 * dummy hash, so response time and message do not reveal which accounts exist.
 */
function attempt_login(string $email, string $password): bool
{
    $email = normalize_email($email);
    $ip = client_ip();
    foreach (['login_account' => $email, 'login_ip' => $ip] as $bucket => $id) {
        $wait = throttle_blocked_for($bucket, $id);
        if ($wait > 0) {
            audit('login_throttled', null, null, 'denied');
            abort(429, 'Too many login attempts. Please wait ' . ceil($wait / 60) . ' minute(s) and try again.', ['Retry-After' => (string) $wait]);
        }
    }

    $staff = db_one('SELECT id, password_hash, status, session_version FROM staff WHERE email = ?', [$email]);
    $hash = $staff['password_hash'] ?? null;
    $valid = password_verify($password, $hash ?? dummy_password_hash());

    if (!$valid || $staff === null || $hash === null || $staff['status'] !== 'active') {
        throttle_hit('login_account', $email);
        throttle_hit('login_ip', $ip);
        audit('login', 'staff', isset($staff['id']) ? (int) $staff['id'] : null, 'failure', isset($staff['id']) ? (int) $staff['id'] : null);
        return false;
    }

    if (password_needs_rehash($hash, preferred_password_algo())) {
        db_run('UPDATE staff SET password_hash = ? WHERE id = ?', [hash_password($password), $staff['id']]);
    }

    // New session ID on login prevents session fixation.
    session_regenerate_id(true);
    $_SESSION['staff_id'] = (int) $staff['id'];
    $_SESSION['session_version'] = (int) $staff['session_version'];
    $_SESSION['login_at'] = time();
    $_SESSION['last_activity'] = time();
    csrf_rotate();
    unset($GLOBALS['selhomes_user']);
    audit('login', 'staff', (int) $staff['id'], 'success', (int) $staff['id']);
    return true;
}

/** Re-check the logged-in user's password before sensitive staff/settings changes. */
function verify_current_password(array $user, mixed $password): bool
{
    if (!is_string($password) || $password === '') {
        return false;
    }
    $hash = db_value('SELECT password_hash FROM staff WHERE id = ?', [$user['id']]);
    return is_string($hash) && password_verify($password, $hash);
}

/* ---------- one-time activation / reset tokens ---------- */

/** Create a token; only its SHA-256 hash is stored. Older unused tokens are cancelled. */
function issue_staff_token(PDO $pdo, int $staffId, string $purpose): string
{
    $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $pdo->prepare('UPDATE staff_tokens SET used_at = UTC_TIMESTAMP() WHERE staff_id = ? AND purpose = ? AND used_at IS NULL')
        ->execute([$staffId, $purpose]);
    $ttl = $purpose === 'activate' ? ACTIVATION_TTL : RESET_TTL;
    $pdo->prepare('INSERT INTO staff_tokens (staff_id, purpose, token_hash, expires_at) VALUES (?, ?, ?, ?)')
        ->execute([$staffId, $purpose, hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + $ttl)]);
    return $token;
}

function find_valid_token(string $token, string $purpose): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{40,64}$/', $token)) {
        return null;
    }
    return db_one(
        'SELECT t.id, t.staff_id, s.email, s.display_name, s.status
           FROM staff_tokens t JOIN staff s ON s.id = t.staff_id
          WHERE t.token_hash = ? AND t.purpose = ? AND t.used_at IS NULL AND t.expires_at > UTC_TIMESTAMP()',
        [hash('sha256', $token), $purpose]
    );
}

/**
 * Use a token to set a password. Locks the token row so two simultaneous
 * requests cannot both succeed. Does NOT log the person in.
 */
function redeem_staff_token(string $token, string $purpose, string $password): bool
{
    return db_transaction(function (PDO $pdo) use ($token, $purpose, $password) {
        $stmt = $pdo->prepare(
            'SELECT t.id, t.staff_id, s.status FROM staff_tokens t JOIN staff s ON s.id = t.staff_id
              WHERE t.token_hash = ? AND t.purpose = ? AND t.used_at IS NULL AND t.expires_at > UTC_TIMESTAMP()
              FOR UPDATE'
        );
        $stmt->execute([hash('sha256', $token), $purpose]);
        $row = $stmt->fetch();
        $expectedStatus = $purpose === 'activate' ? 'invited' : 'active';
        if (!$row || $row['status'] !== $expectedStatus) {
            return false;
        }
        $pdo->prepare('UPDATE staff_tokens SET used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$row['id']]);
        $pdo->prepare(
            "UPDATE staff SET password_hash = ?, status = 'active', session_version = session_version + 1 WHERE id = ?"
        )->execute([hash_password($password), $row['staff_id']]);
        audit($purpose === 'activate' ? 'account_activated' : 'password_reset', 'staff', (int) $row['staff_id'], 'success', (int) $row['staff_id']);
        return true;
    });
}

/** Always behaves the same whether or not the email exists (no enumeration). */
function request_password_reset(string $email): void
{
    $email = normalize_email($email);
    throttle_or_fail('reset_ip', client_ip());
    throttle_or_fail('reset_account', $email);

    $staff = db_one("SELECT id, email, display_name FROM staff WHERE email = ? AND status = 'active'", [$email]);
    if ($staff === null) {
        password_verify('timing', dummy_password_hash());
        return;
    }
    $token = db_transaction(fn (PDO $pdo) => issue_staff_token($pdo, (int) $staff['id'], 'reset'));
    $link = absolute_url('reset.php', ['token' => $token]);
    mail_send(
        $staff['email'],
        'Reset your SELHOMES staff password',
        "Hello {$staff['display_name']},\n\nUse this link within 30 minutes to choose a new password:\n$link\n\nIf you did not ask for this, ignore this email; your password stays the same."
    );
    audit('password_reset_requested', 'staff', (int) $staff['id'], 'success', (int) $staff['id']);
}

/** Admin invites a staff member. Returns the activation link (shown only outside production). */
function invite_staff(string $email, string $name, string $role, int $invitedBy): string
{
    $token = db_transaction(function (PDO $pdo) use ($email, $name, $role) {
        $pdo->prepare("INSERT INTO staff (email, display_name, role, status) VALUES (?, ?, ?, 'invited')")
            ->execute([$email, $name, $role]);
        $id = (int) $pdo->lastInsertId();
        return [$id, issue_staff_token($pdo, $id, 'activate')];
    });
    [$staffId, $raw] = $token;
    $link = absolute_url('activate.php', ['token' => $raw]);
    if (config('MAIL_TRANSPORT') !== 'none') mail_send(
        $email,
        'Your SELHOMES staff account',
        "Hello $name,\n\nYou have been invited to the SELHOMES staff portal as " . STAFF_ROLES[$role] . ".\nSet your password within 24 hours using this single-use link:\n$link\n"
    );
    audit('staff_invited', 'staff', $staffId, 'success', $invitedBy);
    return $link;
}

/* ---------- staff administration (admin only) ---------- */

/**
 * Change a staff member's role or status. Locks every active admin row so
 * two simultaneous requests cannot remove the last active administrator.
 * Any change bumps session_version, ending that person's sessions at once.
 * Returns null on success or an error message.
 */
function update_staff_account(int $staffId, ?string $newRole, ?string $newStatus, int $actorId): ?string
{
    return db_transaction(function (PDO $pdo) use ($staffId, $newRole, $newStatus, $actorId) {
        $admins = $pdo->query("SELECT id FROM staff WHERE role = 'admin' AND status = 'active' FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
        $stmt = $pdo->prepare('SELECT id, role, status FROM staff WHERE id = ? FOR UPDATE');
        $stmt->execute([$staffId]);
        $target = $stmt->fetch();
        if (!$target) {
            throw new HttpError(404);
        }
        $role = $newRole ?? $target['role'];
        $status = $newStatus ?? $target['status'];
        $wasActiveAdmin = $target['role'] === 'admin' && $target['status'] === 'active';
        $staysActiveAdmin = $role === 'admin' && $status === 'active';
        if ($wasActiveAdmin && !$staysActiveAdmin && count($admins) <= 1) {
            return 'You cannot remove the last active administrator.';
        }
        if ($newStatus === 'active' && $target['status'] === 'invited') {
            return 'Invited staff become active by setting their own password.';
        }
        $pdo->prepare('UPDATE staff SET role = ?, status = ?, session_version = session_version + 1 WHERE id = ?')
            ->execute([$role, $status, $staffId]);
        audit('staff_updated:' . $role . '/' . $status, 'staff', $staffId, 'success', $actorId);
        return null;
    });
}

/** New activation link for someone who has not activated yet. */
function resend_invitation(int $staffId, int $actorId): ?string
{
    $staff = db_one("SELECT id, email, display_name, role FROM staff WHERE id = ? AND status = 'invited'", [$staffId]);
    if ($staff === null) {
        return null;
    }
    $token = db_transaction(fn (PDO $pdo) => issue_staff_token($pdo, $staffId, 'activate'));
    $link = absolute_url('activate.php', ['token' => $token]);
    if (config('MAIL_TRANSPORT') !== 'none') mail_send($staff['email'], 'Your SELHOMES staff account', "Hello {$staff['display_name']},\n\nHere is a new single-use link to set your password (valid 24 hours):\n$link\n");
    audit('staff_invite_resent', 'staff', $staffId, 'success', $actorId);
    return $link;
}
