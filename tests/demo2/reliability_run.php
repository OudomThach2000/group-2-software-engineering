<?php
/**
 * Demo 2 reliability run (9.3 and 9.4; NFR4): replays 1,000 operations drawn in the proportions
 * of the operational profile and counts the failures per 1,000 operations.
 * Added by Pichponleur Pen for Version.2 (#30).
 *
 *     php tests/demo2/sample_issues.php                        once, on a copy of the data
 *     php -S localhost:8000 -t app/public                       in a second terminal, or use XAMPP
 *     php tests/demo2/reliability_run.php [http://localhost:8000] [1000] [841]
 *
 * The arguments are the site, the number of operations and the random seed. Each operation
 * appears as often as its share of the profile says (rounded), in an order shuffled with the
 * seed, so the same seed on the same data gives the same run. Each operation goes through the
 * pages over HTTP, as a browser would, and its result is then checked in the database (the oracle):
 *
 *     operation        share   what is done and checked
 *     update status    26.7%   a field worker starts an Assigned issue or resolves an In-progress one
 *     track            20.0%   a resident looks up a reference and sees its current status
 *     submit           13.3%   a resident reports an issue and gets a reference that exists, as New
 *     triage, assign   13.3%   the supervisor assigns a New issue to a field worker, with a priority
 *     close            13.3%   the supervisor closes a Resolved issue
 *     log in and out    8.0%   a user logs in, lands on their page, logs out and is logged out
 *     dashboard         4.0%   the supervisor sees the number of open issues in the database
 *     register          1.3%   a resident creates an account (and activates it, from Version.2)
 *
 * An operation fails when a page answers with an HTTP error, shows a PHP message or a "Sorry"
 * message, or does not leave the data as expected. When no issue is in the state an operation
 * needs, one is first prepared with the functions of app/src/issues.php (setup, not counted as
 * an operation). At the end, every issue is checked against the invariants of docs/models.md,
 * and each issue that breaks one counts as one more failure.
 */
require_once __DIR__ . '/common.php';

/** The operational profile of 9.3: runs per 100 reports, 750 in all. */
const PROFILE = [
    'update status'  => 200,
    'track'          => 150,
    'submit'         => 100,
    'triage, assign' => 100,
    'close'          => 100,
    'log in and out' => 60,
    'dashboard'      => 30,
    'register'       => 10,
];

const ACTIVATION_LOG = __DIR__ . '/../../app/logs/notifications.log';

/** The run: the site, the accounts, the browsers that stay logged in, and the counters. */
final class Run
{
    public array $workers = [];
    public Demo2Browser $supervisor;
    public int $setups = 0;
    public int $submitted = 0;
    public int $registered = 0;

    public function __construct(public PDO $pdo, public string $base, public string $password, public array $people)
    {
    }

    /** A random element of a list. */
    public static function any(array $list)
    {
        return $list[mt_rand(0, count($list) - 1)];
    }

    /** A random id from a query, or null when it finds none. */
    public function pick(string $sql, array $params = []): ?int
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        return $ids ? (int)self::any($ids) : null;
    }

    public function value(string $sql, array $params = [])
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /** Setup: a new issue made with the functions, moved to $status for $workerId. */
    public function prepare(string $status, int $workerId): int
    {
        $this->setups++;
        $categoryId = (int)$this->value('SELECT id FROM categories ORDER BY sort_order LIMIT 1');
        $ref = submit_issue($this->pdo, [
            'category_id' => (string)$categoryId, 'description' => 'Prepared for the reliability run.',
            'location_text' => 'Setup street',
        ], null, null);
        $id = (int)$this->value('SELECT id FROM issues WHERE tracking_ref = ?', [$ref]);
        $steps = ['Assigned' => 1, 'In-progress' => 2, 'Resolved' => 3][$status] ?? 0;
        if ($steps >= 1) {
            assign_issue($this->pdo, $id, $workerId, $this->people['supervisor']['id'], $categoryId, 'Medium');
        }
        if ($steps >= 2) {
            update_issue_status($this->pdo, $id, $workerId, 'In-progress');
        }
        if ($steps >= 3) {
            update_issue_status($this->pdo, $id, $workerId, 'Resolved', 'Prepared for the reliability run.');
        }
        return $id;
    }
}

/** Null when the page is fine and is $expected (a path, with its query), otherwise what is wrong. */
function page_fault(Demo2Browser $browser, string $html, string $expected): ?string
{
    if ($browser->status >= 400) {
        return "HTTP $browser->status at " . $browser->where();
    }
    return demo2_page_problem($html)
        ?? ($browser->where() === $expected ? null : 'ended on ' . $browser->where() . " instead of $expected");
}

function op_update_status(Run $run): ?string
{
    $worker = Run::any($run->workers);
    $id = $run->pick(
        "SELECT i.id FROM issues i
           JOIN assignments a ON a.id = (SELECT MAX(a2.id) FROM assignments a2 WHERE a2.issue_id = i.id)
          WHERE a.assigned_to_user_id = ? AND i.status IN ('Assigned', 'In-progress')", [$worker['id']])
        ?? $run->prepare('Assigned', $worker['id']);
    $next = WORKER_NEXT_STATUS[$run->value('SELECT status FROM issues WHERE id = ?', [$id])];
    $html = $worker['browser']->submit('/staff/issues.php', [
        'issue_id' => $id, 'new_status' => $next, 'note' => $next === 'Resolved' ? 'Fixed during the reliability run.' : '',
    ]);
    $status = $run->value('SELECT status FROM issues WHERE id = ?', [$id]);
    return page_fault($worker['browser'], $html, '/staff/issues.php?updated=1')
        ?? ($status === $next ? null : "issue $id is $status, not $next");
}

function op_track(Run $run): ?string
{
    $id = $run->pick('SELECT id FROM issues');
    $ref = (string)$run->value('SELECT tracking_ref FROM issues WHERE id = ?', [$id]);
    $status = (string)$run->value('SELECT status FROM issues WHERE id = ?', [$id]);
    $browser = new Demo2Browser($run->base);
    $html = $browser->get('/track.php?ref=' . urlencode($ref));
    $fault = page_fault($browser, $html, '/track.php?ref=' . urlencode($ref));
    if ($fault === null && (!str_contains($html, ">$ref</h2>") || !str_contains($html, STATUS_MESSAGES[$status]))) {
        $fault = "the tracking page of $ref does not show its status, $status";
    }
    return $fault;
}

function op_submit(Run $run): ?string
{
    $n = ++$run->submitted;
    $browser = new Demo2Browser($run->base);
    $html = $browser->submit('/submit.php', [
        'category_id'      => $run->pick('SELECT id FROM categories'),
        'description'      => "Reliability run report $n: rubbish has not been collected.",
        'location_text'    => "Run street $n",
        'reporter_contact' => $n % 2 === 1 ? "resident.run$n@" . DEMO2_DOMAIN : '',
    ]);
    $fault = page_fault($browser, $html, '/submit.php');
    if ($fault !== null) {
        return $fault;
    }
    if (!preg_match('#<p class="ref"><strong>(CIR-\d{4}-\d{4,})</strong>#', $html, $m)) {
        return 'no tracking reference on the page';
    }
    $status = $run->value('SELECT status FROM issues WHERE tracking_ref = ?', [$m[1]]);
    return $status === 'New' ? null : "reference $m[1] is " . ($status === false ? 'not in the database' : $status);
}

function op_assign(Run $run): ?string
{
    $id = $run->pick("SELECT id FROM issues WHERE status = 'New'") ?? $run->prepare('New', 0);
    $worker = Run::any($run->workers);
    $priority = Run::any(PRIORITIES);
    $html = $run->supervisor->submit('/supervisor/triage.php', [
        'action' => 'assign', 'issue_id' => $id, 'staff_id' => $worker['id'], 'priority' => $priority, 'note' => '',
        'category_id' => $run->value('SELECT category_id FROM issues WHERE id = ?', [$id]),
    ]);
    $row = [$run->value('SELECT status FROM issues WHERE id = ?', [$id]),
            $run->value('SELECT priority FROM issues WHERE id = ?', [$id]),
            (int)$run->value('SELECT assigned_to_user_id FROM assignments WHERE issue_id = ? ORDER BY id DESC LIMIT 1', [$id])];
    return page_fault($run->supervisor, $html, '/supervisor/triage.php?assigned=1')
        ?? ($row === ['Assigned', $priority, $worker['id']] ? null : "issue $id was not assigned as asked: " . json_encode($row));
}

function op_close(Run $run): ?string
{
    $id = $run->pick("SELECT id FROM issues WHERE status = 'Resolved'")
        ?? $run->prepare('Resolved', Run::any($run->workers)['id']);
    $html = $run->supervisor->submit('/supervisor/triage.php', ['action' => 'close', 'issue_id' => $id, 'note' => '']);
    $status = $run->value('SELECT status FROM issues WHERE id = ?', [$id]);
    return page_fault($run->supervisor, $html, '/supervisor/triage.php?closed=1')
        ?? ($status === 'Closed' ? null : "issue $id is $status, not Closed");
}

function op_log_in_and_out(Run $run): ?string
{
    $who = mt_rand(0, count($run->workers));
    [$email, $home] = $who === 0
        ? [$run->people['supervisor']['email'], '/supervisor/triage.php']
        : [$run->workers[$who - 1]['email'], '/staff/issues.php'];
    $browser = new Demo2Browser($run->base);
    $landed = $browser->logIn($email, $run->password);
    if ($landed !== $home) {
        return "$email landed on $landed after logging in";
    }
    $html = $browser->submit($home, [], '/logout.php');
    $fault = page_fault($browser, $html, '/index.php');
    if ($fault !== null) {
        return "log out: $fault";
    }
    $browser->get($home);
    return parse_url($browser->url, PHP_URL_PATH) === '/login.php' ? null : "$home still opens after logging out";
}

function op_dashboard(Run $run): ?string
{
    $html = $run->supervisor->get('/supervisor/dashboard.php');
    $fault = page_fault($run->supervisor, $html, '/supervisor/dashboard.php');
    if ($fault !== null) {
        return $fault;
    }
    $marks = implode(',', array_fill(0, count(OPEN_STATUSES), '?'));
    $expected = (int)$run->value("SELECT COUNT(*) FROM issues WHERE status IN ($marks)", OPEN_STATUSES);
    $shown = preg_match('#Open issues</span>\s*<span class="stat-value">(\d+)</span>#', $html, $m) ? (int)$m[1] : null;
    return $shown === $expected ? null : 'the dashboard shows ' . var_export($shown, true) . " open issues, the database has $expected";
}

function op_register(Run $run): ?string
{
    $n = ++$run->registered;
    $email = 'resident.reg' . $n . '.' . time() . '@' . DEMO2_DOMAIN;
    $password = demo2_password();
    $browser = new Demo2Browser($run->base);
    $html = $browser->submit('/register.php', ['name' => "Run Resident $n", 'email' => $email, 'password' => $password]);
    if (($problem = demo2_page_problem($html)) !== null || $browser->status >= 400) {
        return $problem ?? "HTTP $browser->status";
    }
    if (str_contains($html, 'activation link')) {
        // Version.2 (#8): the link is "sent" to the notification log; open it, then log in.
        $log = is_file(ACTIVATION_LOG) ? (string)file_get_contents(ACTIVATION_LOG) : '';
        if (!preg_match_all('#EMAIL to ' . preg_quote($email, '#') . ': Activate your account: \S+?(/activate\.php\?token=[0-9a-f]+)#', $log, $m)) {
            return 'no activation link was written for the new account';
        }
        if (!str_contains($browser->get(end($m[1])), 'Your account is active')) {
            return 'the activation link did not activate the account';
        }
        $landed = $browser->logIn($email, $password);
    } else {
        $landed = (string)parse_url($browser->url, PHP_URL_PATH);   // Version 1 logs the resident in at once
    }
    $role = $run->value('SELECT role FROM users WHERE email = ?', [$email]);
    return $landed === '/track.php' && $role === 'resident' ? null : "the new resident landed on $landed (role: " . var_export($role, true) . ')';
}

/**
 * The operations of the run: each one as often as its share of PROFILE (largest remainders get
 * the rounding), shuffled with mt_rand so the seed decides the order.
 */
function deck(int $total): array
{
    $shares = [];
    foreach (PROFILE as $operation => $weight) {
        $shares[$operation] = $total * $weight / array_sum(PROFILE);
    }
    $counts = array_map('floor', $shares);
    $left = $total - (int)array_sum($counts);
    uksort($shares, fn($a, $b) => ($shares[$b] - floor($shares[$b])) <=> ($shares[$a] - floor($shares[$a])));
    foreach (array_slice(array_keys($shares), 0, $left) as $operation) {
        $counts[$operation]++;
    }
    $deck = [];
    foreach ($counts as $operation => $count) {
        $deck = array_merge($deck, array_fill(0, (int)$count, $operation));
    }
    for ($i = count($deck) - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$deck[$i], $deck[$j]] = [$deck[$j], $deck[$i]];
    }
    return $deck;
}

/** Issues that break an invariant of docs/models.md (the same rules as tests/model_test.php). */
function invariant_breaks(PDO $pdo): array
{
    $moves = "(h.old_status IS NULL AND h.new_status = 'New')
           OR (h.old_status = 'New' AND h.new_status = 'Assigned')
           OR (h.old_status = 'Assigned' AND h.new_status = 'In-progress')
           OR (h.old_status = 'In-progress' AND h.new_status = 'Resolved')
           OR (h.old_status = 'Resolved' AND h.new_status = 'Closed')
           OR (h.old_status = 'Resolved' AND h.new_status = 'Assigned')";
    $rules = [
        'the history does not start with the submission' =>
            "SELECT i.tracking_ref FROM issues i WHERE NOT EXISTS (SELECT 1 FROM status_history h
              WHERE h.issue_id = i.id AND h.old_status IS NULL AND h.new_status = 'New'
                AND h.id = (SELECT MIN(h2.id) FROM status_history h2 WHERE h2.issue_id = i.id))",
        'the latest history entry is not the status' =>
            'SELECT i.tracking_ref FROM issues i LEFT JOIN status_history h
                ON h.id = (SELECT MAX(h2.id) FROM status_history h2 WHERE h2.issue_id = i.id)
              WHERE h.id IS NULL OR h.new_status <> i.status',
        'a history entry is not a move of the lifecycle' =>
            "SELECT DISTINCT i.tracking_ref FROM status_history h JOIN issues i ON i.id = h.issue_id WHERE NOT ($moves)",
        'resolved_at does not match the status' =>
            "SELECT tracking_ref FROM issues WHERE (resolved_at IS NOT NULL) <> (status IN ('Resolved', 'Closed'))",
        'an assignment is missing or extra' =>
            "SELECT i.tracking_ref FROM issues i WHERE (i.status = 'New') = EXISTS (SELECT 1 FROM assignments a WHERE a.issue_id = i.id)",
        'the priority does not match the status' =>
            "SELECT tracking_ref FROM issues WHERE (priority IS NULL) <> (status = 'New')",
        'the assignments do not match the times the issue became Assigned' =>
            "SELECT i.tracking_ref FROM issues i
              WHERE (SELECT COUNT(*) FROM assignments a WHERE a.issue_id = i.id)
                 <> (SELECT COUNT(*) FROM status_history h WHERE h.issue_id = i.id AND h.new_status = 'Assigned')",
    ];
    $breaks = [];
    foreach ($rules as $rule => $sql) {
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $ref) {
            $breaks[$ref][] = $rule;
        }
    }
    return $breaks;
}

$base     = demo2_base_url($argv);
$total    = demo2_number_arg($argv, 1000, 0);
$seed     = demo2_number_arg($argv, 841, 1);
$pdo      = db();
$password = demo2_password();
$run      = new Run($pdo, $base, $password, demo2_accounts($pdo, $password));

$run->supervisor = new Demo2Browser($base);
$ready = $run->supervisor->logIn($run->people['supervisor']['email'], $password) === '/supervisor/triage.php';
foreach ($run->people['workers'] as $worker) {
    $browser = new Demo2Browser($base);
    $ready = $ready && $browser->logIn($worker['email'], $password) === '/staff/issues.php';
    $run->workers[] = $worker + ['browser' => $browser];
}
if (!$ready) {
    echo "Could not log in as the Demo 2 accounts at $base. Is the site running?\n";
    exit(1);
}

$handlers = [
    'update status' => 'op_update_status', 'track' => 'op_track', 'submit' => 'op_submit',
    'triage, assign' => 'op_assign', 'close' => 'op_close', 'log in and out' => 'op_log_in_and_out',
    'dashboard' => 'op_dashboard', 'register' => 'op_register',
];
$stats = array_fill_keys(array_keys(PROFILE), ['runs' => 0, 'failures' => 0, 'times' => []]);
$failures = 0;
mt_srand($seed);
$start = microtime(true);
printf("Reliability run: %d operations of the operational profile at %s (seed %d).\n", $total, $base, $seed);

foreach (deck($total) as $k => $operation) {
    $i = $k + 1;
    $began = microtime(true);
    try {
        $fault = $handlers[$operation]($run);
    } catch (Throwable $ex) {
        $fault = get_class($ex) . ': ' . $ex->getMessage();
    }
    $stats[$operation]['runs']++;
    $stats[$operation]['times'][] = microtime(true) - $began;
    if ($fault !== null) {
        $stats[$operation]['failures']++;
        $failures++;
        printf("  FAIL  operation %d, %s: %s\n", $i, $operation, $fault);
    }
    if ($i % 100 === 0) {
        printf("  %d operations, %d failures\n", $i, $failures);
    }
}

$breaks = invariant_breaks($pdo);
foreach ($breaks as $ref => $rules) {
    printf("  FAIL  %s breaks an invariant: %s\n", $ref, implode('; ', $rules));
}
$failures += count($breaks);
$seconds = microtime(true) - $start;

printf("\n%-16s %6s %7s %9s %9s %9s\n", 'Operation', 'runs', 'share', 'failures', 'mean ms', 'p95 ms');
foreach ($stats as $operation => $s) {
    printf("%-16s %6d %6.1f%% %9d %9.0f %9.0f\n", $operation, $s['runs'], 100 * $s['runs'] / $total, $s['failures'],
        $s['runs'] ? 1000 * array_sum($s['times']) / $s['runs'] : 0, 1000 * demo2_percentile($s['times'], 95));
}
printf("\nSetup: %d issues prepared with app/src/issues.php. Invariants: %d issues break one.\n", $run->setups, count($breaks));
printf("Failures: %d in %d operations, %.1f per 1,000 operations. Time: %.0f s.\n", $failures, $total, 1000 * $failures / $total, $seconds);
exit($failures === 0 ? 0 : 1);
