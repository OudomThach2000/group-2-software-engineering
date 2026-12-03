<?php
/**
 * Authentication & session helpers  (FR7, UC6, NFR3).  Owner: Sethouday Prum.
 *
 * The login module's interface for the rest of the system:
 *   current_user()    the logged-in user ['id','name','role'], or null
 *   require_role()    protects a page; sends anyone else to the login page
 *   attempt_login()   checks an email and password, returns the user or null
 *   login_user()      starts the session for a user who passed attempt_login()
 *   logout_user()     ends the session
 *   csrf_field()      the hidden token that every POST form includes (#11)
 *   reject_forged_post()  stops a POST without this session's token, before the page acts
 * Registration lives here too: validate_registration() and register_user().
 * Version.2 adds the login limit (#10: login_is_locked(), record_failed_login()) and email
 * activation (#8: register_and_send_link(), activate_account()).
 *
 * Pages depend only on these functions, never on how sessions or password hashes work.
 * attempt_login() and register_user() do not touch the session, so tests/auth_test.php
 * can check them without a browser.
 */
require_once __DIR__ . '/db.php';

/** Settings that may change, kept in one place (Section 8, parameterisation). */
const SESSION_TIMEOUT_SECONDS = 30 * 60;   // log out after 30 minutes without activity
const SESSION_FILE_SECONDS    = 8 * 60 * 60;   // keep a session's file (and its form token) this long
const MIN_PASSWORD_LENGTH     = 8;
const MAX_NAME_LENGTH         = 120;       // same as users.name
const MAX_EMAIL_LENGTH        = 190;       // same as users.email
const LOGIN_MAX_FAILURES      = 5;         // failed logins for one email before it is locked (#10)
const LOGIN_LOCK_MINUTES      = 15;        // how long failures count, and so how long a lock lasts (#10)
const ACTIVATION_HOURS        = 24;        // how long an activation link works (#8)
const ACTIVATION_LOG          = __DIR__ . '/../logs/notifications.log';   // where links are "sent" (#8)

/** Where each role lands after logging in. A new role means one new row. */
const ROLE_HOME = [
    'supervisor' => '/supervisor/triage.php',
    'staff'      => '/staff/issues.php',
    'resident'   => '/track.php',
];

/**
 * A valid hash of a password nobody uses. Checked when the email is unknown, so an
 * unknown email takes as long as a wrong password and accounts cannot be found by timing.
 */
const DUMMY_PASSWORD_HASH = '$2y$10$JeVoryPLSPqrCBI6WkbS7.2woXshvDTO4HlGVT/Wq/Zo1dRPL5Z.6';

/** Starts the session with a cookie scripts cannot read and other sites cannot send. */
function start_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');   // never accept a session id we did not create
    // PHP deletes idle session files after 24 minutes by default, which threw away the form
    // token of anyone slow to fill in a form (#11). Logged-in users still time out after
    // SESSION_TIMEOUT_SECONDS, because current_user() checks last_activity itself.
    ini_set('session.gc_maxlifetime', (string)SESSION_FILE_SECONDS);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** The logged-in user ['id','name','role'], or null. Ends a session that has been idle too long. */
function current_user(): ?array
{
    start_session();
    if (!isset($_SESSION['user'])) {
        return null;
    }
    if (time() - ($_SESSION['last_activity'] ?? 0) > SESSION_TIMEOUT_SECONDS) {
        logout_user();
        return null;
    }
    $_SESSION['last_activity'] = time();
    return $_SESSION['user'];
}

/** Redirect to login unless the current user has one of the given roles. */
function require_role(string ...$roles): void
{
    $u = current_user();
    if (!$u || !in_array($u['role'], $roles, true)) {
        header('Location: /login.php');
        exit;
    }
}

/** The page a user of this role goes to after logging in. Unknown roles go home. */
function home_for_role(string $role): string
{
    return ROLE_HOME[$role] ?? '/index.php';
}

/** Emails are compared without case or surrounding spaces. */
function normalise_email(string $email): string
{
    return mb_strtolower(trim($email));
}

/**
 * Checks the registration form (FR7). Names may be in any script, e.g. Khmer (NFR2).
 * Returns one message per field in error, e.g. ['email' => 'Enter a valid email address.'];
 * an empty array means the input is valid. Does not check whether the email is taken.
 */
function validate_registration(array $input): array
{
    $errors   = [];
    $name     = trim((string)($input['name'] ?? ''));
    $email    = normalise_email((string)($input['email'] ?? ''));
    $password = (string)($input['password'] ?? '');

    if ($name === '') {
        $errors['name'] = 'Please enter your name.';
    } elseif (mb_strlen($name) > MAX_NAME_LENGTH) {
        $errors['name'] = 'The name is too long (maximum ' . MAX_NAME_LENGTH . ' characters).';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (mb_strlen($email) > MAX_EMAIL_LENGTH) {
        $errors['email'] = 'The email address is too long.';
    }
    if (mb_strlen($password) < MIN_PASSWORD_LENGTH) {
        $errors['password'] = 'The password must be at least ' . MIN_PASSWORD_LENGTH . ' characters.';
    }
    return $errors;
}

/**
 * Creates a resident account and returns its id. Only the password hash is stored.
 * $input must already have passed validate_registration(). Returns null when the email
 * is already registered. A supervisor promotes staff later by changing the role.
 * The new account is inactive until its activation link is opened (#8).
 */
function register_user(PDO $pdo, array $input): ?int
{
    if (validate_registration($input)) {
        throw new InvalidArgumentException('register_user() was given input that failed validation.');
    }
    $email = normalise_email($input['email']);

    $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        password_hash($input['password'], PASSWORD_DEFAULT);   // as slow as a new account, so timing reveals nothing (#8)
        return null;
    }
    try {
        $pdo->prepare('INSERT INTO users (name, email, password_hash, active) VALUES (?, ?, ?, 0)')
            ->execute([trim($input['name']), $email, password_hash($input['password'], PASSWORD_DEFAULT)]);
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {   // someone registered the same email a moment ago
            return null;
        }
        throw $ex;
    }
    return (int)$pdo->lastInsertId();
}

/**
 * Checks an email and password. Returns the user ['id','name','role'], or null for an
 * unknown email, a wrong password, a locked email (#10) or an account that is not activated
 * yet (#8) alike, so the page cannot tell them apart.
 * Upgrades the stored hash when PHP's default hashing standard has changed.
 */
function attempt_login(PDO $pdo, string $email, string $password): ?array
{
    $email = normalise_email($email);
    if (login_is_locked($pdo, $email)) {
        password_verify($password, DUMMY_PASSWORD_HASH);   // a locked email takes as long as any attempt
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, name, role, password_hash, active FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if (!$row) {
        password_verify($password, DUMMY_PASSWORD_HASH);
        record_failed_login($pdo, $email);
        return null;
    }
    if (!password_verify($password, $row['password_hash'])) {
        record_failed_login($pdo, $email);
        return null;
    }
    if ((int)$row['active'] !== 1) {
        return null;   // #8: the right password, but the activation link has not been opened yet
    }
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
    }
    clear_failed_logins($pdo, $email);
    return ['id' => (int)$row['id'], 'name' => $row['name'], 'role' => $row['role']];
}

/*
 * Login limit (#10, NFR3). Every failed login is recorded against the email that was typed,
 * whether or not an account has it. When an email has LOGIN_MAX_FAILURES failures in the
 * last LOGIN_LOCK_MINUTES minutes, further attempts are refused, even with the right
 * password, until the oldest of them is that old. Refused attempts are not recorded, so a
 * lock always ends. A successful login clears the email's failures.
 */

/** Failed logins for this email in the last LOGIN_LOCK_MINUTES minutes. */
function failed_login_count(PDO $pdo, string $email): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts
                            WHERE email = ? AND attempted_at > NOW() - INTERVAL ' . (int)LOGIN_LOCK_MINUTES . ' MINUTE');
    $stmt->execute([normalise_email($email)]);
    return (int)$stmt->fetchColumn();
}

/** True when this email has too many recent failures, so login.php refuses the attempt. */
function login_is_locked(PDO $pdo, string $email): bool
{
    return failed_login_count($pdo, $email) >= LOGIN_MAX_FAILURES;
}

/** Records one failed login, and forgets failures older than a day so the table stays small. */
function record_failed_login(PDO $pdo, string $email): void
{
    $pdo->prepare('INSERT INTO login_attempts (email) VALUES (?)')->execute([normalise_email($email)]);
    $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
}

/** Forgets the failures of an email after a successful login. */
function clear_failed_logins(PDO $pdo, string $email): void
{
    $pdo->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([normalise_email($email)]);
}

/*
 * Email activation (#8, NFR3). register.php shows the same message whether or not the email
 * is registered, so the page no longer reveals who has an account. Proof of the email comes
 * from a link with a random token: only its SHA-256 hash is stored, it works once, and it
 * expires after ACTIVATION_HOURS. Version.2 has no mail server, so, like the issue
 * notifications, the link is written to app/logs/notifications.log.
 */

/** The id of an account that was registered but never activated, or null. */
function inactive_account_id(PDO $pdo, string $email): ?int
{
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND active = 0');
    $stmt->execute([normalise_email($email)]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int)$id;
}

/** Gives an inactive account a new activation token and returns it; the database keeps only its hash. */
function create_activation_token(PDO $pdo, int $userId): string
{
    $token = bin2hex(random_bytes(32));
    $pdo->prepare('UPDATE users SET activation_token_hash = ?,
                          activation_expires = NOW() + INTERVAL ' . (int)ACTIVATION_HOURS . ' HOUR
                    WHERE id = ? AND active = 0')
        ->execute([hash('sha256', $token), $userId]);
    return $token;
}

/** Activates the account behind $token once. False for a wrong, used or expired token. */
function activate_account(PDO $pdo, string $token): bool
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
        return false;
    }
    $stmt = $pdo->prepare('UPDATE users SET active = 1, activation_token_hash = NULL, activation_expires = NULL
                            WHERE activation_token_hash = ? AND active = 0 AND activation_expires > NOW()');
    $stmt->execute([hash('sha256', $token)]);
    return $stmt->rowCount() === 1;
}

/** The link that activates an account, on the site the visitor is using. */
function activation_url(string $token): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/activate.php?token=' . $token;
}

/** Stand-in for a mail provider: appends the activation link to the notification log. */
function send_activation_link(string $email, string $link): bool
{
    $dir = dirname(ACTIVATION_LOG);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        return false;
    }
    $line = sprintf("[%s] EMAIL to %s: Activate your account: %s\n", date('Y-m-d H:i:s'), $email, $link);
    return file_put_contents(ACTIVATION_LOG, $line, FILE_APPEND | LOCK_EX) !== false;
}

/**
 * What register.php does with valid input (#8). A new email gets an inactive account and an
 * activation link; an email that was registered but never activated gets a new link; an email
 * with an active account gets nothing. Nothing is returned, so the page shows the same message
 * in every case. $send(string $email, string $link) delivers the link.
 */
function register_and_send_link(PDO $pdo, array $input, callable $send): void
{
    $userId = register_user($pdo, $input) ?? inactive_account_id($pdo, $input['email']);
    if ($userId !== null) {
        $send(normalise_email($input['email']), activation_url(create_activation_token($pdo, $userId)));
    }
}

/** Starts the session for $user. A new session id is issued to prevent session fixation. */
function login_user(array $user): void
{
    start_session();
    session_regenerate_id(true);
    unset($_SESSION['csrf_token']);   // a token seen before logging in is not valid after it (#11)
    $_SESSION['user'] = ['id' => (int)$user['id'], 'name' => $user['name'], 'role' => $user['role']];
    $_SESSION['last_activity'] = time();
}

/** Ends the session and removes its cookie. */
function logout_user(): void
{
    start_session();
    $_SESSION = [];
    // If the page has already started its output the cookie cannot be removed, but the
    // session behind it is destroyed below, so the old cookie no longer logs anyone in.
    if (!headers_sent()) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'],
        ]);
    }
    session_destroy();
}

/*
 * Anti forgery token (#11, NFR3). Every POST form carries the token of the visitor's
 * session, and a page acts on a POST only when the token matches. Another website can make
 * a user's browser send one of our forms, but it cannot read the token, so such a request
 * is stopped. The session cookie is also SameSite=Lax; the token is the standard protection
 * on top of it.
 */
const CSRF_FIELD = 'csrf_token';

/** This session's token, made on first use: 64 hexadecimal characters. */
function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** The hidden input that every POST form includes. */
function csrf_field(): string
{
    return '<input type="hidden" name="' . CSRF_FIELD . '" value="' . htmlspecialchars(csrf_token()) . '">';
}

/** True only when $sent is this session's token. A session without a token accepts nothing. */
function csrf_token_is_valid(mixed $sent): bool
{
    start_session();
    $expected = $_SESSION['csrf_token'] ?? '';
    return $expected !== '' && is_string($sent) && hash_equals($expected, $sent);
}

/**
 * Called at the top of every page that handles a POST. A POST without this session's token
 * gets status 400 and a short message, and the page never acts on it. Other requests pass.
 */
function reject_forged_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || csrf_token_is_valid($_POST[CSRF_FIELD] ?? null)) {
        return;
    }
    http_response_code(400);
    require __DIR__ . '/header.php';
    echo '<h1>Please try again</h1>'
       . '<p class="error" role="alert">This form has expired or did not come from this site. '
       . 'Please go back, reload the page and send the form again.</p>';
    require __DIR__ . '/footer.php';
    exit;
}
