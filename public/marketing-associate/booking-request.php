<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$pdo = $associatePdo;
$userId = $associateUserId;
$projects = $pdo->query("SELECT id, name FROM projects WHERE status = 'published' ORDER BY name")->fetchAll();
$statement = $pdo->prepare(
    'SELECT c.id, c.full_name, c.phone FROM customers c
     JOIN leads l ON l.customer_id = c.id WHERE l.assigned_to = :user_id
     GROUP BY c.id, c.full_name, c.phone ORDER BY c.full_name'
);
$statement->execute(['user_id' => $userId]);
$customers = $statement->fetchAll();
$plots = $pdo->query(
    "SELECT pl.id, pl.project_id, pl.plot_number, pl.area_sqyd,
            COALESCE(pl.total_price, ROUND(pl.area_sqyd * p.price_per_sqyd, 2)) AS total_price
     FROM plots pl JOIN projects p ON p.id = pl.project_id
     WHERE pl.status = 'available' AND p.status = 'published'
     ORDER BY p.name, CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
)->fetchAll();
associatePageStart($associate, $associateProfile, 'New Booking Request', 'booking-request', [['label' => 'Booking Requests']]);
?>
<section class="admin-section">
  <p>Booking requests reserve an available plot for 10 hours and remain subject to administrator confirmation.</p>
  <?php if ($projects && $plots): ?>
  <form class="admin-form admin-grid" data-admin-form action="/api/marketing-associate/requests.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="action" value="booking_request">
    <label>Customer record<select name="customer_mode" data-customer-mode><?php if ($customers): ?><option value="existing">Existing assigned customer</option><?php endif; ?><option value="new" selected>New customer</option></select></label>
    <label data-existing-customer-field <?= $customers ? '' : 'hidden' ?>>Choose customer<select name="existing_customer_id" data-existing-customer><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>"><?= Security::escape($customer['full_name'] . ' · ' . $customer['phone']) ?></option><?php endforeach; ?></select></label>
    <div class="full" data-new-customer-fields <?= $customers ? 'hidden' : '' ?>><div class="admin-grid">
      <label>Customer name<input name="customer_name" required maxlength="150"></label>
      <label>Contact number<input name="customer_phone" required maxlength="25"></label>
      <label>Email (optional)<input name="customer_email" type="email" maxlength="190"></label>
    </div></div>
    <label>Project<select name="project_id" data-request-project required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Available plot<select name="plot_id" data-request-plot required><option value="" data-plot-placeholder>Select an available plot</option><?php foreach ($plots as $plot): ?><option value="<?= (int) $plot['id'] ?>" data-project-id="<?= (int) $plot['project_id'] ?>">Plot <?= Security::escape($plot['plot_number']) ?> · <?= $plot['area_sqyd'] === null ? 'Area not specified' : Security::escape((string) $plot['area_sqyd']) . ' sq. yds.' ?> · <?= $plot['total_price'] === null ? 'Price unavailable' : '₹' . Security::escape(Money::format((string) $plot['total_price'])) ?></option><?php endforeach; ?></select></label>
    <label class="full">Customer address<input name="address" maxlength="500"></label>
    <label class="full">Request notes<textarea name="message" rows="3" maxlength="2000"></textarea></label>
    <button class="button button-dark full" type="submit">Submit booking request</button>
  </form>
  <?php else: ?><p class="empty-state">No published projects with available plots can currently accept booking requests.</p><?php endif; ?>
</section>
<section class="admin-section">
  <h2>Recent booking requests</h2>
  <?php
  $statement = $pdo->prepare(
      'SELECT b.booking_reference, b.status, b.total_price, b.created_at, pl.plot_number, p.name AS project_name
       FROM bookings b JOIN plots pl ON pl.id = b.plot_id JOIN projects p ON p.id = pl.project_id
       WHERE b.agent_id = :user_id ORDER BY b.id DESC LIMIT 50'
  );
  $statement->execute(['user_id' => $userId]);
  $bookings = $statement->fetchAll();
  ?>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Reference</th><th>Project</th><th>Plot</th><th>Requested (UTC)</th><th>Amount</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($bookings as $booking): ?><tr><td><?= Security::escape($booking['booking_reference']) ?></td><td><?= Security::escape($booking['project_name']) ?></td><td><?= Security::escape($booking['plot_number']) ?></td><td><?= Security::escape($booking['created_at']) ?></td><td>₹<?= Security::escape(Money::format((string) $booking['total_price'])) ?></td><td><?= Security::escape(ucwords(str_replace('_', ' ', $booking['status']))) ?></td></tr><?php endforeach; ?>
  <?php if (!$bookings): ?><tr><td colspan="6">No booking requests yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php associatePageEnd(['/assets/js/marketing-associate-requests.js', '/assets/js/admin.js']); ?>
