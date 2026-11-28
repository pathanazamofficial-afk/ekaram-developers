<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$search = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($search) > 100) {
    $search = mb_substr($search, 0, 100);
}
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$statuses = ['reserved', 'pending_approval', 'confirmed', 'cancelled', 'expired'];
if (!in_array($statusFilter, $statuses, true)) {
    $statusFilter = '';
}
$page = max(1, (int) filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]));
$pageSize = 50;
$needle = '%' . $search . '%';
$filters = [];
$params = [];
if ($search !== '') {
    $filters[] = '(b.booking_reference LIKE :reference_search OR c.full_name LIKE :name_search OR c.phone LIKE :phone_search OR pl.plot_number LIKE :plot_search)';
    $params += ['reference_search' => $needle, 'name_search' => $needle, 'phone_search' => $needle, 'plot_search' => $needle];
}
if ($statusFilter !== '') {
    $filters[] = 'b.status = :status';
    $params['status'] = $statusFilter;
}
$where = $filters ? 'WHERE ' . implode(' AND ', $filters) : '';
$count = $pdo->prepare(
    "SELECT COUNT(*) FROM bookings b JOIN customers c ON c.id = b.customer_id
     JOIN plots pl ON pl.id = b.plot_id $where"
);
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$statement = $pdo->prepare(
    "SELECT b.id, b.booking_reference, b.status, b.reservation_expires_at, b.total_price,
            b.created_at, c.id AS customer_id, c.full_name, c.phone, pl.plot_number, p.name AS project_name
     FROM bookings b JOIN customers c ON c.id = b.customer_id
     JOIN plots pl ON pl.id = b.plot_id JOIN projects p ON p.id = pl.project_id
     $where ORDER BY b.id DESC LIMIT :limit OFFSET :offset"
);
foreach ($params as $key => $value) {
    $statement->bindValue($key, $value);
}
$statement->bindValue('limit', $pageSize, PDO::PARAM_INT);
$statement->bindValue('offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
$statement->execute();
$bookings = $statement->fetchAll();
$base = array_filter(['q' => $search, 'status' => $statusFilter], static fn(string $value): bool => $value !== '');
?>
<?php adminPageStart($admin, 'Booking List', 'bookings', [['label' => 'Plot Bookings'], ['label' => 'Booking List']]); ?>
<section class="admin-section">
  <p><a class="button button-dark" href="/admin/booking-create.php">Create plot booking</a></p>
  <form class="customer-search" method="get" action="/admin/bookings.php">
    <label>Search reference, customer or plot<input name="q" value="<?= Security::escape($search) ?>" maxlength="100"></label>
    <label>Status<select name="status"><option value="">All statuses</option><?php foreach ($statuses as $status): ?><option value="<?= Security::escape($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= Security::escape(ucwords(str_replace('_', ' ', $status))) ?></option><?php endforeach; ?></select></label>
    <button class="button button-dark" type="submit">Filter</button>
    <a class="button button-outline-dark" href="/admin/bookings.php">Clear</a>
  </form>
  <p><?= $total ?> booking<?= $total === 1 ? '' : 's' ?> · Page <?= $page ?> of <?= $pages ?></p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Reference</th><th>Customer</th><th>Project / plot</th><th>Amount</th><th>Expires (UTC)</th><th>Status / action</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($bookings as $booking): ?>
    <tr>
      <td><?= Security::escape($booking['booking_reference']) ?></td>
      <td><a href="/admin/customer.php?id=<?= (int) $booking['customer_id'] ?>"><?= Security::escape($booking['full_name']) ?></a><br><?= Security::escape($booking['phone']) ?></td>
      <td><?= Security::escape($booking['project_name'] . ' / ' . $booking['plot_number']) ?></td>
      <td>₹<?= Security::escape(Money::format((string) $booking['total_price'])) ?></td>
      <td><?= Security::escape($booking['reservation_expires_at']) ?></td>
      <td>
        <?php if (in_array($booking['status'], ['reserved', 'pending_approval'], true)): ?>
          <?php foreach (['confirm' => 'Confirm', 'cancel' => 'Cancel'] as $action => $label): ?>
            <form data-admin-form data-confirm="<?= $action === 'cancel' ? 'Cancel this unconfirmed booking?' : '' ?>" action="/api/admin/bookings.php" method="post">
              <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
              <input type="hidden" name="id" value="<?= (int) $booking['id'] ?>">
              <input type="hidden" name="action" value="<?= Security::escape($action) ?>">
              <button type="submit"><?= Security::escape($label) ?></button>
            </form>
          <?php endforeach; ?>
        <?php else: ?><?= Security::escape(ucwords(str_replace('_', ' ', $booking['status']))) ?><?php endif; ?>
      </td>
      <td><a href="/admin/booking.php?id=<?= (int) $booking['id'] ?>&amp;return=<?= rawurlencode('/admin/bookings.php?' . http_build_query($base + ['page' => $page])) ?>">Open booking</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$bookings): ?><tr><td colspan="7">No bookings match these filters.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?><nav class="pagination" aria-label="Booking pages"><?php if ($page > 1): ?><a href="/admin/bookings.php?<?= Security::escape(http_build_query($base + ['page' => $page - 1])) ?>">Previous</a><?php endif; ?><span>Page <?= $page ?> / <?= $pages ?></span><?php if ($page < $pages): ?><a href="/admin/bookings.php?<?= Security::escape(http_build_query($base + ['page' => $page + 1])) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</section>
<?php adminPageEnd(); ?>
