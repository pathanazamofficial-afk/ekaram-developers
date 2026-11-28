<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
header('Cache-Control: no-store, private');
header('Pragma: no-cache');

$pdo = Database::connection();
$csrfToken = Security::csrfToken();
$filters = MarketingAssociateAccountService::normalizeFilters($_GET);
$associates = MarketingAssociateAccountService::fetch($pdo, $filters);
$requests = $pdo->query(
    'SELECT request.id, request.request_status, request.requested_at,
            request.reviewed_at, request.completed_at,
            ma.id AS associate_id, ma.employee_id, ma.login_id, ma.designation_code,
            u.full_name, u.phone, reviewer.full_name AS reviewer_name
     FROM marketing_associate_password_reset_requests request
     JOIN marketing_associates ma ON ma.id = request.associate_id
     JOIN users u ON u.id = ma.user_id
     LEFT JOIN users reviewer ON reviewer.id = request.reviewed_by
     ORDER BY request.id DESC'
)->fetchAll();
$summary = $pdo->query(
    "SELECT
       (SELECT COUNT(*) FROM marketing_associates) AS total_associates,
       (SELECT COUNT(*) FROM marketing_associates ma JOIN users u ON u.id = ma.user_id
        WHERE ma.approval_status = 'approved' AND u.account_status = 'active') AS active_associates,
       (SELECT COUNT(*) FROM marketing_associates ma JOIN users u ON u.id = ma.user_id
        WHERE ma.approval_status = 'approved' AND u.account_status = 'inactive') AS inactive_associates,
       (SELECT COUNT(*) FROM marketing_associate_password_reset_requests WHERE request_status = 'pending') AS pending_resets,
       (SELECT COUNT(*) FROM marketing_associate_password_reset_requests WHERE request_status = 'completed') AS completed_resets"
)->fetch();
$designationOptions = MarketingAssociateHierarchy::DESIGNATIONS;
$statusOptions = [
    'active' => 'Active',
    'inactive' => 'Inactive',
    'pending' => 'Pending approval',
    'rejected' => 'Rejected',
    'blocked' => 'Blocked',
];
$exportQuery = http_build_query(array_filter($filters, static fn(string $value): bool => $value !== ''));
?>
<?php adminPageStart($admin, 'Marketing Associate Management', 'associate-management', [['label' => 'Marketing Associates'], ['label' => 'Management']], '/admin/index.php'); ?>
    <div class="admin-stat-grid associate-account-stats">
      <?php foreach ([
          'total_associates' => 'Total Marketing Associates',
          'active_associates' => 'Active Associates',
          'inactive_associates' => 'Inactive Associates',
          'pending_resets' => 'Pending Password Reset Requests',
          'completed_resets' => 'Completed Password Resets',
      ] as $key => $label): ?>
        <div><strong><?= (int) $summary[$key] ?></strong><span><?= Security::escape($label) ?></span></div>
      <?php endforeach; ?>
    </div>

    <section class="admin-section" id="manage-associates">
      <div class="associate-section-heading">
        <h2>Manage Associates</h2>
        <a class="button button-dark" href="/admin/associate-create.php">Create New Associate</a>
        <a class="button button-dark" href="/admin/associate-export.php<?= $exportQuery !== '' ? '?' . Security::escape($exportQuery) : '' ?>">Download All Associates – Excel</a>
      </div>
      <form class="customer-search associate-account-filter" method="get" action="/admin/associate-login-management.php">
        <label>Search name, Employee ID, Login ID, mobile or email<input type="search" name="search" maxlength="100" value="<?= Security::escape($filters['search']) ?>"></label>
        <label>Designation<select name="designation"><option value="">All designations</option><?php foreach ($designationOptions as $code => $name): ?><option value="<?= Security::escape($code) ?>" <?= $filters['designation'] === $code ? 'selected' : '' ?>><?= Security::escape($name) ?></option><?php endforeach; ?></select></label>
        <label>Account status<select name="status"><option value="">All statuses</option><?php foreach ($statusOptions as $status => $label): ?><option value="<?= Security::escape($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>><?= Security::escape($label) ?></option><?php endforeach; ?></select></label>
        <button class="button button-dark" type="submit">Filter</button>
        <a class="button button-outline-dark" href="/admin/associate-login-management.php">Clear</a>
      </form>
      <p><?= count($associates) ?> associate account<?= count($associates) === 1 ? '' : 's' ?> match these filters. Passwords are never retrievable; resets replace the stored hash and invalidate previous sessions.</p>
      <div class="admin-record-list associate-account-list">
        <?php foreach ($associates as $associate): ?>
          <?php
            $approved = $associate['approval_status'] === 'approved';
            $displayStatus = $associate['approval_status'] === 'blocked' || $associate['account_status'] === 'blocked'
                ? 'Blocked'
                : ($approved ? ucfirst($associate['account_status']) : ucfirst($associate['approval_status']));
          ?>
          <details class="admin-record" data-associate-record="<?= (int) $associate['associate_id'] ?>">
            <summary>
              <span><?= Security::escape($associate['full_name']) ?> · <?= Security::escape((string) $associate['employee_id']) ?> · <?= Security::escape((string) $associate['login_id']) ?></span>
              <span class="associate-status associate-status-<?= Security::escape($associate['account_status']) ?>"><?= Security::escape($displayStatus) ?></span>
            </summary>
            <div class="associate-review-details">
              <dl class="associate-masked-details">
                <div><dt>Employee ID</dt><dd><?= Security::escape((string) $associate['employee_id']) ?></dd></div>
                <div><dt>Login ID</dt><dd><?= Security::escape((string) $associate['login_id']) ?></dd></div>
                <div><dt>Mobile</dt><dd><?= Security::escape($associate['phone']) ?></dd></div>
                <div><dt>Email</dt><dd><?= Security::escape((string) ($associate['email'] ?? 'Not provided')) ?></dd></div>
                <div><dt>Designation</dt><dd><?= Security::escape($designationOptions[$associate['designation_code']] ?? 'Not assigned') ?></dd></div>
                <div><dt>Reporting manager</dt><dd><?= Security::escape((string) ($associate['manager_name'] ?? 'Not assigned')) ?></dd></div>
                <div><dt>Account created</dt><dd><?= Security::escape($associate['account_created_at']) ?> UTC</dd></div>
                <div><dt>Last login</dt><dd><?= Security::escape((string) ($associate['last_login_at'] ?? 'Never')) ?><?= $associate['last_login_at'] ? ' UTC' : '' ?></dd></div>
                <div><dt>Last password reset</dt><dd data-last-password-reset><?= Security::escape((string) ($associate['last_password_reset_at'] ?? 'Never')) ?><?= $associate['last_password_reset_at'] ? ' UTC' : '' ?></dd></div>
                <div><dt>Password reset by</dt><dd data-password-reset-by><?= Security::escape((string) ($associate['password_reset_by_name'] ?? '—')) ?></dd></div>
                <div><dt>Must change password</dt><dd data-must-change-password><?= $associate['must_change_password'] ? 'Yes' : 'No' ?></dd></div>
              </dl>
              <div class="associate-account-inline-actions">
                <button type="button" class="button button-outline-dark" data-copy-value="<?= Security::escape((string) $associate['login_id']) ?>">Copy Login ID</button>
                <a class="button button-outline-dark" href="/admin/marketing-associate-profile.php?id=<?= (int) $associate['associate_id'] ?>">Open profile</a>
              </div>
              <form class="admin-form admin-grid" data-associate-management-form data-current-status="<?= Security::escape($associate['account_status']) ?>" action="/api/admin/associate-login-management.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <input type="hidden" name="action" value="update_account">
                <input type="hidden" name="associate_id" value="<?= (int) $associate['associate_id'] ?>">
                <label>Login ID<input name="login_id" value="<?= Security::escape((string) $associate['login_id']) ?>" required maxlength="64" pattern="[A-Za-z0-9._-]{3,64}"></label>
                <?php if ($approved): ?>
                <label>Account status<select name="account_status"><option value="active" <?= $associate['account_status'] === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $associate['account_status'] === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></label>
                <?php else: ?>
                <input type="hidden" name="account_status" value="<?= Security::escape($associate['account_status']) ?>">
                <label>Account status<input value="<?= Security::escape($displayStatus) ?> (managed by approval workflow)" disabled></label>
                <?php endif; ?>
                <button class="button button-dark" type="submit">Save account</button>
                <p class="full" data-form-message role="status" aria-live="polite"></p>
              </form>
              <form class="admin-form admin-grid" data-associate-management-form data-admin-name="<?= Security::escape($admin['full_name']) ?>" data-confirm="Apply this new temporary password? The current password will stop working and the associate must change it at next login." action="/api/admin/associate-login-management.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" name="associate_id" value="<?= (int) $associate['associate_id'] ?>">
                <label class="associate-secret-field">New temporary password
                  <span class="associate-secret-controls">
                    <input name="password" type="password" data-generated-password minlength="8" maxlength="200" readonly required autocomplete="new-password">
                    <button type="button" data-toggle-password>Show</button>
                    <button type="button" data-copy-password>Copy</button>
                  </span>
                </label>
                <div class="associate-password-actions"><button type="button" class="button button-outline-dark" data-generate-password>Generate password</button><button type="submit" class="button button-dark">Confirm password reset</button></div>
                <p class="full" data-form-message role="status" aria-live="polite"></p>
              </form>
            </div>
          </details>
        <?php endforeach; ?>
        <?php if (!$associates): ?><p class="empty-state">No associate accounts match these filters.</p><?php endif; ?>
      </div>
    </section>

    <section class="admin-section" id="password-reset-requests">
      <h2>Password Reset Requests</h2>
      <div class="admin-record-list associate-account-list">
        <?php foreach ($requests as $request): ?>
          <details class="admin-record">
            <summary>
              <span><?= Security::escape($request['full_name']) ?> · <?= Security::escape((string) $request['employee_id']) ?> · <?= Security::escape((string) $request['login_id']) ?></span>
              <span class="associate-status associate-status-<?= Security::escape($request['request_status']) ?>"><?= Security::escape(ucfirst($request['request_status'])) ?></span>
            </summary>
            <div class="associate-review-details">
              <dl class="associate-masked-details">
                <div><dt>Associate</dt><dd><?= Security::escape($request['full_name']) ?></dd></div>
                <div><dt>Employee ID</dt><dd><?= Security::escape((string) $request['employee_id']) ?></dd></div>
                <div><dt>Login ID</dt><dd><?= Security::escape((string) $request['login_id']) ?></dd></div>
                <div><dt>Mobile</dt><dd><?= Security::escape($request['phone']) ?></dd></div>
                <div><dt>Designation</dt><dd><?= Security::escape($designationOptions[$request['designation_code']] ?? 'Not assigned') ?></dd></div>
                <div><dt>Request date</dt><dd><?= Security::escape($request['requested_at']) ?> UTC</dd></div>
                <div><dt>Reviewed</dt><dd><?= Security::escape((string) ($request['reviewed_at'] ?? 'Not reviewed')) ?><?= $request['reviewed_at'] ? ' UTC' : '' ?></dd></div>
                <div><dt>Reviewed by</dt><dd><?= Security::escape((string) ($request['reviewer_name'] ?? '—')) ?></dd></div>
                <div><dt>Completed</dt><dd><?= Security::escape((string) ($request['completed_at'] ?? 'Not completed')) ?><?= $request['completed_at'] ? ' UTC' : '' ?></dd></div>
              </dl>
              <?php if ($request['request_status'] === 'pending'): ?>
              <div class="associate-reset-review-actions">
                <?php foreach (['approve' => 'Approve request', 'reject' => 'Reject request'] as $decision => $label): ?>
                <form data-associate-management-form data-confirm="<?= $decision === 'approve' ? 'Approve this password reset request?' : 'Reject this password reset request?' ?>" action="/api/admin/associate-login-management.php" method="post">
                  <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                  <input type="hidden" name="action" value="review_reset_request">
                  <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                  <input type="hidden" name="decision" value="<?= Security::escape($decision) ?>">
                  <button type="submit" class="button <?= $decision === 'approve' ? 'button-dark' : 'button-outline-dark' ?>"><?= Security::escape($label) ?></button>
                  <span data-form-message role="status" aria-live="polite"></span>
                </form>
                <?php endforeach; ?>
              </div>
              <?php elseif ($request['request_status'] === 'approved'): ?>
              <form class="admin-form admin-grid" data-associate-management-form data-admin-name="<?= Security::escape($admin['full_name']) ?>" data-confirm="Apply this temporary password and complete the approved reset request?" action="/api/admin/associate-login-management.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                <input type="hidden" name="action" value="complete_reset_request">
                <input type="hidden" name="request_id" value="<?= (int) $request['id'] ?>">
                <input type="hidden" name="associate_id" value="<?= (int) $request['associate_id'] ?>">
                <label class="associate-secret-field">Temporary password
                  <span class="associate-secret-controls">
                    <input name="password" type="password" data-generated-password minlength="8" maxlength="200" readonly required autocomplete="new-password">
                    <button type="button" data-toggle-password>Show</button>
                    <button type="button" data-copy-password>Copy</button>
                  </span>
                </label>
                <div class="associate-password-actions"><button type="button" class="button button-outline-dark" data-generate-password>Generate password</button><button type="submit" class="button button-dark">Confirm reset and complete</button></div>
                <p class="full" data-form-message role="status" aria-live="polite"></p>
              </form>
              <?php endif; ?>
            </div>
          </details>
        <?php endforeach; ?>
        <?php if (!$requests): ?><p class="empty-state">No password reset requests have been submitted.</p><?php endif; ?>
      </div>
    </section>
<?php adminPageEnd(['/assets/js/associate-password.js', '/assets/js/associate-account-management.js']); ?>
