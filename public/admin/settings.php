<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$statement = $pdo->prepare('SELECT login_id FROM admin_login_credentials WHERE user_id = :id');
$statement->execute(['id' => (int) $admin['id']]);
$loginId = $statement->fetchColumn();
adminPageStart($admin, 'Admin Settings', 'admin-settings', [['label' => 'System'], ['label' => 'Admin Settings']]);
?>
<section class="admin-section">
  <h2>Login credentials</h2>
  <form class="admin-form" data-admin-form action="/api/admin/settings.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <label>Login ID<input name="login_id" required maxlength="190" autocomplete="username" value="<?= Security::escape($loginId === false ? '' : $loginId) ?>"></label>
    <label>Current password<input type="password" name="current_password" required maxlength="200" autocomplete="current-password"></label>
    <label>New password (leave blank to keep current password)<input type="password" name="new_password" minlength="4" maxlength="72" autocomplete="new-password"></label>
    <label>Confirm new password<input type="password" name="confirm_password" maxlength="72" autocomplete="new-password"></label>
    <button class="button button-dark" type="submit">Save credentials</button>
  </form>
</section>
<?php adminPageEnd(); ?>
