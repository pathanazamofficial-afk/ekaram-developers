<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$statement = $associatePdo->prepare(
    'SELECT c.id, c.full_name, c.phone, c.email, c.address, COUNT(DISTINCT l.id) AS lead_count,
            MAX(l.created_at) AS latest_lead
     FROM customers c JOIN leads l ON l.customer_id = c.id
     WHERE l.assigned_to = :user_id
     GROUP BY c.id, c.full_name, c.phone, c.email, c.address
     ORDER BY latest_lead DESC, c.full_name'
);
$statement->execute(['user_id' => $associateUserId]);
$customers = $statement->fetchAll();
associatePageStart($associate, $associateProfile, 'My Customers', 'customers', [['label' => 'My Customers']]);
?>
<section class="admin-section">
  <p>Only customers with leads assigned to your account are listed here.</p>
  <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Customer</th><th>Phone</th><th>Email</th><th>Address</th><th>Assigned leads</th><th>Latest enquiry (UTC)</th></tr></thead><tbody>
  <?php foreach ($customers as $customer): ?><tr><td><?= Security::escape($customer['full_name']) ?></td><td><?= Security::escape($customer['phone']) ?></td><td><?= Security::escape((string) ($customer['email'] ?? '')) ?></td><td><?= Security::escape((string) ($customer['address'] ?? '')) ?></td><td><?= (int) $customer['lead_count'] ?></td><td><?= Security::escape($customer['latest_lead']) ?></td></tr><?php endforeach; ?>
  <?php if (!$customers): ?><tr><td colspan="6">No customers are assigned to your account yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php associatePageEnd(); ?>
