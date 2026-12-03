<?php
/**
 * #8 Email activation — unit test  (UC6, FR7, NFR3).  Added by Pichponleur Pen for Version.2.
 *
 * Checks register_and_send_link(), create_activation_token(), activate_account() and the
 * login of an inactive account in app/includes/auth.php: a new email gets an inactive
 * account and one link; an email that was never activated gets a new link; an active account
 * gets nothing; only a hash of the token is stored; a link works once and expires after
 * 24 hours. register.php shows the same message in every case, so the page no longer
 * reveals which emails are registered.
 *
 * Run from the project root, after importing db/schema.sql and db/seed.sql:
 *     php tests/activation_test.php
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

/** The token at the end of an activation link. */
function token_of(string $link): string
{
    return (string)substr($link, strrpos($link, '=') + 1);
}

/** The row of a user, by email. */
function user_row(PDO $pdo, string $email): array|false
{
    $stmt = $pdo->prepare('SELECT id, active, activation_token_hash, activation_expires,
                                  TIMESTAMPDIFF(MINUTE, NOW(), activation_expires) AS minutes_left
                             FROM users WHERE email = ?');
    $stmt->execute([$email]);
    return $stmt->fetch();
}

check('a link works for 24 hours', 24, ACTIVATION_HOURS);

$pdo = db();
$pdo->beginTransaction();
try {
    // A fake mail provider that remembers what it was asked to send.
    $sent = [];
    $send = function (string $email, string $link) use (&$sent): void {
        $sent[] = [$email, $link];
    };
    $form = ['name' => 'Vanna Activation', 'email' => '  Vanna@Activation-Test.Example ', 'password' => 'vanna password'];
    $email = 'vanna@activation-test.example';

    // 1. A new email gets an inactive account and one link.
    register_and_send_link($pdo, $form, $send);
    $row = user_row($pdo, $email);
    check('a new email gets an account', true, $row !== false);
    check('...which is inactive', 0, (int)$row['active']);
    check('one link is sent, to the email in lower case', [$email], array_column($sent, 0));
    $link  = $sent[0][1];
    $token = token_of($link);
    check('the link opens activate.php with a 64 character token', 1,
        preg_match('#^https?://[^/]+/activate\.php\?token=[0-9a-f]{64}$#', $link));
    check('only a hash of the token is stored', hash('sha256', $token), $row['activation_token_hash']);
    check('the token itself is not stored', false, $row['activation_token_hash'] === $token);
    check('the link expires in 24 hours', true, $row['minutes_left'] >= 23 * 60 && $row['minutes_left'] <= 24 * 60);
    check('an inactive account cannot log in, even with the right password', null,
        attempt_login($pdo, $email, 'vanna password'));

    // 2. Registering again before activation sends a new link and makes the old one useless.
    register_and_send_link($pdo, $form, $send);
    check('registering again sends a new link', 2, count($sent));
    check('...with a different token', true, token_of($sent[1][1]) !== $token);
    $count = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
    $count->execute([$email]);
    check('...and no second account is made', 1, (int)$count->fetchColumn());
    check('the old link no longer works', false, activate_account($pdo, $token));

    // 3. The new link activates the account once.
    $token = token_of($sent[1][1]);
    check('a wrong token is refused', false, activate_account($pdo, str_repeat('0', 64)));
    check('a token that is not 64 hexadecimal characters is refused', false, activate_account($pdo, 'abc'));
    check('the right token activates the account', true, activate_account($pdo, $token));
    $row = user_row($pdo, $email);
    check('the account is now active', 1, (int)$row['active']);
    check('the token hash is removed after use', null, $row['activation_token_hash']);
    check('the same link cannot be used twice', false, activate_account($pdo, $token));
    check('the active account logs in', 'Vanna Activation', attempt_login($pdo, $email, 'vanna password')['name'] ?? null);

    // 4. An active account gets nothing, and the page shows the same message anyway.
    register_and_send_link($pdo, $form, $send);
    check('an email with an active account gets no link', 2, count($sent));
    register_and_send_link($pdo, ['email' => 'supervisor@example.com'] + $form, $send);
    check('the seed supervisor gets no link either', 2, count($sent));

    // 5. An expired link is refused.
    $late = ['email' => 'late@activation-test.example'] + $form;
    register_and_send_link($pdo, $late, $send);
    $lateToken = token_of(end($sent)[1]);
    $pdo->prepare('UPDATE users SET activation_expires = NOW() - INTERVAL 1 MINUTE WHERE email = ?')
        ->execute(['late@activation-test.example']);
    check('an expired link is refused', false, activate_account($pdo, $lateToken));
    check('...and the account stays inactive', 0, (int)user_row($pdo, 'late@activation-test.example')['active']);
    check('inactive_account_id finds a never activated account', true,
        inactive_account_id($pdo, 'LATE@activation-test.example') !== null);
    check('inactive_account_id ignores an active account', null, inactive_account_id($pdo, $email));
} finally {
    $pdo->rollBack();
}

if ($failures > 0) {
    echo "\n$failures check(s) failed.\n";
    exit(1);
}
echo "\nAll checks passed.\n";
