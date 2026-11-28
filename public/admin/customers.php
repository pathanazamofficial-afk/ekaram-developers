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
$countStatement = $pdo->prepare(
    'SELECT COUNT(*) FROM customers c
     WHERE (:search_name = \'\'
       OR c.full_name LIKE :name_query
       OR c.phone LIKE :phone_query
       OR c.email LIKE :email_query)'
);
$countStatement->execute(['search_name' => $search, 'name_query' => $needle, 'phone_query' => $needle, 'email_query' => $needle]);
$totalCustomers = (int) $countStatement->fetchColumn();
$totalPages = max(1, (int) ceil($totalCustomers / $pageSize));
$page = min($page, $totalPages);
$statement = $pdo->prepare(
    'SELECT c.id, c.full_name, c.phone, c.email, c.address, c.created_at,
            COALESCE(l.lead_count, 0) AS lead_count, l.last_lead_at,
            COALESCE(b.booking_count, 0) AS booking_count
     FROM customers c
     LEFT JOIN (
       SELECT customer_id, COUNT(*) AS lead_count, MAX(created_at) AS last_lead_at
       FROM leads GROUP BY customer_id
     ) l ON l.customer_id = c.id
     LEFT JOIN (
       SELECT customer_id, COUNT(*) AS booking_count FROM bookings GROUP BY customer_id
     ) b ON b.customer_id = c.id
     WHERE (:search_name = \'\'
       OR c.full_name LIKE :name_query
       OR c.phone LIKE :phone_query
       OR c.email LIKE :email_query)
     ORDER BY c.id DESC LIMIT :limit OFFSET :offset'
);
$statement->bindValue('search_name', $search);
$statement->bindValue('name_query', $needle);
$statement->bindValue('phone_query', $needle);
$statement->bindValue('email_query', $needle);
$statement->bindValue('limit', $pageSize, PDO::PARAM_INT);
$statement->bindValue('offset', ($page - 1) * $pageSize, PDO::PARAM_INT);
$statement->execute();
$customers = $statement->fetchAll();
$baseQuery = $search !== '' ? ['q' => $search] : [];
?>
<?php adminPageStart($admin, 'All Customers', 'customers', [['label' => 'Customers'], ['label' => 'All Customers']]); ?>
<section class="admin-section">
  <form class="customer-search" method="get" action="/admin/customers.php">
    <label for="customer-query">Search name, phone or email</label>
    <input id="customer-query" name="q" value="<?= Security::escape($search) ?>" maxlength="100">
    <button class="button button-dark" type="submit">Search</button>
    <a class="button button-outline-dark" href="/admin/customers.php">Clear</a>
  </form>
  <p><?= $totalCustomers ?> customer record<?= $totalCustomers === 1 ? '' : 's' ?> · Page <?= $page ?> of <?= $totalPages ?></p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Customer</th><th>Contact</th><th>Leads</th><th>Bookings</th><th>Last enquiry (UTC)</th><th>Details</th></tr></thead><tbody>
  <?php foreach ($customers as $customer): ?>
    <tr>
      <td><?= Security::escape($customer['full_name']) ?></td>
      <td><?= Security::escape($customer['phone']) ?><br><?= Security::escape((string) ($customer['email'] ?? '')) ?></td>
      <td><?= (int) $customer['lead_count'] ?></td>
      <td><?= (int) $customer['booking_count'] ?></td>
      <td><?= Security::escape((string) ($customer['last_lead_at'] ?? '—')) ?></td>
      <td><a href="/admin/customer.php?id=<?= (int) $customer['id'] ?>&amp;return=<?= rawurlencode('/admin/customers.php?' . http_build_query($baseQuery + ['page' => $page])) ?>">Open customer</a></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$customers): ?><tr><td colspan="6">No customer records found.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="Customer pages">
      <?php if ($page > 1): ?><a href="/admin/customers.php?<?= Security::escape(http_build_query($baseQuery + ['page' => $page - 1])) ?>">Previous</a><?php endif; ?>
      <span>Page <?= $page ?> / <?= $totalPages ?></span>
      <?php if ($page < $totalPages): ?><a href="/admin/customers.php?<?= Security::escape(http_build_query($baseQuery + ['page' => $page + 1])) ?>">Next</a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
<?php adminPageEnd(); ?>
