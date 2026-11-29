<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
Security::startSession();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Marketing Associate Password Help | EKARAM Developers</title>
  <link rel="stylesheet" href="/assets/css/style.css">
  <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="admin-page">
  <main class="admin-auth associate-auth">
    <a class="brand admin-brand" href="/"><img class="brand-logo" src="/assets/images/ekaram-logo.png" alt="" width="320" height="268"><span><strong>EKARAM</strong><small>DEVELOPERS</small></span></a>
    <p class="section-kicker">Marketing Associate Portal</p>
    <h1>Password help</h1>
    <p>Submit a reset request using your Login ID. An administrator must review it before your password can be reset.</p>
    <form class="admin-form" data-associate-reset-request action="/api/marketing-associates/password-reset-request.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
      <label>Login ID<input name="login_id" required maxlength="64" autocomplete="username"></label>
      <button class="button button-dark" type="submit">Request password reset</button>
      <p class="form-status" data-request-status role="status" aria-live="polite"></p>
    </form>
    <p><a href="/marketing-associate/login.php">Return to Login</a></p>
  </main>
  <script src="/assets/js/associate-password.js" defer></script>
</body>
</html>
