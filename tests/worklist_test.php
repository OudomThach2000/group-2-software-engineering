<?php
/**
 * FR14: unit test for the worker's filtered and sorted list in app/src/worklist.php.
 *
 * 1. normalise_worklist_filters(): known values are kept, anything else means "all" and the
 *    default order, so nothing from the address bar reaches the query unchecked.
 * 2. find_assigned_issues(): only the worker's own open issues, each filter on its own and
 *    together, and the three orders.
 *
 * Run from the project root, after importing db/schema.sql and db/seed.sql:
 *     php tests/worklist_test.php
 * Everything that writes runs inside one transaction that is rolled back at the end.
 * Exit code 0 = every check passed, 1 = at least one failed.
 */
require_once __DIR__ . '/../app/includes/db.php';
require_once __DIR__ . '/../app/src/issues.php';
require_once __DIR__ . '/../app/src/worklist.php';

$failures = 0;

/** Print PASS or FAIL for one check, counting the failures. */
function check(string $description, $expected, $actual): void
{
    global $failures;
    if ($expected === $actual) {
        echo "PASS  $description\n";
        return;
    }
    $failures++;
    echo "FAIL  $description\n"
       . '      expected: ' . var_export($expected, true) . "\n"
       . '      actual:   ' . var_export($actual, true) . "\n";
}

// A warning or notice (for example from ?status[]=x) is a failure too.
set_error_handler(function (int $level, string $message, string $file, int $line): bool {
    global $failures;
    $failures++;
    echo "FAIL  PHP warning: $message in " . basename($file) . ":$line\n";
    return true;
});

/** Inserts a user with the given role and returns its id. */
function make_user(PDO $pdo, string $name, string $role): int
{
    $email = strtolower(str_replace(' ', '.', $name)) . '@worklist-test.example';
    $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)')
        ->execute([$name, $email, password_hash('not-used', PASSWORD_DEFAULT), $role]);
    return (int)$pdo->lastInsertId();
}

// 1. The filters.
check('with nothing asked, everything is shown most urgent first',
    ['status' => null, 'priority' => null, 'category_id' => null, 'sort' => 'priority'],
    normalise_worklist_filters([]));
check('known values are kept',
    ['status' => 'In-progress', 'priority' => 'High', 'category_id' => 3, 'sort' => 'oldest'],
    normalise_worklist_filters(['status' => 'In-progress', 'priority' => 'High', 'category_id' => '3', 'sort' => 'oldest']));
check('unknown or unsafe values fall back to "all" and the default order',
    ['status' => null, 'priority' => null, 'category_id' => null, 'sort' => 'priority'],
    normalise_worklist_filters(['status' => 'Closed', 'priority' => "High' OR 1=1 --",
                                'category_id' => '2; DROP TABLE issues', 'sort' => 'i.id; DELETE']));
check('a category of 0, a negative one or a list means "all"', [null, null, null],
    [normalise_worklist_filters(['category_id' => '0'])['category_id'],
     normalise_worklist_filters(['category_id' => '-1'])['category_id'],
     normalise_worklist_filters(['category_id' => ['1']])['category_id'] ?? null]);
check('values are matched exactly, not ignoring case', null, normalise_worklist_filters(['priority' => 'high'])['priority']);

// 2. The list.
$pdo = db();
$categoryIds = array_map('intval', $pdo->query('SELECT id FROM categories ORDER BY sort_order LIMIT 2')->fetchAll(PDO::FETCH_COLUMN));
[$catA, $catB] = $categoryIds;

$pdo->beginTransaction();
try {
    $supervisorId = make_user($pdo, 'List Supervisor', 'supervisor');
    $workerId     = make_user($pdo, 'List Worker', 'staff');
    $otherId      = make_user($pdo, 'Other Worker', 'staff');

    /** Submits and assigns an issue at a fixed time; returns its reference. */
    $make = function (int $categoryId, string $priority, string $assignedAt, int $to, bool $start = false)
        use ($pdo, $supervisorId): string {
        $ref = submit_issue($pdo, ['category_id' => (string)$categoryId, 'description' => 'List test',
                                   'location_text' => 'Street 1', 'reporter_contact' => ''], null, null);
        $id = (int)$pdo->query('SELECT id FROM issues WHERE tracking_ref = ' . $pdo->quote($ref))->fetchColumn();
        assign_issue($pdo, $id, $to, $supervisorId, $categoryId, $priority, null);
        $pdo->prepare('UPDATE assignments SET assigned_at = ? WHERE issue_id = ?')->execute([$assignedAt, $id]);
        if ($start) {
            update_issue_status($pdo, $id, $to, 'In-progress');
        }
        return $ref;
    };
    $lowOld    = $make($catA, 'Low',    '2026-01-01 08:00:00', $workerId);
    $urgentNew = $make($catB, 'Urgent', '2026-03-01 08:00:00', $workerId, true);
    $highMid   = $make($catA, 'High',   '2026-02-01 08:00:00', $workerId, true);
    $make($catA, 'Urgent', '2026-01-15 08:00:00', $otherId);        // someone else's

    // Handed over: first assigned to me, then to the other worker. Only the latest counts.
    $handedOver = $make($catB, 'Urgent', '2026-01-20 08:00:00', $workerId);
    $pdo->prepare('INSERT INTO assignments (issue_id, assigned_to_user_id, assigned_by_user_id, assigned_at)
                   SELECT id, ?, ?, ? FROM issues WHERE tracking_ref = ?')
        ->execute([$otherId, $supervisorId, '2026-01-21 08:00:00', $handedOver]);
    // Finished: resolved by me, so no longer on my list.
    $done   = $make($catA, 'Urgent', '2026-01-10 08:00:00', $workerId, true);
    $doneId = (int)$pdo->query('SELECT id FROM issues WHERE tracking_ref = ' . $pdo->quote($done))->fetchColumn();
    update_issue_status($pdo, $doneId, $workerId, 'Resolved', 'Fixed');

    $refs = fn(array $filters) => array_column(
        find_assigned_issues($pdo, $workerId, normalise_worklist_filters($filters)), 'tracking_ref');

    check('by default: only my open issues, most urgent first; not one handed to someone else, not a resolved one',
        [$urgentNew, $highMid, $lowOld], $refs([]));
    check('oldest assignment first', [$lowOld, $highMid, $urgentNew], $refs(['sort' => 'oldest']));
    check('newest assignment first', [$urgentNew, $highMid, $lowOld], $refs(['sort' => 'newest']));
    check('only In-progress', [$urgentNew, $highMid], $refs(['status' => 'In-progress']));
    check('only Assigned', [$lowOld], $refs(['status' => 'Assigned']));
    check('only High priority', [$highMid], $refs(['priority' => 'High']));
    check('only one category', [$highMid, $lowOld], $refs(['category_id' => (string)$catA]));
    check('filters together, sorted oldest first', [$highMid],
        $refs(['status' => 'In-progress', 'category_id' => (string)$catA, 'sort' => 'oldest']));
    check('a filter nothing matches gives an empty list', [], $refs(['priority' => 'Medium']));
    check('each line still has what the page shows',
        ['id', 'tracking_ref', 'category', 'description', 'location_text', 'photo_path',
         'priority', 'status', 'assigned_at', 'instructions'],
        array_keys(find_assigned_issues($pdo, $workerId, normalise_worklist_filters([]))[0] ?? []));
} finally {
    $pdo->rollBack();
}

if ($failures > 0) {
    echo "\n$failures check(s) failed.\n";
    exit(1);
}
echo "\nAll checks passed.\n";
