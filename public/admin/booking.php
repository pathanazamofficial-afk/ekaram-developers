<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$bookingId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($bookingId === false) {
    http_response_code(400);
    exit('A booking ID is required.');
}
$statement = $pdo->prepare(
    'SELECT b.*, c.id AS customer_id, c.full_name, c.phone, c.email, c.address,
            pl.plot_number, pl.status AS plot_status, p.name AS project_name,
            agent.full_name AS associate_name, confirmer.full_name AS confirmed_by_name,
            booking_lead.source AS lead_source
     FROM bookings b JOIN customers c ON c.id = b.customer_id
     JOIN plots pl ON pl.id = b.plot_id JOIN projects p ON p.id = pl.project_id
     LEFT JOIN leads booking_lead ON booking_lead.id = b.lead_id
     LEFT JOIN users agent ON agent.id = b.agent_id
     LEFT JOIN users confirmer ON confirmer.id = b.confirmed_by
     WHERE b.id = :id'
);
$statement->execute(['id' => $bookingId]);
$booking = $statement->fetch();
if ($booking === false) {
    http_response_code(404);
    exit('Booking not found.');
}
$statement = $pdo->prepare(
    'SELECT h.old_status, h.new_status, h.note, h.created_at, u.full_name AS actor_name
     FROM booking_status_history h LEFT JOIN users u ON u.id = h.changed_by
     WHERE h.booking_id = :id ORDER BY h.id DESC'
);
$statement->execute(['id' => (int) $bookingId]);
$history = $statement->fetchAll();
$statement = $pdo->prepare(
    'SELECT milestone, completed_at, remarks FROM booking_milestones WHERE booking_id = :id ORDER BY completed_at'
);
$statement->execute(['id' => (int) $bookingId]);
$milestones = $statement->fetchAll();
$statement = $pdo->prepare(
    "SELECT id, plot_number FROM plots WHERE project_id = (SELECT project_id FROM plots WHERE id = :plot_id)
     AND (status = 'available' OR id = :current_id) ORDER BY CAST(plot_number AS UNSIGNED), plot_number"
);
$statement->execute(['plot_id' => (int) $booking['plot_id'], 'current_id' => (int) $booking['plot_id']]);
$availablePlots = $statement->fetchAll();
$returnUrl = (string) ($_GET['return'] ?? '/admin/bookings.php');
$returnScheme = parse_url($returnUrl, PHP_URL_SCHEME);
$returnHost = parse_url($returnUrl, PHP_URL_HOST);
if (parse_url($returnUrl, PHP_URL_PATH) !== '/admin/bookings.php' || $returnScheme !== null || $returnHost !== null) {
    $returnUrl = '/admin/bookings.php';
}
?>
<?php adminPageStart($admin, 'Booking Details', 'booking-profile', [['label' => 'Plot Bookings', 'href' => '/admin/bookings.php'], ['label' => $booking['booking_reference']]], $returnUrl); ?>
<section class="admin-section">
  <h2><?= Security::escape($booking['booking_reference']) ?></h2>
  <div class="admin-stat-grid">
    <div><strong><?= Security::escape(ucwords(str_replace('_', ' ', $booking['status']))) ?></strong><span>Booking status</span></div>
    <div><strong>₹<?= Security::escape(Money::format((string) $booking['total_price'])) ?></strong><span>Booking amount</span></div>
    <div><strong><?= Security::escape($booking['plot_status']) ?></strong><span>Plot status</span></div>
  </div>
  <p><strong>Customer:</strong> <a href="/admin/customer.php?id=<?= (int) $booking['customer_id'] ?>"><?= Security::escape($booking['full_name']) ?></a> · <?= Security::escape($booking['phone']) ?> · <?= Security::escape((string) ($booking['email'] ?? '')) ?></p>
  <p><strong>Address:</strong> <?= Security::escape((string) ($booking['address'] ?? '')) ?></p>
  <p><strong>Project / plot:</strong> <?= Security::escape($booking['project_name'] . ' / ' . $booking['plot_number']) ?></p>
  <p><strong>Created:</strong> <?= Security::escape($booking['reserved_at']) ?> UTC</p>
  <p><strong>Associate / source:</strong> <?= Security::escape((string) ($booking['associate_name'] ?? ($booking['lead_source'] === 'admin' ? 'Admin-created booking' : 'Public enquiry'))) ?> · <strong>Confirmed by:</strong> <?= Security::escape((string) ($booking['confirmed_by_name'] ?? '—')) ?></p>
  <?php if (in_array($booking['status'], ['reserved', 'pending_approval'], true)): ?>
    <div class="admin-actions">
      <?php foreach (['confirm' => 'Confirm booking', 'cancel' => 'Cancel reservation'] as $action => $label): ?>
        <form data-admin-form data-confirm="<?= $action === 'cancel' ? 'Cancel this unconfirmed booking?' : '' ?>" action="/api/admin/bookings.php" method="post">
          <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int) $bookingId ?>"><input type="hidden" name="action" value="<?= Security::escape($action) ?>">
          <button class="button <?= $action === 'cancel' ? 'button-danger' : 'button-dark' ?>" type="submit"><?= Security::escape($label) ?></button>
        </form>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if ($booking['status'] === 'confirmed'): ?>
    <form data-admin-form data-confirm="Cancel this booking? The plot status will not change automatically." action="/api/admin/bookings.php" method="post">
      <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int) $bookingId ?>"><input type="hidden" name="action" value="cancel">
      <button class="button button-danger" type="submit">Cancel booking</button>
    </form>
  <?php endif; ?>
</section>
<section class="admin-section">
  <h2>Edit booking</h2>
  <p>To edit customer contact details, open the customer link above. Price changes and plot transfers are blocked when payment, commission or agreement records exist. A confirmed transfer changes the old plot to Available and the new plot to Booked.</p>
  <form class="admin-form admin-grid" data-admin-form data-current-plot="<?= (int) $booking['plot_id'] ?>" action="/api/admin/booking-details.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int) $bookingId ?>">
    <label>Plot<select name="plot_id"><?php foreach ($availablePlots as $availablePlot): ?><option value="<?= (int) $availablePlot['id'] ?>" <?= (int) $availablePlot['id'] === (int) $booking['plot_id'] ? 'selected' : '' ?>><?= Security::escape($availablePlot['plot_number']) ?></option><?php endforeach; ?></select></label>
    <label>Booking price<input name="total_price" type="number" min="0.01" step="0.01" required value="<?= Security::escape((string) $booking['total_price']) ?>"></label>
    <label class="full">Remarks<textarea name="admin_remarks" maxlength="2000" rows="3"><?= Security::escape((string) ($booking['admin_remarks'] ?? '')) ?></textarea></label>
    <label><input type="checkbox" name="confirm_transfer" value="1"> Confirm releasing the old plot and booking the new plot when transferring</label>
    <button class="button button-dark" type="submit">Save booking changes</button>
  </form>
</section>
<section class="admin-section">
  <h2>Agreement and registration milestones</h2>
  <p><a href="/admin/agreements.php">Open Agreement Management</a></p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Milestone</th><th>Completed (UTC)</th><th>Remarks</th></tr></thead><tbody>
  <?php foreach ($milestones as $milestone): ?><tr><td><?= Security::escape(ucfirst($milestone['milestone'])) ?></td><td><?= Security::escape($milestone['completed_at']) ?></td><td><?= Security::escape((string) ($milestone['remarks'] ?? '')) ?></td></tr><?php endforeach; ?>
  <?php if (!$milestones): ?><tr><td colspan="3">No milestones recorded.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-section">
  <h2>Status history</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Previous</th><th>New</th><th>Changed by</th><th>Note</th><th>Date (UTC)</th></tr></thead><tbody>
  <?php foreach ($history as $entry): ?><tr><td><?= Security::escape((string) ($entry['old_status'] ?? 'Created')) ?></td><td><?= Security::escape($entry['new_status']) ?></td><td><?= Security::escape((string) ($entry['actor_name'] ?? 'System')) ?></td><td><?= Security::escape((string) ($entry['note'] ?? '')) ?></td><td><?= Security::escape($entry['created_at']) ?></td></tr><?php endforeach; ?>
  <?php if (!$history): ?><tr><td colspan="5">No status history.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php adminPageEnd(); ?>
