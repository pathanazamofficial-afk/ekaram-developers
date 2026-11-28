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
$page = max(1, (int) filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]));
$pageSize = 50;
$needle = '%' . $search . '%';
$count = $pdo->prepare(
    "SELECT COUNT(*) FROM bookings b JOIN customers c ON c.id = b.customer_id
     WHERE b.status = 'confirmed'
       AND (:search = '' OR c.full_name LIKE :name_search OR c.phone LIKE :phone_search OR b.booking_reference LIKE :reference_search)"
);
$count->execute(['search' => $search, 'name_search' => $needle, 'phone_search' => $needle, 'reference_search' => $needle]);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $pageSize));
$page = min($page, $pages);
$statement = $pdo->prepare(
    "SELECT b.id, b.booking_reference, b.total_price, b.confirmed_at, c.id AS customer_id,
            c.full_name, c.phone, p.name AS project_name, pl.plot_number
     FROM bookings b JOIN customers c ON c.id = b.customer_id
     JOIN plots pl ON pl.id = b.plot_id JOIN projects p ON p.id = pl.project_id
     WHERE b.status = 'confirmed'
       AND (:search = '' OR c.full_name LIKE :name_search OR c.phone LIKE :phone_search OR b.booking_reference LIKE :reference_search)
     ORDER BY b.confirmed_at DESC, b.id DESC LIMIT :limit OFFSET :offset"
);
$statement->bindValue('search', $search);
$statement->bindValue('name_search', $needle);
$statement->bindValue('phone_search', $needle);
$statement->bindValue('reference_search', $needle);
$statement->bindValue('limit', $pageSize, PDO::PARAM_INT);
$statement->bindValue('offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
$statement->execute();
$rows = $statement->fetchAll();
$base = $search !== '' ? ['q' => $search] : [];
?>
<?php adminPageStart($admin, 'Booked Customers', 'booked-customers', [['label' => 'Customers'], ['label' => 'Booked Customers']]); ?>
<section class="admin-section">
  <form class="customer-search" method="get" action="/admin/booked-customers.php">
    <label>Search customer or booking<input name="q" value="<?= Security::escape($search) ?>" maxlength="100"></label>
    <button class="button button-dark" type="submit">Search</button>
    <a class="button button-outline-dark" href="/admin/booked-customers.php">Clear</a>
  </form>
  <p><?= $total ?> confirmed booking<?= $total === 1 ? '' : 's' ?> · Page <?= $page ?> of <?= $pages ?></p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Customer</th><th>Booking</th><th>Project / plot</th><th>Confirmed</th><th>Amount</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($rows as $row): ?>
    <tr><td><a href="/admin/customer.php?id=<?= (int) $row['customer_id'] ?>"><?= Security::escape($row['full_name']) ?></a><br><?= Security::escape($row['phone']) ?></td><td><?= Security::escape($row['booking_reference']) ?></td><td><?= Security::escape($row['project_name'] . ' / ' . $row['plot_number']) ?></td><td><?= Security::escape((string) $row['confirmed_at']) ?></td><td>₹<?= Security::escape(Money::format((string) $row['total_price'])) ?></td><td><a href="/admin/booking.php?id=<?= (int) $row['id'] ?>">Open booking</a></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6">No confirmed bookings match this search.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($pages > 1): ?><nav class="pagination" aria-label="Booked customers pages"><?php if ($page > 1): ?><a href="/admin/booked-customers.php?<?= Security::escape(http_build_query($base + ['page' => $page - 1])) ?>">Previous</a><?php endif; ?><span>Page <?= $page ?> / <?= $pages ?></span><?php if ($page < $pages): ?><a href="/admin/booked-customers.php?<?= Security::escape(http_build_query($base + ['page' => $page + 1])) ?>">Next</a><?php endif; ?></nav><?php endif; ?>
</section>
<?php adminPageEnd(); ?>
