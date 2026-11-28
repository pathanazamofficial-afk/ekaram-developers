<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projects = $pdo->query("SELECT id, name FROM projects WHERE status = 'published' ORDER BY name")->fetchAll();

$projectId = null;
if (array_key_exists('project_id', $_GET)) {
    $projectId = filter_var($_GET['project_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($projectId === false) {
        http_response_code(400);
        exit('A valid project ID is required.');
    }
}
$requestedPlotId = null;
if (array_key_exists('plot_id', $_GET)) {
    $requestedPlotId = filter_var($_GET['plot_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($requestedPlotId === false) {
        http_response_code(400);
        exit('A valid plot ID is required.');
    }
}

$plots = [];
$selectedPlotId = null;
$plotUnavailable = false;
if ($projectId !== null) {
    $plotStatement = $pdo->prepare(
        "SELECT pl.id, pl.plot_number, pl.dimensions, pl.area_sqyd,
                COALESCE(pl.total_price, ROUND(pl.area_sqyd * p.price_per_sqyd, 2)) AS total_price
         FROM plots pl JOIN projects p ON p.id = pl.project_id
         WHERE pl.project_id = :project_id AND pl.status = 'available' AND p.status = 'published'
           AND COALESCE(pl.total_price, ROUND(pl.area_sqyd * p.price_per_sqyd, 2)) > 0
         ORDER BY CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
    );
    $plotStatement->execute(['project_id' => (int) $projectId]);
    $plots = $plotStatement->fetchAll();
    if ($requestedPlotId !== null) {
        foreach ($plots as $plot) {
            if ((int) $plot['id'] === (int) $requestedPlotId) {
                $selectedPlotId = (int) $requestedPlotId;
                break;
            }
        }
        $plotUnavailable = $selectedPlotId === null;
    }
}
?>
<?php adminPageStart($admin, 'Create Plot Booking', 'booking-create', [['label' => 'Plot Bookings', 'href' => '/admin/bookings.php'], ['label' => 'Create Booking']], '/admin/bookings.php'); ?>
<section class="admin-section">
  <p>Enter the customer details and choose an available plot. The plot will be reserved for 10 hours and must be confirmed by an administrator before the reservation expires.</p>
  <form class="customer-search" method="get" action="/admin/booking-create.php">
    <label for="booking-project">Project</label>
    <select id="booking-project" name="project_id" required>
      <option value="">Select a published project</option>
      <?php foreach ($projects as $project): ?>
        <option value="<?= (int) $project['id'] ?>" <?= $projectId === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button class="button button-dark" type="submit">Show available plots</button>
  </form>

  <?php if ($plotUnavailable): ?><p class="empty-state">That plot is no longer available. Choose another available plot.</p><?php endif; ?>
  <?php if ($projectId !== null && $projects): ?>
    <?php if ($plots): ?>
      <form class="admin-form admin-grid" data-admin-form action="/api/admin/bookings-create.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
        <input type="hidden" name="project_id" value="<?= (int) $projectId ?>">
        <label>Available plot
          <select name="plot_id" required>
            <option value="">Select a plot</option>
            <?php foreach ($plots as $plot): ?>
              <option value="<?= (int) $plot['id'] ?>" <?= $selectedPlotId === (int) $plot['id'] ? 'selected' : '' ?>>
                <?= Security::escape($plot['plot_number']) ?> · <?= Security::escape($plot['dimensions']) ?>
                · <?= $plot['area_sqyd'] === null ? 'area not set' : Security::escape((string) $plot['area_sqyd']) . ' sq. yd.' ?>
                · <?= $plot['total_price'] === null ? 'price not set' : '₹' . Security::escape(Money::format((string) $plot['total_price'])) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Customer name<input name="full_name" required maxlength="150"></label>
        <label>Phone<input name="phone" type="tel" required maxlength="25" pattern="[0-9+() -]{8,25}"></label>
        <label>Email (optional)<input name="email" type="email" maxlength="190"></label>
        <label class="full">Address (optional)<input name="address" maxlength="500"></label>
        <label class="full">Booking notes (optional)<textarea name="notes" rows="3" maxlength="1800"></textarea></label>
        <p class="full">If this phone number already belongs to a customer, their existing contact details will be kept and the booking will be linked to that record.</p>
        <label class="full admin-check"><input name="consent" type="checkbox" value="1" required> The customer has agreed to have their details used for this booking.</label>
        <button class="button button-dark full" type="submit">Reserve plot for 10 hours</button>
      </form>
    <?php else: ?>
      <p class="empty-state">This project has no available plots with a valid price to reserve.</p>
    <?php endif; ?>
  <?php elseif (!$projects): ?>
    <p class="empty-state">There are no published projects available for bookings.</p>
  <?php endif; ?>
</section>
<?php adminPageEnd(); ?>
