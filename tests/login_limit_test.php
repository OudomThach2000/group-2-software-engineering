<?php
/**
 * #10 Login limit — unit test  (UC6, NFR3).  Added by Pichponleur Pen for Version.2.
 *
 * Checks the rule in app/includes/auth.php: after 5 failed logins for one email within
 * 15 minutes, further attempts for that email are refused, even with the right password,
 * until the oldest failure is 15 minutes old. Unknown emails are limited the same way, so the
 * limit does not reveal which emails are registered. A successful login clears the failures.
 *
 * Run from the project root, after importing db/schema.sql and db/seed.sql:
 *     php tests/login_limit_test.php
 * Everything runs inside one transaction that is rolled back at the end, so the database is
 * left as it was. Exit code 0 = every check passed, 1 = at least one failed.
 */
require_once __DIR__ . '/../app/includes/auth.php';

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

/** Tries $times logins for $email with a wrong password. */
function fail_logins(PDO $pdo, string $email, int $times): void
{
    for ($i = 0; $i < $times; $i++) {
        attempt_login($pdo, $email, 'wrong password');
    }
}

/** Moves every recorded failure of $email back by $minutes, as if time had passed. */
function age_failures(PDO $pdo, string $email, int $minutes): void
{
    $pdo->prepare('UPDATE login_attempts SET attempted_at = attempted_at - INTERVAL ? MINUTE WHERE email = ?')
        ->execute([$minutes, $email]);
}

// The 5 and the 15 are written out rather than taken from the constants, so a changed
// constant is caught too.
check('the limit is 5 failures', 5, LOGIN_MAX_FAILURES);
check('failures count for 15 minutes', 15, LOGIN_LOCK_MINUTES);

$pdo = db();
$pdo->beginTransaction();
try {
    $email = 'dara@limit-test.example';
    $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)')
        ->execute(['Dara Limit', $email, password_hash('right password', PASSWORD_DEFAULT), 'resident']);
    $dara = ['id' => (int)$pdo->lastInsertId(), 'name' => 'Dara Limit', 'role' => 'resident'];

    // 1. Each failure is counted, and the right password still works below the limit.
    fail_logins($pdo, $email, 4);
    check('4 failures are counted', 4, failed_login_count($pdo, $email));
    check('4 failures do not lock the email', false, login_is_locked($pdo, $email));
    check('the right password still logs in after 4 failures', $dara, attempt_login($pdo, $email, 'right password'));
    check('a successful login clears the failures', 0, failed_login_count($pdo, $email));

    // 2. The fifth failure locks the email, even for the right password.
    fail_logins($pdo, $email, 5);
    check('5 failures lock the email', true, login_is_locked($pdo, $email));
    check('a locked email refuses the right password', null, attempt_login($pdo, $email, 'right password'));
    check('a refused attempt is not counted, so the lock always ends', 5, failed_login_count($pdo, $email));
    check('the letter case of the email does not avoid the lock', true, login_is_locked($pdo, '  DARA@Limit-Test.EXAMPLE '));
    check('another email is not locked', false, login_is_locked($pdo, 'supervisor@example.com'));

    // 3. The lock ends when the failures are 15 minutes old.
    age_failures($pdo, $email, 14);
    check('failures 14 minutes old still lock the email', true, login_is_locked($pdo, $email));
    age_failures($pdo, $email, 2);
    check('failures 16 minutes old no longer count', 0, failed_login_count($pdo, $email));
    check('the right password logs in again after the lock', $dara, attempt_login($pdo, $email, 'right password'));

    // 4. An unknown email is limited in the same way (no account is revealed).
    $unknown = 'nobody@limit-test.example';
    fail_logins($pdo, $unknown, 5);
    check('failures for an unknown email are counted too', 5, failed_login_count($pdo, $unknown));
    check('an unknown email is locked after 5 failures', true, login_is_locked($pdo, $unknown));

    // 5. Failures older than a day are removed when a new one is recorded.
    age_failures($pdo, $unknown, 25 * 60);
    record_failed_login($pdo, 'someone@limit-test.example');
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ?');
    $stmt->execute([$unknown]);
    check('failures older than a day are deleted', 0, (int)$stmt->fetchColumn());
} finally {
    $pdo->rollBack();
}

if ($failures > 0) {
    echo "\n$failures check(s) failed.\n";
    exit(1);
}
echo "\nAll checks passed.\n";
