<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$activeVersion = $pdo->query(
    'SELECT version_no FROM commission_rule_versions
     WHERE effective_from <= UTC_TIMESTAMP() ORDER BY version_no DESC LIMIT 1'
)->fetchColumn();
$requiredCodes = [
    'marketing_manager' => 'Marketing Manager',
    'deputy_manager' => 'Deputy Manager',
    'assistant_general_manager' => 'Assistant General Manager',
    'deputy_general_manager' => 'Deputy General Manager',
    'deputy_director' => 'Deputy Director',
];
$rates = array_fill_keys(array_keys($requiredCodes), '0.00');
$companyRate = '100.00';
if ($activeVersion !== false) {
    $statement = $pdo->prepare(
        'SELECT recipient_code, percentage FROM commission_rule_versions WHERE version_no = :version'
    );
    $statement->execute(['version' => (int) $activeVersion]);
    foreach ($statement->fetchAll() as $row) {
        if (array_key_exists($row['recipient_code'], $rates)) {
            $rates[$row['recipient_code']] = (string) $row['percentage'];
        } elseif ($row['recipient_code'] === 'company') {
            $companyRate = (string) $row['percentage'];
        }
    }
}
$versions = $pdo->query(
    'SELECT version_no, MIN(effective_from) AS effective_from, MAX(created_by) AS created_by
     FROM commission_rule_versions GROUP BY version_no ORDER BY version_no DESC LIMIT 20'
)->fetchAll();
$bookings = $pdo->query(
    "SELECT b.id, b.booking_reference, b.total_price, c.full_name, pl.plot_number, p.name AS project_name
     FROM bookings b JOIN customers c ON c.id = b.customer_id
     JOIN plots pl ON pl.id = b.plot_id JOIN projects p ON p.id = pl.project_id
     WHERE b.status = 'confirmed' ORDER BY b.id DESC LIMIT 300"
)->fetchAll();
$collections = $pdo->query(
    "SELECT pc.id, pc.booking_id, pc.amount, pc.received_at, pc.payment_method, pc.payment_reference,
            pc.status, pc.admin_remarks, b.booking_reference, c.full_name, pl.plot_number
     FROM plot_collections pc JOIN bookings b ON b.id = pc.booking_id
     JOIN customers c ON c.id = b.customer_id JOIN plots pl ON pl.id = b.plot_id
     WHERE pc.status IN ('pending','verified')
     ORDER BY CASE pc.status WHEN 'pending' THEN 0 ELSE 1 END, pc.received_at DESC LIMIT 200"
)->fetchAll();
$batches = $pdo->query(
    "SELECT cb.id, cb.stage, cb.status, cb.collected_to_date, cb.eligible_collection, cb.rule_version,
            b.booking_reference, c.full_name, pl.plot_number,
            COUNT(cm.id) AS recipient_count, COALESCE(SUM(cm.amount), 0) AS total_commission
     FROM commission_batches cb JOIN bookings b ON b.id = cb.booking_id
     JOIN customers c ON c.id = b.customer_id JOIN plots pl ON pl.id = b.plot_id
     LEFT JOIN commissions cm ON cm.batch_id = cb.id
     WHERE cb.status IN ('pending','held')
     GROUP BY cb.id ORDER BY cb.created_at DESC LIMIT 100"
)->fetchAll();
$localNow = (new DateTimeImmutable('now', new DateTimeZone($app['timezone'])))->format('Y-m-d\TH:i');
?>
<?php adminPageStart($admin, 'Commission Rules & Workflow', 'commission', [['label' => 'Operations & Finance'], ['label' => 'Commission']]); ?>
<section class="admin-section">
  <h2>Active commission distribution</h2>
  <p>Associate shares are percentages of eligible collections and must total no more than the 12% commission pool. The company retains the remainder.</p>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/commission-rules.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <?php foreach ($requiredCodes as $code => $label): ?><label><?= Security::escape($label) ?> (%)<input type="number" name="rates[<?= Security::escape($code) ?>]" min="0" max="12" step="0.01" value="<?= Security::escape($rates[$code]) ?>" required></label><?php endforeach; ?>
    <label>Company retained (%)<input value="<?= Security::escape($companyRate) ?>" readonly></label>
    <p class="full">Current rule version: <?= $activeVersion === false ? 'Not configured' : (int) $activeVersion ?>. Saving creates a new version; historical commission batches retain their original version.</p>
    <button class="button button-dark full" type="submit">Save commission version</button>
  </form>
  <h3>Recent versions</h3>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Version</th><th>Effective from (UTC)</th><th>Created by</th></tr></thead><tbody>
  <?php foreach ($versions as $version): ?><tr><td><?= (int) $version['version_no'] ?></td><td><?= Security::escape($version['effective_from']) ?></td><td><?= (int) $version['created_by'] ?></td></tr><?php endforeach; ?>
  <?php if (!$versions): ?><tr><td colspan="3">No commission rules have been configured.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-section">
  <h2>Record customer collection</h2>
  <?php if ($bookings): ?>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/commission-workflow.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="record_collection">
    <label>Confirmed booking<select name="booking_id" required><?php foreach ($bookings as $booking): ?><option value="<?= (int) $booking['id'] ?>"><?= Security::escape($booking['booking_reference'] . ' · ' . $booking['full_name'] . ' · ' . $booking['project_name'] . ' / Plot ' . $booking['plot_number']) ?> · ₹<?= Security::escape(Money::format((string) $booking['total_price'])) ?></option><?php endforeach; ?></select></label>
    <label>Amount (INR)<input name="amount" type="number" min="0.01" step="0.01" required></label>
    <label>Received at<input name="received_at" type="datetime-local" value="<?= Security::escape($localNow) ?>" required></label>
    <label>Payment method<input name="payment_method" maxlength="50"></label>
    <label class="full">Payment reference<input name="payment_reference" maxlength="150"></label>
    <button class="button button-dark full" type="submit">Record collection for verification</button>
  </form>
  <?php else: ?><p class="empty-state">Only confirmed bookings can receive collections.</p><?php endif; ?>
</section>
<section class="admin-section">
  <h2>Collections awaiting verification or available for reversal</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Booking / customer</th><th>Plot</th><th>Amount</th><th>Received (UTC)</th><th>Reference</th><th>Review</th></tr></thead><tbody>
  <?php foreach ($collections as $collection): ?><tr><td><?= Security::escape($collection['booking_reference']) ?><br><?= Security::escape($collection['full_name']) ?></td><td><?= Security::escape($collection['plot_number']) ?></td><td>₹<?= Security::escape(Money::format((string) $collection['amount'])) ?></td><td><?= Security::escape($collection['received_at']) ?></td><td><?= Security::escape((string) ($collection['payment_reference'] ?? '')) ?></td><td>
    <?php if ($collection['status'] === 'pending'): ?>
      <?php foreach (['verified' => 'Verify', 'rejected' => 'Reject'] as $decision => $label): ?><form class="visit-update-form" data-admin-form action="/api/admin/commission-workflow.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="review_collection"><input type="hidden" name="collection_id" value="<?= (int) $collection['id'] ?>"><input type="hidden" name="status" value="<?= Security::escape($decision) ?>"><label>Remarks<input name="remarks" maxlength="1000" <?= $decision === 'rejected' ? 'required' : '' ?>></label><button type="submit"><?= Security::escape($label) ?></button></form><?php endforeach; ?>
    <?php else: ?><form class="visit-update-form" data-admin-form data-confirm="Reverse this verified collection? This is unavailable if an existing commission milestone includes it." action="/api/admin/commission-workflow.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="review_collection"><input type="hidden" name="collection_id" value="<?= (int) $collection['id'] ?>"><input type="hidden" name="status" value="reversed"><label>Reversal reason<input name="remarks" maxlength="1000" required></label><button class="button-danger" type="submit">Reverse collection</button></form><?php endif; ?>
  </td></tr><?php endforeach; ?>
  <?php if (!$collections): ?><tr><td colspan="6">No collections awaiting review.</td></tr><?php endif; ?>
  </tbody></table></div>
  <p><a href="/admin/agreements.php">Manage agreement and registration milestones</a> · <a href="/admin/commission-report.php">Open commission reports</a></p>
</section>
<section class="admin-section">
  <h2>Commission batches awaiting review</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Booking / customer</th><th>Plot</th><th>Milestone</th><th>Eligible collection</th><th>Commission total</th><th>Review</th></tr></thead><tbody>
  <?php foreach ($batches as $batch): ?><tr><td><?= Security::escape($batch['booking_reference']) ?><br><?= Security::escape($batch['full_name']) ?></td><td><?= Security::escape($batch['plot_number']) ?></td><td><?= Security::escape(ucfirst($batch['stage'])) ?> · <?= Security::escape($batch['status']) ?> · v<?= (int) $batch['rule_version'] ?></td><td>₹<?= Security::escape(Money::format((string) $batch['eligible_collection'])) ?></td><td>₹<?= Security::escape(Money::format((string) $batch['total_commission'])) ?></td><td>
    <?php foreach (['approve' => 'Approve', 'hold' => 'Hold', 'reject' => 'Reject'] as $decision => $label): ?><form class="visit-update-form" data-admin-form action="/api/admin/commission-workflow.php" method="post"><input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="action" value="review_batch"><input type="hidden" name="batch_id" value="<?= (int) $batch['id'] ?>"><input type="hidden" name="decision" value="<?= Security::escape($decision) ?>"><label>Remarks<input name="remarks" maxlength="1000" <?= $decision === 'reject' ? 'required' : '' ?>></label><button type="submit"><?= Security::escape($label) ?></button></form><?php endforeach; ?>
  </td></tr><?php endforeach; ?>
  <?php if (!$batches): ?><tr><td colspan="6">No commission batches are awaiting review.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php adminPageEnd(); ?>
