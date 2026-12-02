<?php
/**
 * UC6 Activate an account  (#8, FR7, NFR3).  Owner: Sethouday Prum (module); added in Version.2.
 * Opened from the activation link that register.php sends. A valid link activates the
 * account once, and the resident can then log in. A wrong, used or expired link changes
 * nothing; registering again with the same email sends a new link to an account that was
 * never activated.
 */
require_once __DIR__ . '/../includes/auth.php';

$activated = false;
$error     = null;
$token     = (string)($_GET['token'] ?? '');
try {
    $activated = $token !== '' && activate_account(db(), $token);
} catch (PDOException $ex) {
    error_log('activate.php: ' . $ex->getMessage());
    $error = 'Sorry, we could not activate the account. Please try again.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<h1>Activate your account</h1>
<?php if ($error): ?>
<p class="error" role="alert"><?= htmlspecialchars($error) ?></p>
<?php elseif ($activated): ?>
<p class="ok" role="status">Your account is active. You can log in now.</p>
<p><a href="/login.php">Log in</a></p>
<?php else: ?>
<p class="error" role="alert">This activation link is not valid. It may have been used already or have expired
  (a link works for <?= ACTIVATION_HOURS ?> hours).</p>
<p><a href="/register.php">Register again</a> to get a new link, or <a href="/login.php">log in</a> if your account is already active.</p>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
