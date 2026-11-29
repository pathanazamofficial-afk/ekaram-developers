<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$stats = $pdo->query(
    "SELECT
       (SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
        WHERE r.code = 'marketing_associate' AND u.account_status = 'active') AS active_associates,
       (SELECT COUNT(*) FROM leads WHERE status = 'new') AS new_leads,
       (SELECT COUNT(*) FROM customers) AS customers,
       (SELECT COUNT(*) FROM plots WHERE status = 'available') AS available_plots,
       (SELECT COUNT(*) FROM bookings WHERE status IN ('reserved','pending_approval')) AS awaiting_bookings,
       (SELECT COUNT(*) FROM site_visits WHERE status = 'requested') AS pending_visits,
       (SELECT COUNT(*) FROM withdrawal_requests WHERE status = 'requested') AS pending_withdrawals,
       (SELECT COUNT(*) FROM projects WHERE status = 'published') AS published_projects"
)->fetch();
$plotCounts = array_fill_keys(array_keys(PlotStatus::LABELS), 0);
foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM plots GROUP BY status') as $row) {
    if (!array_key_exists($row['status'], $plotCounts)) {
        throw new RuntimeException('Unknown plot status in the database');
    }
    $plotCounts[$row['status']] = (int) $row['total'];
}
adminPageStart($admin, 'Dashboard', 'dashboard', [['label' => 'Overview']]);
?>
<section class="admin-section" data-live-plot-sync="admin">
  <h2>Plot inventory</h2>
  <div class="admin-stat-grid">
    <div><strong data-plot-total><?= array_sum($plotCounts) ?></strong><span>Total plots</span></div>
    <?php foreach (PlotStatus::LABELS as $status => $label): ?>
      <div class="plot-status-stat" data-plot-status-color="<?= Security::escape($status) ?>"><strong data-plot-count="<?= Security::escape($status) ?>"><?= $plotCounts[$status] ?></strong><span><?= Security::escape($label) ?></span></div>
    <?php endforeach; ?>
  </div>
</section>
<section class="admin-stat-grid" aria-label="Business overview">
  <?php foreach ([
      'active_associates' => 'Active Marketing Associates',
      'new_leads' => 'New leads',
      'customers' => 'Customers',
      'available_plots' => 'Available plots',
      'awaiting_bookings' => 'Awaiting bookings',
      'pending_visits' => 'Pending site visits',
      'pending_withdrawals' => 'Withdrawal requests',
      'published_projects' => 'Published projects',
  ] as $key => $label): ?>
    <div <?= $key === 'available_plots' ? 'class="plot-status-stat" data-plot-status-color="available"' : '' ?>><strong <?= $key === 'available_plots' ? 'data-plot-count="available"' : '' ?>><?= (int) $stats[$key] ?></strong><span><?= Security::escape($label) ?></span></div>
  <?php endforeach; ?>
</section>
<section class="admin-section">
  <h2>Workspaces</h2>
  <div class="admin-actions">
    <a class="button button-dark" href="/admin/associate-create.php">Create Associate</a>
    <a class="button button-dark" href="/admin/associate-login-management.php">Associate Management</a>
    <a class="button button-dark" href="/admin/customers.php">Customers</a>
    <a class="button button-dark" href="/admin/plots.php">Plot Inventory</a>
    <a class="button button-dark" href="/admin/bookings.php">Bookings</a>
    <a class="button button-dark" href="/admin/site-visits.php">Site Visits</a>
    <a class="button button-outline-dark" href="/admin/leads.php">Leads</a>
    <a class="button button-outline-dark" href="/admin/commission-rules.php">Commission</a>
    <a class="button button-outline-dark" href="/admin/reports.php">Reports</a>
    <a class="button button-outline-dark" href="/" target="_blank" rel="noopener">View website</a>
  </div>
</section>
<section class="admin-section">
  <h2>Website content</h2>
  <p>Manage public-facing project information on the corresponding pages.</p>
  <div class="admin-actions">
    <a class="button button-outline-dark" href="/admin/projects.php">Projects</a>
    <a class="button button-outline-dark" href="/admin/project-specifications.php">Specifications</a>
    <a class="button button-outline-dark" href="/admin/amenities.php">Amenities</a>
    <a class="button button-outline-dark" href="/admin/project-gallery.php">Photo gallery</a>
  </div>
</section>
<?php adminPageEnd(['/assets/js/admin.js', '/assets/js/live-plot-status.js']); ?>
