<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$confirmedBookings = $pdo->query(
    "SELECT b.id, b.booking_reference, c.full_name, pl.plot_number, p.name AS project_name
     FROM bookings b JOIN customers c ON c.id = b.customer_id
     JOIN plots pl ON pl.id = b.plot_id JOIN projects p ON p.id = pl.project_id
     WHERE b.status = 'confirmed' ORDER BY b.id DESC"
)->fetchAll();
$milestones = $pdo->query(
    'SELECT bm.id, bm.milestone, bm.completed_at, bm.remarks, b.id AS booking_id,
            b.booking_reference, c.id AS customer_id, c.full_name, pl.plot_number, p.name AS project_name,
            u.full_name AS recorded_by
     FROM booking_milestones bm JOIN bookings b ON b.id = bm.booking_id
     JOIN customers c ON c.id = b.customer_id JOIN plots pl ON pl.id = b.plot_id
     JOIN projects p ON p.id = pl.project_id LEFT JOIN users u ON u.id = bm.recorded_by
     ORDER BY bm.completed_at DESC, bm.id DESC LIMIT 200'
)->fetchAll();
?>
<?php adminPageStart($admin, 'Agreement Management', 'agreements', [['label' => 'Customers'], ['label' => 'Agreement Management']]); ?>
<section class="admin-section">
  <h2>Record agreement or registration milestone</h2>
  <p>Milestones are recorded against confirmed bookings and feed the existing collection-based commission workflow.</p>
  <?php if ($confirmedBookings): ?>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/commission-workflow.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="action" value="complete_milestone">
    <label>Confirmed booking<select name="booking_id" required><?php foreach ($confirmedBookings as $booking): ?><option value="<?= (int) $booking['id'] ?>"><?= Security::escape($booking['booking_reference'] . ' · ' . $booking['full_name'] . ' · ' . $booking['project_name'] . ' / Plot ' . $booking['plot_number']) ?></option><?php endforeach; ?></select></label>
    <label>Milestone<select name="stage" required><option value="agreement">Agreement</option><option value="registration">Registration</option></select></label>
    <label>Completed at<input type="datetime-local" name="completed_at" value="<?= Security::escape((new DateTimeImmutable('now', new DateTimeZone($app['timezone'])))->format('Y-m-d\TH:i')) ?>" required></label>
    <label>Remarks<input name="remarks" maxlength="1000"></label>
    <button class="button button-dark full" type="submit">Record milestone</button>
  </form>
  <?php else: ?><p class="empty-state">Only confirmed bookings can receive agreement or registration milestones.</p><?php endif; ?>
</section>
<section class="admin-section">
  <h2>Recorded milestones</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Milestone</th><th>Booking</th><th>Customer</th><th>Project / plot</th><th>Completed (UTC)</th><th>Recorded by</th><th>Remarks</th></tr></thead><tbody>
  <?php foreach ($milestones as $milestone): ?>
    <tr><td><?= Security::escape(ucfirst($milestone['milestone'])) ?></td><td><a href="/admin/booking.php?id=<?= (int) $milestone['booking_id'] ?>"><?= Security::escape($milestone['booking_reference']) ?></a></td><td><a href="/admin/customer.php?id=<?= (int) $milestone['customer_id'] ?>"><?= Security::escape($milestone['full_name']) ?></a></td><td><?= Security::escape($milestone['project_name'] . ' / ' . $milestone['plot_number']) ?></td><td><?= Security::escape($milestone['completed_at']) ?></td><td><?= Security::escape((string) ($milestone['recorded_by'] ?? 'Unknown')) ?></td><td><?= Security::escape((string) ($milestone['remarks'] ?? '')) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$milestones): ?><tr><td colspan="7">No agreement or registration milestones are recorded.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php adminPageEnd(); ?>
