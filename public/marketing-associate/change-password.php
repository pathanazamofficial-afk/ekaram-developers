<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
Security::startSession();
$associate = Auth::requireMarketingAssociatePasswordPage();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Change Password | Marketing Associate | EKARAM Developers</title>
  <link rel="stylesheet" href="/assets/css/style.css">
  <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="admin-page">
  <main class="admin-auth associate-auth">
    <a class="brand admin-brand" href="/"><img class="brand-logo" src="/assets/images/ekaram-logo.png" alt="" width="320" height="268"><span><strong>EKARAM</strong><small>DEVELOPERS</small></span></a>
    <p class="section-kicker">Marketing Associate Account</p>
    <h1><?= !empty($associate['must_change_password']) ? 'Set a new password' : 'Change password' ?></h1>
    <?php if (!empty($associate['must_change_password'])): ?><p>You must set a new password before continuing to your dashboard.</p><?php endif; ?>
    <form class="admin-form" data-associate-change-password action="/api/marketing-associates/change-password.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
      <?php if (empty($associate['must_change_password'])): ?>
      <label>Current password<input name="current_password" type="password" maxlength="200" autocomplete="current-password" required></label>
      <?php endif; ?>
      <label>New password<input name="new_password" type="password" minlength="8" maxlength="200" autocomplete="new-password" required></label>
      <label>Confirm new password<input name="confirm_password" type="password" minlength="8" maxlength="200" autocomplete="new-password" required></label>
      <small>Use at least 8 characters, including one letter and one number.</small>
      <button class="button button-dark" type="submit">Save new password</button>
      <p class="form-status" data-password-status role="status" aria-live="polite"></p>
    </form>
    <?php if (empty($associate['must_change_password'])): ?><p><a href="/marketing-associate/index.php">Back to dashboard</a></p><?php endif; ?>
  </main>
  <script src="/assets/js/associate-password.js" defer></script>
</body>
</html>
