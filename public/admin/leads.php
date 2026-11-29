<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$employees = $pdo->query(
    "SELECT u.id, u.full_name, CONCAT(designation.name, ' · Marketing Associate') AS role_name
     FROM users u JOIN roles account_role ON account_role.id = u.role_id AND account_role.code = 'marketing_associate'
     JOIN marketing_associates ma ON ma.user_id = u.id AND ma.approval_status = 'approved'
     JOIN roles designation ON designation.code = ma.designation_code
     WHERE u.account_status = 'active' ORDER BY designation.hierarchy_level, u.full_name"
)->fetchAll();
$statuses = ['new', 'contacted', 'qualified', 'converted', 'lost'];
$status = trim((string) ($_GET['status'] ?? ''));
if (!in_array($status, $statuses, true)) {
    $status = '';
}
$page = max(1, (int) filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]));
$pageSize = 50;
$where = $status !== '' ? 'WHERE l.status = :status' : '';
$count = $pdo->prepare("SELECT COUNT(*) FROM leads l $where");
$count->execute($status === '' ? [] : ['status' => $status]);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$statement = $pdo->prepare(
    "SELECT l.id, l.enquiry_type, l.interest, l.message, l.status, l.assigned_to, l.lead_owner_id,
            l.created_at, c.id AS customer_id, c.full_name, c.phone, c.email, c.address
     FROM leads l JOIN customers c ON c.id = l.customer_id $where
     ORDER BY l.id DESC LIMIT :limit OFFSET :offset"
);
if ($status !== '') {
    $statement->bindValue('status', $status);
}
$statement->bindValue('limit', $pageSize, PDO::PARAM_INT);
$statement->bindValue('offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
$statement->execute();
$leads = $statement->fetchAll();
?>
<?php adminPageStart($admin, 'Lead Management', 'leads', [['label' => 'Operations & Finance'], ['label' => 'Leads']]); ?>
<section class="admin-section">
  <form class="customer-search" method="get" action="/admin/leads.php">
    <label>Status<select name="status"><option value="">All statuses</option><?php foreach ($statuses as $option): ?><option value="<?= Security::escape($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= Security::escape(ucfirst($option)) ?></option><?php endforeach; ?></select></label>
    <button class="button button-dark" type="submit">Filter</button><a class="button button-outline-dark" href="/admin/leads.php">Clear</a>
  </form>
  <p><?= $total ?> lead<?= $total === 1 ? '' : 's' ?> · Page <?= $page ?> of <?= $pages ?></p>
  <div class="admin-table-wrap"><table class="admin-table visit-admin-table"><thead><tr><th>Customer</th><th>Contact</th><th>Type / interest</th><th>Message</th><th>Received (UTC)</th><th>Assign / status</th></tr></thead><tbody>
  <?php foreach ($leads as $lead): ?>
    <tr><td><a href="/admin/customer.php?id=<?= (int) $lead['customer_id'] ?>"><?= Security::escape($lead['full_name']) ?></a></td><td><?= Security::escape($lead['phone']) ?><br><?= Security::escape((string) ($lead['email'] ?? '')) ?><br><?= Security::escape((string) ($lead['address'] ?? '')) ?></td><td><?= Security::escape(ucwords(str_replace('_', ' ', $lead['enquiry_type']))) ?><br><?= Security::escape(ucwords(str_replace('_', ' ', $lead['interest']))) ?></td><td><?= Security::escape((string) ($lead['message'] ?? '')) ?></td><td><?= Security::escape($lead['created_at']) ?></td><td>
      <form class="visit-update-form" data-admin-form action="/api/admin/leads.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int) $lead['id'] ?>">
        <label>Status<select name="status"><?php foreach ($statuses as $leadStatus): ?><option value="<?= Security::escape($leadStatus) ?>" <?= $lead['status'] === $leadStatus ? 'selected' : '' ?>><?= Security::escape(ucfirst($leadStatus)) ?></option><?php endforeach; ?></select></label>
        <label>Assignee<select name="assigned_to"><option value="">Unassigned</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= (int) $lead['assigned_to'] === (int) $employee['id'] ? 'selected' : '' ?>><?= Security::escape($employee['full_name'] . ' (' . $employee['role_name'] . ')') ?></option><?php endforeach; ?></select></label>
        <label>Lead owner<select name="lead_owner_id"><option value="">Owner follows first assignment</option><?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>" <?= (int) $lead['lead_owner_id'] === (int) $employee['id'] ? 'selected' : '' ?>><?= Security::escape($employee['full_name'] . ' (' . $employee['role_name'] . ')') ?></option><?php endforeach; ?></select></label>
        <input name="owner_change_reason" maxlength="1000" placeholder="Reason required to change existing owner"><button type="submit">Save</button>
      </form>
    </td></tr>
  <?php endforeach; ?>
  <?php if (!$leads): ?><tr><td colspan="6">No enquiries received.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?><nav class="pagination" aria-label="Lead pages"><?php if ($page > 1): ?><a href="/admin/leads.php?<?= Security::escape(http_build_query(['status' => $status, 'page' => $page - 1])) ?>">Previous</a><?php endif; ?><span>Page <?= $page ?> / <?= $pages ?></span><?php if ($page < $pages): ?><a href="/admin/leads.php?<?= Security::escape(http_build_query(['status' => $status, 'page' => $page + 1])) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</section>
<?php adminPageEnd(); ?>
