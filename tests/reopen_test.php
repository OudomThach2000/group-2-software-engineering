<?php
/**
 * The reopen step — unit test for reopen_issue()  (Figure 7.10, FR9, FR12, FR13).  Added by Pichponleur Pen for Version.2 (#28).
 *
 * Checks reopen_issue() in app/src/issues.php: only a Resolved issue can be reopened and a reason
 * is required. A reopened issue is Assigned again to the worker who resolved it, its resolved_at
 * is cleared, and the reason becomes the instructions of a new assignment and the note of one
 * history entry (Resolved to Assigned). The worker can then start and resolve it again, and the
 * supervisor can close it. When two supervisors decide at the same time, only the first wins.
 *
 * Run from the project root, after importing db/schema.sql and db/seed.sql:
 *     php tests/reopen_test.php
 * Everything runs inside one transaction that is rolled back at the end, so the database is left
 * as it was. Exit code 0 = every check passed, 1 = at least one failed.
 */
require_once __DIR__ . '/../app/includes/db.php';
require_once __DIR__ . '/../app/src/issues.php';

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

/** PASS when $action is refused with an InvalidArgumentException. */
function check_rejected(string $description, callable $action): void
{
    global $failures;
    try {
        $action();
    } catch (InvalidArgumentException $ex) {
        echo "PASS  $description\n";
        return;
    }
    $failures++;
    echo "FAIL  $description\n      expected an InvalidArgumentException, none was thrown\n";
}

/** First column of the first row, or false when there is no row. */
function scalar(PDO $pdo, string $sql, array $params = [])
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchColumn();
}

/** Inserts a user with the given role and returns its id. */
function make_user(PDO $pdo, string $name, string $role): int
{
    $email = strtolower(str_replace(' ', '.', $name)) . '@reopen-test.example';
    $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)')
        ->execute([$name, $email, password_hash('not-used', PASSWORD_DEFAULT), $role]);
    return (int)$pdo->lastInsertId();
}

/** Status, resolved_at, priority and category of an issue, and who holds its latest assignment, with the instructions. */
function issue_state(PDO $pdo, int $issueId): array
{
    $stmt = $pdo->prepare(
        'SELECT i.status, i.resolved_at, i.priority, i.category_id,
                a.assigned_to_user_id, a.assigned_by_user_id, a.note
           FROM issues i
           JOIN assignments a ON a.id = (SELECT MAX(a2.id) FROM assignments a2 WHERE a2.issue_id = i.id)
          WHERE i.id = ?'
    );
    $stmt->execute([$issueId]);
    return $stmt->fetch();
}

/** The status history of an issue as [old, new] pairs, in order. */
function moves(PDO $pdo, int $issueId): array
{
    $stmt = $pdo->prepare('SELECT old_status, new_status FROM status_history WHERE issue_id = ? ORDER BY id');
    $stmt->execute([$issueId]);
    return array_map(fn(array $row) => [$row['old_status'], $row['new_status']], $stmt->fetchAll());
}

$pdo = db();
$categoryId = (int)$pdo->query('SELECT id FROM categories ORDER BY sort_order LIMIT 1')->fetchColumn();
$input = [
    'category_id'      => (string)$categoryId,
    'description'      => 'Streetlight flickering outside number 14.',
    'location_text'    => 'Street 21, near the pagoda',
    'reporter_contact' => 'resident@example.com',
];

$pdo->beginTransaction();
try {
    $supervisorId = make_user($pdo, 'Reopen Supervisor', 'supervisor');
    $workerId     = make_user($pdo, 'Reopen Worker', 'staff');
    $otherId      = make_user($pdo, 'Other Reopen Worker', 'staff');

    /** Submits a new issue and returns its id. */
    $newIssue = function () use ($pdo, $input): int {
        $ref = submit_issue($pdo, $input, null, null);
        return (int)scalar($pdo, 'SELECT id FROM issues WHERE tracking_ref = ?', [$ref]);
    };
    /** Takes a new issue to Resolved, by $workerId. */
    $resolvedIssue = function () use ($pdo, $newIssue, $workerId, $supervisorId, $categoryId): int {
        $id = $newIssue();
        assign_issue($pdo, $id, $workerId, $supervisorId, $categoryId, 'High', 'Bring a ladder');
        update_issue_status($pdo, $id, $workerId, 'In-progress');
        update_issue_status($pdo, $id, $workerId, 'Resolved', 'Replaced the bulb');
        return $id;
    };
    $statusOf = fn(int $id) => scalar($pdo, 'SELECT status FROM issues WHERE id = ?', [$id]);

    // 1. Only a Resolved issue can be reopened.
    $issueId = $newIssue();
    check('a New issue cannot be reopened', [false, 'New'],
        [reopen_issue($pdo, $issueId, $supervisorId, 'Still broken'), $statusOf($issueId)]);
    assign_issue($pdo, $issueId, $workerId, $supervisorId, $categoryId, 'High', 'Bring a ladder');
    check('an Assigned issue cannot be reopened', [false, 'Assigned'],
        [reopen_issue($pdo, $issueId, $supervisorId, 'Still broken'), $statusOf($issueId)]);
    update_issue_status($pdo, $issueId, $workerId, 'In-progress');
    check('an In-progress issue cannot be reopened', [false, 'In-progress'],
        [reopen_issue($pdo, $issueId, $supervisorId, 'Still broken'), $statusOf($issueId)]);
    update_issue_status($pdo, $issueId, $workerId, 'Resolved', 'Replaced the bulb');
    check('...and the refused attempts added no assignment', 1,
        (int)scalar($pdo, 'SELECT COUNT(*) FROM assignments WHERE issue_id = ?', [$issueId]));

    // 2. A reason is required.
    check_rejected('reopening needs a reason', fn() => reopen_issue($pdo, $issueId, $supervisorId, ''));
    check_rejected('a reason of only spaces is refused', fn() => reopen_issue($pdo, $issueId, $supervisorId, '   '));
    check('...and the issue is still Resolved', 'Resolved', $statusOf($issueId));

    // 3. Reopening sends the issue back to the same worker, with the reason.
    $reason = 'The light still flickers at night.';
    check('the supervisor reopens the resolved issue', true, reopen_issue($pdo, $issueId, $supervisorId, "  $reason "));
    $state = issue_state($pdo, $issueId);
    check('the issue is Assigned again', 'Assigned', $state['status']);
    check('resolved_at is cleared, so the dashboard average only counts finished work', null, $state['resolved_at']);
    check('the priority and the category are kept', ['High', $categoryId], [$state['priority'], (int)$state['category_id']]);
    check('it goes back to the worker who resolved it', $workerId, (int)$state['assigned_to_user_id']);
    check('...in a new assignment made by the supervisor', [2, $supervisorId],
        [(int)scalar($pdo, 'SELECT COUNT(*) FROM assignments WHERE issue_id = ?', [$issueId]), (int)$state['assigned_by_user_id']]);
    check('the reason, trimmed, is the instructions the worker sees', $reason, $state['note']);
    $last = $pdo->prepare('SELECT old_status, new_status, changed_by_user_id, note FROM status_history
                            WHERE issue_id = ? ORDER BY id DESC LIMIT 1');
    $last->execute([$issueId]);
    $entry = $last->fetch();
    check('one history entry records it: Resolved to Assigned, by the supervisor, with the reason',
        ['Resolved', 'Assigned', $supervisorId, $reason],
        [$entry['old_status'], $entry['new_status'], (int)$entry['changed_by_user_id'], $entry['note']]);
    check('reopening it again is refused, because it is no longer Resolved', false,
        reopen_issue($pdo, $issueId, $supervisorId, 'Still broken'));
    check('...and adds no assignment', 2, (int)scalar($pdo, 'SELECT COUNT(*) FROM assignments WHERE issue_id = ?', [$issueId]));

    // 4. The worker fixes it again, and the supervisor closes it.
    check('another worker cannot start the reopened issue', false,
        update_issue_status($pdo, $issueId, $otherId, 'In-progress'));
    check('the same worker starts it again', true, update_issue_status($pdo, $issueId, $workerId, 'In-progress'));
    check('...and resolves it again with a note', true,
        update_issue_status($pdo, $issueId, $workerId, 'Resolved', 'Replaced the fitting'));
    check('resolved_at is set again', true,
        scalar($pdo, 'SELECT resolved_at FROM issues WHERE id = ?', [$issueId]) !== null);
    check('the supervisor closes it', true, close_issue($pdo, $issueId, $supervisorId));
    check('a Closed issue cannot be reopened', [false, 'Closed'],
        [reopen_issue($pdo, $issueId, $supervisorId, 'Still broken'), $statusOf($issueId)]);
    check('the history tells the whole story in order', [
        [null, 'New'], ['New', 'Assigned'], ['Assigned', 'In-progress'], ['In-progress', 'Resolved'],
        ['Resolved', 'Assigned'], ['Assigned', 'In-progress'], ['In-progress', 'Resolved'], ['Resolved', 'Closed'],
    ], moves($pdo, $issueId));

    // 5. Two supervisors decide at the same time: the first decision wins.
    $first = $resolvedIssue();
    check('one supervisor closes a resolved issue', true, close_issue($pdo, $first, $supervisorId));
    check('...so a reopen from a second supervisor is refused', [false, 'Closed'],
        [reopen_issue($pdo, $first, $supervisorId, 'Still broken'), $statusOf($first)]);
    $second = $resolvedIssue();
    check('one supervisor reopens a resolved issue', true, reopen_issue($pdo, $second, $supervisorId, 'Still broken'));
    check('...so a close from a second supervisor is refused', [false, 'Assigned'],
        [close_issue($pdo, $second, $supervisorId), $statusOf($second)]);
} finally {
    $pdo->rollBack();
}

if ($failures > 0) {
    echo "\n$failures check(s) failed.\n";
    exit(1);
}
echo "\nAll checks passed.\n";
