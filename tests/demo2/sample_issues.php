<?php
/**
 * Demo 2 sample data: adds sample issues that follow the lifecycle, for the timing test (9.2,
 * NFR5) and the reliability run (9.3).  Added by Pichponleur Pen for Version.2 (#30).
 *
 *     php tests/demo2/sample_issues.php          500 issues, as 9.2 plans
 *     php tests/demo2/sample_issues.php 5000     a stress test with ten times more
 *
 * Every issue goes through the functions of app/src/issues.php, so its history, assignment and
 * priority follow the lifecycle and the invariants in docs/models.md. SAMPLE_MIX gives the
 * statuses: 40% of the issues are still open, more than in a system in steady use, so the pages
 * that list open issues get more rows than usual. The dates are then spread over the last
 * 90 days, so the dashboard and the tracking page show realistic times. The issues are assigned
 * to the Demo 2 field workers (common.php). The same sample is made every time (a fixed seed).
 * Run it on a copy of the data (see common.php).
 */
require_once __DIR__ . '/common.php';

/** How many of every 20 sample issues end in each status. */
const SAMPLE_MIX = ['New' => 2, 'Assigned' => 2, 'In-progress' => 2, 'Resolved' => 2, 'Closed' => 12];

/** How long ago each kind of sample issue was reported, in hours: [newest, oldest]. */
const SAMPLE_AGE_HOURS = [
    'New' => [1, 48], 'Assigned' => [6, 120], 'In-progress' => [12, 168], 'Resolved' => [24, 240], 'Closed' => [72, 2160],
];

/** How many steps after New each status is in the lifecycle. */
const SAMPLE_DEPTH = ['New' => 0, 'Assigned' => 1, 'In-progress' => 2, 'Resolved' => 3, 'Closed' => 4];

const SAMPLE_PROBLEMS = [
    'Streetlight not working at night.',
    'Large pothole in the middle of the road.',
    'Rubbish has not been collected for a week.',
    'Drain is blocked and the street floods after rain.',
    'Broken bench in the public park.',
    'Fallen tree branch blocks the pavement.',
    'ភ្លើងបំភ្លឺផ្លូវមិនឆេះទេ។',
    'មានរណ្ដៅធំនៅលើផ្លូវ។',
];

/**
 * How many minutes ago the issue was reported and each later step happened, oldest first.
 * The work takes 4 to 120 hours from the report to the resolution, and a closed issue is
 * closed 1 to 24 hours after its resolution, always before now.
 */
function sample_ages(string $status): array
{
    [$newest, $oldest] = SAMPLE_AGE_HOURS[$status];
    $reported = mt_rand($newest * 60, $oldest * 60);
    $span     = min(mt_rand(4 * 60, 120 * 60), $reported - 30);
    $ages     = [$reported];
    foreach ([1 => 0.1, 2 => 0.3, 3 => 1.0] as $step => $share) {   // assigned, started, resolved
        if ($step <= SAMPLE_DEPTH[$status]) {
            $ages[] = $reported - (int)round($span * $share);
        }
    }
    if ($status === 'Closed') {
        $ages[] = max(1, end($ages) - mt_rand(60, 24 * 60));
    }
    return $ages;
}

/** Takes a new issue through the lifecycle to $status, then moves its dates into the past. */
function make_sample_issue(PDO $pdo, int $n, string $status, int $categoryId, int $workerId, int $supervisorId): void
{
    $ref = submit_issue($pdo, [
        'category_id'      => (string)$categoryId,
        'description'      => DEMO2_MARK . " $n: " . SAMPLE_PROBLEMS[mt_rand(0, count(SAMPLE_PROBLEMS) - 1)],
        'location_text'    => 'Sample street ' . ($n % 120 + 1) . ', near the market',
        'reporter_contact' => $n % 3 === 0 ? "resident$n@" . DEMO2_DOMAIN : '',
    ], null, null);
    $find = $pdo->prepare('SELECT id FROM issues WHERE tracking_ref = ?');
    $find->execute([$ref]);
    $id    = (int)$find->fetchColumn();
    $depth = SAMPLE_DEPTH[$status];
    if ($depth >= 1) {
        assign_issue($pdo, $id, $workerId, $supervisorId, $categoryId, PRIORITIES[mt_rand(0, 3)],
            mt_rand(0, 1) === 1 ? 'Please check on site.' : null);
    }
    if ($depth >= 2) {
        update_issue_status($pdo, $id, $workerId, 'In-progress');
    }
    if ($depth >= 3) {
        update_issue_status($pdo, $id, $workerId, 'Resolved', 'Fixed (sample).');
    }
    if ($depth >= 4) {
        close_issue($pdo, $id, $supervisorId);
    }

    $ages = sample_ages($status);
    $pdo->prepare('UPDATE issues SET created_at = NOW() - INTERVAL ? MINUTE,
                          resolved_at = IF(resolved_at IS NULL, NULL, NOW() - INTERVAL ? MINUTE)
                    WHERE id = ?')
        ->execute([$ages[0], $ages[3] ?? 0, $id]);
    $history = $pdo->prepare('SELECT id FROM status_history WHERE issue_id = ? ORDER BY id');
    $history->execute([$id]);
    $move = $pdo->prepare('UPDATE status_history SET changed_at = NOW() - INTERVAL ? MINUTE WHERE id = ?');
    foreach ($history->fetchAll(PDO::FETCH_COLUMN) as $k => $historyId) {
        $move->execute([$ages[$k], $historyId]);
    }
    if ($depth >= 1) {
        $pdo->prepare('UPDATE assignments SET assigned_at = NOW() - INTERVAL ? MINUTE WHERE issue_id = ?')
            ->execute([$ages[1], $id]);
    }
}

$count = demo2_number_arg($argv, 500);
$pdo   = db();
$people = demo2_accounts($pdo, demo2_password());   // a password nobody needs here
$categoryIds = array_map('intval', $pdo->query('SELECT id FROM categories ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN));

$cycle = [];
foreach (SAMPLE_MIX as $status => $times) {
    $cycle = array_merge($cycle, array_fill(0, $times, $status));
}
$made  = array_fill_keys(array_keys(SAMPLE_MIX), 0);
$start = microtime(true);
mt_srand(841);

for ($n = 1; $n <= $count; $n++) {
    $status = $cycle[($n - 1) % count($cycle)];
    $worker = $people['workers'][mt_rand(0, count($people['workers']) - 1)]['id'];
    $category = $categoryIds[mt_rand(0, count($categoryIds) - 1)];
    run_in_transaction($pdo, fn() => make_sample_issue($pdo, $n, $status, $category, $worker, $people['supervisor']['id']));
    $made[$status]++;
    if ($n % 500 === 0 && $n < $count) {
        echo "  $n issues...\n";
    }
}

$all = (int)$pdo->query('SELECT COUNT(*) FROM issues')->fetchColumn();
printf("Added %d sample issues in %.1f s (%s). The database now has %d issues.\n", $count,
    microtime(true) - $start,
    implode(', ', array_map(fn($s, $n) => "$s $n", array_keys($made), $made)), $all);
echo "Import db/schema.sql and db/seed.sql again when you have finished with the Demo 2 checks.\n";
