<?php
/**
 * UC5 View Dashboard — unit test for the dashboard queries  (FR6).  Owner: Pichponleur Pen.
 *
 * Checks count_issues_by_status(), count_issues_by_category() and
 * average_resolution_time() from app/src/dashboard.php against the four sample issues
 * of db/seed.sql, then checks the "no data yet" case on an empty issues table.
 *
 * The test loads those four issues itself, inside a transaction that is rolled back at the
 * end, so it gives the same result after issues have been added through the app (for
 * example while rehearsing a demo) and leaves the database as it was.
 *
 * Run from the project root, after importing db/schema.sql and db/seed.sql once:
 *     php tests/dashboard_test.php
 * (XAMPP on macOS: /Applications/XAMPP/bin/php tests/dashboard_test.php)
 * Exit code 0 = every check passed, 1 = at least one failed.
 */
require_once __DIR__ . '/../app/includes/db.php';
require_once __DIR__ . '/../app/src/dashboard.php';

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

$pdo = db();

// Category names from db/seed.sql, in sort_order.
$seedCategories = ['Streetlight', 'Road / Pothole', 'Water / Drainage', 'Waste', 'Other'];

// Only the four sample issues of db/seed.sql, whatever else is in the database.
$pdo->beginTransaction();
try {
$pdo->exec('DELETE FROM issues');
$categoryIds = array_column($pdo->query('SELECT id, name_en FROM categories')->fetchAll(), 'id', 'name_en');
$addIssue = $pdo->prepare(
    'INSERT INTO issues (tracking_ref, category_id, description, location_text, priority, status, created_at, resolved_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
);
foreach ([
    ['CIR-2026-0001', 'Streetlight',      null,     'New',      '2026-09-20 18:30:00', null],
    ['CIR-2026-0002', 'Road / Pothole',   'High',   'Assigned', '2026-09-18 09:15:00', null],
    ['CIR-2026-0003', 'Water / Drainage', 'Medium', 'Resolved', '2026-09-10 07:00:00', '2026-09-12 13:30:00'],
    ['CIR-2026-0004', 'Waste',            'Low',    'Closed',   '2026-09-05 10:00:00', '2026-09-06 10:00:00'],
] as [$ref, $category, $priority, $status, $createdAt, $resolvedAt]) {
    $addIssue->execute([$ref, $categoryIds[$category], 'Sample issue', 'Sample place', $priority, $status, $createdAt, $resolvedAt]);
}

// 1. Issues by status: the seed has one issue in every status except In-progress.
check(
    'counts issues by status, listing In-progress with 0',
    ['New' => 1, 'Assigned' => 1, 'In-progress' => 0, 'Resolved' => 1, 'Closed' => 1],
    count_issues_by_status($pdo)
);

// 2. Issues by category: one issue in each of the first four, none in Other.
check(
    'counts issues by category, listing Other with 0',
    array_combine($seedCategories, [1, 1, 1, 1, 0]),
    array_column(count_issues_by_category($pdo), 'issue_count', 'category')
);

// 3. Average resolution time: CIR-2026-0003 took 54.5 h, CIR-2026-0004 took 24 h.
$resolution   = average_resolution_time($pdo);
$averageHours = $resolution['average_hours'];
check(
    'averages resolution time over Resolved + Closed issues: (54.5 + 24) / 2 = 39.25 h',
    39.25,
    $averageHours === null ? null : round($averageHours, 2)
);
check('counts 2 resolved issues in that average', 2, $resolution['resolved_count']);
// 5. Open issues (FR6): New, Assigned and In-progress count as open; Resolved and Closed do not.
check(
    'counts New, Assigned and In-progress issues as open, but not Resolved or Closed',
    3,
    count_open_issues(['New' => 1, 'Assigned' => 1, 'In-progress' => 1, 'Resolved' => 1, 'Closed' => 1])
);

// 6. A Resolved issue with no resolved_at date (old or damaged data) is left out of the average.
//    (A savepoint, because the sample issues are already inside a transaction.)
$pdo->exec('SAVEPOINT no_resolved_at');
try {
    $pdo->exec("UPDATE issues SET status = 'Resolved', resolved_at = NULL WHERE tracking_ref = 'CIR-2026-0001'");
    $resolution = average_resolution_time($pdo);
    check(
        'leaves a Resolved issue without a resolved_at date out of the average and the count',
        [39.25, 2],
        [round($resolution['average_hours'], 2), $resolution['resolved_count']]
    );
} finally {
    $pdo->exec('ROLLBACK TO SAVEPOINT no_resolved_at');
}

// 4. No data yet: empty the issues table; everything is rolled back at the end.
$pdo->exec('SAVEPOINT no_issues');
try {
    $pdo->exec('DELETE FROM issues');
    check('no issues -> every status count is 0', array_fill_keys(ISSUE_STATUSES, 0), count_issues_by_status($pdo));
    check(
        'no issues -> every category still listed, with 0',
        array_fill_keys($seedCategories, 0),
        array_column(count_issues_by_category($pdo), 'issue_count', 'category')
    );
    check(
        'no issues -> no average yet (null)',
        ['average_hours' => null, 'resolved_count' => 0],
        average_resolution_time($pdo)
    );
} finally {
    $pdo->exec('ROLLBACK TO SAVEPOINT no_issues');
}
} finally {
    $pdo->rollBack();   // the database is left exactly as it was
}

if ($failures > 0) {
    echo "\n$failures check(s) failed.\n";
    exit(1);
}
echo "\nAll checks passed.\n";
