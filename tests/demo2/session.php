<?php
/**
 * Logs in as a Demo 2 account and prints the session cookie as JSON, for tests/demo2/phone_check.py.
 * Added by Pichponleur Pen for Version.2 (#30).
 *
 *     php tests/demo2/session.php [http://localhost:8000] supervisor
 *     php tests/demo2/session.php [http://localhost:8000] worker
 *
 * The Demo 2 accounts get a new random password, which is used once to log in and never printed.
 */
require_once __DIR__ . '/common.php';

$pdo      = db();
$password = demo2_password();
$people   = demo2_accounts($pdo, $password);
$role     = in_array('supervisor', $argv, true) ? 'supervisor' : 'worker';
$email    = $role === 'supervisor' ? $people['supervisor']['email'] : $people['workers'][0]['email'];

$browser = new Demo2Browser(demo2_base_url($argv));
$landed  = $browser->logIn($email, $password);
$cookie  = $browser->cookie(session_name());
if ($cookie === null || !in_array($landed, ['/supervisor/triage.php', '/staff/issues.php'], true)) {
    fwrite(STDERR, "Could not log in as the Demo 2 $role (landed on $landed).\n");
    exit(1);
}
echo json_encode(['name' => session_name(), 'value' => $cookie, 'home' => $landed]), "\n";
