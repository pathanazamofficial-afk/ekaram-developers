<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$customerId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($customerId === false) {
    http_response_code(400);
    exit('A customer ID is required.');
}
$statement = $pdo->prepare('SELECT * FROM customers WHERE id = :id');
$statement->execute(['id' => $customerId]);
$customer = $statement->fetch();
if ($customer === false) {
    http_response_code(404);
    exit('Customer not found.');
}
$statement = $pdo->prepare(
    'SELECT l.id, l.source, l.enquiry_type, l.interest, l.status, l.message, l.created_at,
            p.name AS project_name, u.full_name AS associate_name
     FROM leads l LEFT JOIN projects p ON p.id = l.project_id
     LEFT JOIN users u ON u.id = l.assigned_to
     WHERE l.customer_id = :customer_id ORDER BY l.id DESC'
);
$statement->execute(['customer_id' => (int) $customerId]);
$leads = $statement->fetchAll();
$statement = $pdo->prepare(
    'SELECT b.id, b.booking_reference, b.status, b.total_price, b.created_at,
            p.name AS project_name, pl.plot_number
     FROM bookings b JOIN plots pl ON pl.id = b.plot_id JOIN projects p ON p.id = pl.project_id
     WHERE b.customer_id = :customer_id ORDER BY b.id DESC'
);
$statement->execute(['customer_id' => (int) $customerId]);
$bookings = $statement->fetchAll();
$statement = $pdo->prepare(
    'SELECT v.id, v.status, v.preferred_start, p.name AS project_name
     FROM site_visits v JOIN projects p ON p.id = v.project_id
     WHERE v.customer_id = :customer_id ORDER BY v.preferred_start DESC'
);
$statement->execute(['customer_id' => (int) $customerId]);
$visits = $statement->fetchAll();
$returnUrl = (string) ($_GET['return'] ?? '/admin/customers.php');
$returnScheme = parse_url($returnUrl, PHP_URL_SCHEME);
$returnHost = parse_url($returnUrl, PHP_URL_HOST);
if (parse_url($returnUrl, PHP_URL_PATH) !== '/admin/customers.php' || $returnScheme !== null || $returnHost !== null) {
    $returnUrl = '/admin/customers.php';
}
?>
<?php adminPageStart($admin, 'Customer Details', 'customer-profile', [['label' => 'Customers', 'href' => '/admin/customers.php'], ['label' => $customer['full_name']]], $returnUrl); ?>
<section class="admin-section">
  <h2>Customer contact</h2>
  <form class="admin-form admin-grid" data-admin-form action="/api/admin/customers.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int) $customerId ?>">
    <label>Full name<input name="full_name" value="<?= Security::escape($customer['full_name']) ?>" required maxlength="150"></label>
    <label>Phone<input name="phone" value="<?= Security::escape($customer['phone']) ?>" required maxlength="25"></label>
    <label>Email<input name="email" type="email" value="<?= Security::escape((string) ($customer['email'] ?? '')) ?>" maxlength="190"></label>
    <label>Address<textarea name="address" maxlength="500"><?= Security::escape((string) ($customer['address'] ?? '')) ?></textarea></label>
    <button class="button button-dark full" type="submit">Save contact details</button>
  </form>
</section>
<section class="admin-section">
  <h2>Leads and enquiries</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Date (UTC)</th><th>Project</th><th>Type / interest</th><th>Status</th><th>Associate</th><th>Message</th></tr></thead><tbody>
  <?php foreach ($leads as $lead): ?>
    <tr><td><?= Security::escape($lead['created_at']) ?></td><td><?= Security::escape((string) ($lead['project_name'] ?? '—')) ?></td><td><?= Security::escape($lead['enquiry_type'] . ' / ' . $lead['interest']) ?></td><td><?= Security::escape($lead['status']) ?></td><td><?= Security::escape((string) ($lead['associate_name'] ?? 'Unassigned')) ?></td><td><?= Security::escape((string) ($lead['message'] ?? '')) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$leads): ?><tr><td colspan="6">No enquiries found for this customer.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-section">
  <h2>Bookings and agreements</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Reference</th><th>Project / plot</th><th>Created</th><th>Amount</th><th>Status</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($bookings as $booking): ?>
    <tr><td><?= Security::escape($booking['booking_reference']) ?></td><td><?= Security::escape($booking['project_name'] . ' / ' . $booking['plot_number']) ?></td><td><?= Security::escape($booking['created_at']) ?></td><td>₹<?= Security::escape(Money::format((string) $booking['total_price'])) ?></td><td><?= Security::escape($booking['status']) ?></td><td><a href="/admin/booking.php?id=<?= (int) $booking['id'] ?>">Open booking</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$bookings): ?><tr><td colspan="6">No bookings for this customer.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<section class="admin-section">
  <h2>Site visits</h2>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Request</th><th>Project</th><th>Visit time (UTC)</th><th>Status</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($visits as $visit): ?>
    <tr><td>SV-<?= sprintf('%06d', (int) $visit['id']) ?></td><td><?= Security::escape($visit['project_name']) ?></td><td><?= Security::escape($visit['preferred_start']) ?></td><td><?= Security::escape($visit['status']) ?></td><td><a href="/admin/site-visit.php?id=<?= (int) $visit['id'] ?>">Open request</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$visits): ?><tr><td colspan="5">No site visits for this customer.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php adminPageEnd(); ?>
