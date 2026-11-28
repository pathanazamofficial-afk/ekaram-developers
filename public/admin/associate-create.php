<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$csrfToken = Security::csrfToken();
$managers = $pdo->query(
    "SELECT u.id, u.full_name, ma.designation_code
     FROM users u
     JOIN roles r ON r.id = u.role_id AND r.code = 'marketing_associate'
     JOIN marketing_associates ma ON ma.user_id = u.id
     WHERE u.account_status = 'active' AND ma.approval_status = 'approved'
       AND ma.designation_code IS NOT NULL
     ORDER BY FIELD(ma.designation_code, 'deputy_director', 'deputy_general_manager',
                    'assistant_general_manager', 'deputy_manager', 'marketing_manager'), u.full_name"
)->fetchAll();
?>
<?php adminPageStart($admin, 'Create Marketing Associate', 'associate-create', [['label' => 'Marketing Associates'], ['label' => 'Create Associate']], '/admin/associate-login-management.php'); ?>
<section class="admin-section">
  <h2>Create a Marketing Associate account</h2>
  <p>Accounts are assigned within the reporting hierarchy. The generated temporary password is shown only here and must be changed at first login.</p>
  <form class="admin-form admin-grid" data-associate-management-form action="/api/admin/associate-login-management.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
    <input type="hidden" name="action" value="create_account">
    <label>Associate name<input name="full_name" required maxlength="150" autocomplete="name"></label>
    <label>Employee ID<input name="employee_id" required maxlength="40" pattern="[A-Za-z0-9._-]{2,40}"></label>
    <label>Login ID<input name="login_id" required maxlength="64" pattern="[A-Za-z0-9._-]{3,64}" autocomplete="username"></label>
    <label>Mobile number<input name="mobile" type="tel" inputmode="numeric" pattern="[6-9][0-9]{9}" minlength="10" maxlength="10" required autocomplete="tel-national"></label>
    <label>Email address<input name="email" type="email" maxlength="190" required autocomplete="email"></label>
    <label>Designation
      <select name="designation_code" data-associate-designation required>
        <option value="">Select designation</option>
        <?php foreach (MarketingAssociateHierarchy::DESIGNATIONS as $code => $name): ?>
          <option value="<?= Security::escape($code) ?>" data-level="<?= (int) MarketingAssociateHierarchy::level($code) ?>"><?= Security::escape($name) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Reporting manager
      <select name="reporting_manager_id" data-associate-manager>
        <option value="">Select manager</option>
        <?php foreach ($managers as $manager): ?>
          <option value="<?= (int) $manager['id'] ?>" data-level="<?= (int) MarketingAssociateHierarchy::level((string) $manager['designation_code']) ?>"><?= Security::escape($manager['full_name'] . ' · ' . MarketingAssociateHierarchy::DESIGNATIONS[$manager['designation_code']]) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Account status<select name="account_status" required><option value="active">Active</option><option value="inactive">Inactive</option></select></label>
    <label class="associate-secret-field">Temporary password
      <span class="associate-secret-controls">
        <input name="password" type="password" data-generated-password minlength="8" maxlength="200" readonly required autocomplete="new-password">
        <button type="button" data-toggle-password>Show</button>
        <button type="button" data-copy-password>Copy</button>
      </span>
    </label>
    <div class="associate-password-actions">
      <button class="button button-outline-dark" type="button" data-generate-password>Generate password</button>
      <button class="button button-dark" type="submit">Create account</button>
    </div>
    <p class="full" data-form-message role="status" aria-live="polite"></p>
  </form>
</section>
<?php adminPageEnd(['/assets/js/associate-password.js', '/assets/js/associate-account-management.js']); ?>
