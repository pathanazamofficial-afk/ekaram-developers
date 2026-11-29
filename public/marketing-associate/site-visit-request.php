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
    "SELECT pl.id, pl.project_id, pl.plot_number, pl.area_sqyd
     FROM plots pl JOIN projects p ON p.id = pl.project_id
     WHERE pl.status = 'available' AND p.status = 'published'
     ORDER BY p.name, CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
)->fetchAll();
$today = (new DateTimeImmutable('now', new DateTimeZone($app['timezone'])))->format('Y-m-d');
associatePageStart($associate, $associateProfile, 'Request a Site Visit', 'site-visit-request', [['label' => 'Site Visit Requests']]);
?>
<section class="admin-section">
  <p>Choose one of the fixed two-hour slots. The request remains pending until Admin confirms it.</p>
  <?php if ($projects): ?>
  <form class="admin-form admin-grid" data-admin-form action="/api/marketing-associate/requests.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="action" value="site_visit_request">
    <label>Customer record<select name="customer_mode" data-customer-mode><?php if ($customers): ?><option value="existing">Existing assigned customer</option><?php endif; ?><option value="new" selected>New customer</option></select></label>
    <label data-existing-customer-field <?= $customers ? '' : 'hidden' ?>>Choose customer<select name="existing_customer_id" data-existing-customer><?php foreach ($customers as $customer): ?><option value="<?= (int) $customer['id'] ?>"><?= Security::escape($customer['full_name'] . ' · ' . $customer['phone']) ?></option><?php endforeach; ?></select></label>
    <div class="full" data-new-customer-fields <?= $customers ? 'hidden' : '' ?>><div class="admin-grid">
      <label>Customer name<input name="customer_name" required maxlength="150"></label>
      <label>Contact number<input name="customer_phone" required maxlength="25"></label>
      <label>Email (optional)<input name="customer_email" type="email" maxlength="190"></label>
    </div></div>
    <label>Project<select name="project_id" data-request-project required><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Plot (optional)<select name="plot_id" data-request-plot><option value="" data-plot-placeholder>No specific plot</option><?php foreach ($plots as $plot): ?><option value="<?= (int) $plot['id'] ?>" data-project-id="<?= (int) $plot['project_id'] ?>">Plot <?= Security::escape($plot['plot_number']) ?> · <?= $plot['area_sqyd'] === null ? 'Area not specified' : Security::escape((string) $plot['area_sqyd']) . ' sq. yds.' ?></option><?php endforeach; ?></select></label>
    <label>Preferred visit date<input name="visit_date" type="date" min="<?= Security::escape($today) ?>" required></label>
    <label>Two-hour time slot<select name="time_slot" required><option value="">Select a time slot</option><option value="slot_1">10:00 AM – 12:00 PM</option><option value="slot_2">12:00 PM – 2:00 PM</option><option value="slot_3">2:00 PM – 4:00 PM</option><option value="slot_4">4:00 PM – 6:00 PM</option></select></label>
    <label>Visitors<input name="visitor_count" type="number" min="1" max="50" value="1" required></label>
    <label>Vehicle<select name="vehicle_type" required><option value="">Select vehicle type</option><option value="own">Own vehicle</option><option value="company">Company vehicle</option></select></label>
    <label>Food preference<select name="preferred_food"><option value="unspecified">Unspecified</option><option value="veg">Vegetarian</option><option value="non_veg">Non-vegetarian</option></select></label>
    <label class="full">Customer address<input name="address" maxlength="500" required></label>
    <label class="full">Request notes<textarea name="message" rows="3" maxlength="2000"></textarea></label>
    <button class="button button-dark full" type="submit">Submit site visit request</button>
  </form>
  <?php else: ?><p class="empty-state">No published projects are available for site visit requests.</p><?php endif; ?>
</section>
<?php associatePageEnd(['/assets/js/marketing-associate-requests.js', '/assets/js/associate-form.js']); ?>
