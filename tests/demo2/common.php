<?php
/**
 * Shared helpers for the Demo 2 checks in this folder (proposal 9.2 and 9.3; NFR1, NFR4, NFR5).
 * Added by Pichponleur Pen for Version.2 (#30).
 *
 * The checks use a running copy of the system over HTTP, as a browser does, and read the
 * database directly to check the results. Start the site first, from the project root:
 *     php -S localhost:8000 -t app/public
 * (or use XAMPP), and give its address as an argument if it is not http://localhost:8000.
 * Run the checks from the same copy of the project that the site serves, on a copy of the data:
 * afterwards, import db/schema.sql and db/seed.sql again, because the unit tests expect exactly
 * the sample data.
 *
 * The checks never use the demo accounts. They make their own supervisor and field workers
 * (emails ending in @demo2.example) and give them a new random password at each run, which is
 * kept in memory only.
 */
require_once __DIR__ . '/../../app/includes/db.php';
require_once __DIR__ . '/../../app/src/issues.php';
require_once __DIR__ . '/../../app/src/notify.php';      // STATUS_MESSAGES, the wording of the tracking page
require_once __DIR__ . '/../../app/src/dashboard.php';   // OPEN_STATUSES

const DEMO2_DOMAIN  = 'demo2.example';
const DEMO2_WORKERS = 3;
const DEMO2_MARK    = 'Demo 2 sample issue';   // the start of every sample description

/** The site address: the first argument that starts with http, or http://localhost:8000. */
function demo2_base_url(array $argv): string
{
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('#^https?://#', $arg)) {
            return rtrim($arg, '/');
        }
    }
    return 'http://localhost:8000';
}

/** The first argument that is a whole number, or $default. */
function demo2_number_arg(array $argv, int $default, int $position = 0): int
{
    $numbers = array_values(array_filter(array_slice($argv, 1), 'ctype_digit'));
    return isset($numbers[$position]) ? (int)$numbers[$position] : $default;
}

/** A new random password, kept in memory only. */
function demo2_password(): string
{
    return bin2hex(random_bytes(12));
}

/**
 * Makes sure the Demo 2 supervisor and field workers exist and gives them all $password.
 * Returns ['supervisor' => ['id' => .., 'email' => ..], 'workers' => [['id' => .., 'email' => ..], ...]].
 */
function demo2_accounts(PDO $pdo, string $password): array
{
    $people = [['supervisor', 'supervisor@' . DEMO2_DOMAIN, 'Demo2 Supervisor']];
    for ($i = 1; $i <= DEMO2_WORKERS; $i++) {
        $people[] = ['staff', "worker$i@" . DEMO2_DOMAIN, "Demo2 Worker $i"];
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $find = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $accounts = ['supervisor' => null, 'workers' => []];
    foreach ($people as [$role, $email, $name]) {
        $find->execute([$email]);
        $id = $find->fetchColumn();
        if ($id === false) {
            $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)')
                ->execute([$name, $email, $hash, $role]);
            $id = $pdo->lastInsertId();
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $id]);
        }
        $account = ['id' => (int)$id, 'email' => $email];
        if ($role === 'supervisor') {
            $accounts['supervisor'] = $account;
        } else {
            $accounts['workers'][] = $account;
        }
    }
    try {
        // From Version.2 (#10): forget failed logins of these accounts from an earlier run.
        $pdo->exec("DELETE FROM login_attempts WHERE email LIKE '%@" . DEMO2_DOMAIN . "'");
    } catch (PDOException $ex) {
        // Version 1 has no login_attempts table.
    }
    return $accounts;
}

/** The value at percentile $p (0 to 100) of $values, by the nearest rank method. */
function demo2_percentile(array $values, float $p): float
{
    if (!$values) {
        return 0.0;
    }
    sort($values);
    $rank = (int)ceil($p / 100 * count($values));
    return (float)$values[max(1, $rank) - 1];
}

/** What is wrong with a page, or null: a PHP error or warning, or one of our "Sorry" messages. */
function demo2_page_problem(string $html): ?string
{
    if (preg_match('#(?:<b>)?(Fatal error|Parse error|Warning|Notice|Deprecated)(?:</b>)?:\s+[^<]{0,80}#', $html, $m)) {
        return 'PHP message on the page: ' . trim(strip_tags($m[0]));
    }
    if (preg_match('#<p class="error"[^>]*>\s*(Sorry[^<]*)#', $html, $m)) {
        return 'error message on the page: ' . trim($m[1]);
    }
    return null;
}

/**
 * One browser: it keeps its own cookies, so each one is logged in or not on its own.
 * After each request, $status, $url (after redirects), $seconds and $bytes describe it.
 */
final class Demo2Browser
{
    private CurlHandle $curl;
    public int $status = 0;
    public string $url = '';
    public float $seconds = 0.0;
    public int $bytes = 0;

    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_COOKIEFILE     => '',    // cookies in memory only
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_ENCODING       => '',    // accept compression, as a browser does
        ]);
    }

    public function get(string $path): string
    {
        curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        return $this->send($path);
    }

    public function post(string $path, array $fields): string
    {
        curl_setopt($this->curl, CURLOPT_POST, true);
        curl_setopt($this->curl, CURLOPT_POSTFIELDS, http_build_query($fields));
        return $this->send($path);
    }

    /** Opens $page as a user would, then sends its form with this browser's anti forgery token. */
    public function submit(string $page, array $fields, ?string $action = null): string
    {
        $html = $this->get($page);
        if (!preg_match('/name="csrf_token" value="([0-9a-f]+)"/', $html, $m)) {
            throw new RuntimeException("no form token on $page (HTTP $this->status)");
        }
        return $this->post($action ?? strtok($page, '?'), $fields + ['csrf_token' => $m[1]]);
    }

    /** Logs in and returns the path of the page the user lands on. */
    public function logIn(string $email, string $password): string
    {
        $this->submit('/login.php', ['email' => $email, 'password' => $password]);
        return (string)parse_url($this->url, PHP_URL_PATH);
    }

    /** The value of one of this browser's cookies, or null. */
    public function cookie(string $name): ?string
    {
        foreach (curl_getinfo($this->curl, CURLINFO_COOKIELIST) ?: [] as $line) {
            $fields = explode("\t", $line);
            if (($fields[5] ?? null) === $name) {
                return $fields[6] ?? '';
            }
        }
        return null;
    }

    /** The path and query of the last page, e.g. /staff/issues.php?updated=1. */
    public function where(): string
    {
        $parts = parse_url($this->url);
        return ($parts['path'] ?? '') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    private function send(string $path): string
    {
        curl_setopt($this->curl, CURLOPT_URL, $this->base . $path);
        $html = curl_exec($this->curl);
        if ($html === false) {
            throw new RuntimeException("$path: " . curl_error($this->curl));
        }
        $this->status  = (int)curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $this->url     = (string)curl_getinfo($this->curl, CURLINFO_EFFECTIVE_URL);
        $this->seconds = (float)curl_getinfo($this->curl, CURLINFO_TOTAL_TIME);
        $this->bytes   = (int)curl_getinfo($this->curl, CURLINFO_SIZE_DOWNLOAD);
        return $html;
    }
}
