<?php
/**
 * UC6 Register  (FR7, NFR2, NFR3).  Owner: Sethouday Prum.
 * Creates an inactive resident account and sends its activation link (#8). A supervisor
 * promotes staff later. The rules live in validate_registration() and
 * register_and_send_link() in app/includes/auth.php.
 *
 * The page shows the same message whether or not the email already has an account, so it
 * does not reveal which emails are registered (#8, NFR3).
 */
require_once __DIR__ . '/../includes/auth.php';
reject_forged_post();   // #11: a POST must carry this session's token

if ($u = current_user()) {
    header('Location: ' . home_for_role($u['role']));
    exit;
}

/** The only answer to a valid form, whatever the email (#8). */
const LINK_SENT_MESSAGE = 'If this email can be used, we have sent an activation link to it. '
                        . 'Please open the link to activate your account, then log in.';

$input  = ['name' => '', 'email' => ''];
$errors = [];
$error  = null;
$sent   = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = [
        'name'     => trim((string)($_POST['name'] ?? '')),
        'email'    => trim((string)($_POST['email'] ?? '')),
        'password' => (string)($_POST['password'] ?? ''),
    ];
    $errors = validate_registration($input);
    if (!$errors) {
        try {
            register_and_send_link(db(), $input, 'send_activation_link');
            $sent = true;
        } catch (PDOException $ex) {
            error_log('register.php: ' . $ex->getMessage());
            $error = 'Sorry, we could not create your account. Please try again.';
        }
    }
    unset($input['password']);   // never send the password back to the page
}

/** The field's error message as HTML, or nothing. */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field])
        ? '<span class="error">' . htmlspecialchars($errors[$field]) . '</span>'
        : '';
}

require_once __DIR__ . '/../includes/header.php';
?>
<h1>Create an account</h1>
<?php if ($sent): ?>
<p class="ok" role="status"><?= htmlspecialchars(LINK_SENT_MESSAGE) ?></p>
<p><a href="/login.php">Log in</a></p>
<?php else: ?>
<p class="muted">An account lets you see all your reports in one place. You can report and track an issue without one.</p>
<?php if ($error): ?><p class="error" role="alert"><?= htmlspecialchars($error) ?></p><?php endif; ?>
<form method="post" class="form" data-submit-once>
  <?= csrf_field() ?>
  <label>Name
    <input type="text" name="name" maxlength="<?= MAX_NAME_LENGTH ?>" autocomplete="name"
      value="<?= htmlspecialchars($input['name']) ?>" required>
    <?= field_error($errors, 'name') ?>
  </label>
  <label>Email
    <input type="email" name="email" maxlength="<?= MAX_EMAIL_LENGTH ?>" autocomplete="email"
      value="<?= htmlspecialchars($input['email']) ?>" required>
    <?= field_error($errors, 'email') ?>
  </label>
  <label>Password
    <input type="password" name="password" minlength="<?= MIN_PASSWORD_LENGTH ?>" autocomplete="new-password" required>
    <span class="muted">At least <?= MIN_PASSWORD_LENGTH ?> characters.</span>
    <?= field_error($errors, 'password') ?>
  </label>
  <button type="submit" data-busy-text="Creating account…">Register</button>
</form>
<p>Already have an account? <a href="/login.php">Log in</a></p>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
