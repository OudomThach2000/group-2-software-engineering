<?php
require_once __DIR__ . '/auth.php';
$u = current_user();
// Pages seen by a logged-in user show residents' reports and contact details: a shared or
// public computer must not keep them, nor show them again with the Back button after
// logging out (NFR3).
if ($u && !headers_sent()) {
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Community Issue Reporting System</title>
<link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<header class="site-header">
  <a class="brand" href="/index.php">Community Issue Reporting</a>
  <nav>
    <a href="/submit.php">Report an issue</a>
    <a href="/track.php">Track</a>
    <?php if ($u): ?>
      <?php if ($u['role'] === 'supervisor'): ?>
        <a href="/supervisor/triage.php">Triage</a>
        <a href="/supervisor/dashboard.php">Dashboard</a>
      <?php endif; ?>
      <?php if (in_array($u['role'], ['staff','supervisor'], true)): ?>
        <a href="/staff/issues.php">My issues</a>
      <?php endif; ?>
      <span class="who"><?= htmlspecialchars($u['name']) ?> (<?= htmlspecialchars($u['role']) ?>)</span>
      <form method="post" action="/logout.php" class="nav-form">
        <?= csrf_field() ?>
        <button type="submit">Log out</button>
      </form>
    <?php else: ?>
      <a href="/login.php">Log in</a>
    <?php endif; ?>
  </nav>
</header>
<main class="container">
