<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$projectStatement = $pdo->prepare(
    "SELECT id, name FROM projects WHERE name LIKE :project_name ORDER BY id DESC LIMIT 1"
);
$projectStatement->execute(['project_name' => '%Quantum City%']);
$project = $projectStatement->fetch();
if ($project === false) {
    http_response_code(404);
    exit('Quantum City project not found.');
}

$plots = PlotMapService::load($pdo, (int) $project['id'], true);
foreach ($plots as &$plot) {
    $remarks = array_filter([
        $plot['plot_note'] ?? null,
        $plot['booking_note'] ?? null,
        $plot['payment_remarks'] ?? null,
        $plot['site_visit_notes'] ?? null,
    ], static fn(?string $remark): bool => $remark !== null && trim($remark) !== '');
    $plot['remarks'] = implode(' · ', $remarks);
    $plot['agreement_status'] = $plot['agreement_status'] !== null
        ? 'Completed on ' . $plot['agreement_status']
        : 'Not recorded';
    $plot['registration_status'] = $plot['registration_status'] !== null
        ? 'Completed on ' . $plot['registration_status']
        : 'Not recorded';
}
unset($plot);
?>
<?php adminPageStart($admin, 'Interactive Map', 'interactive-map', [['label' => 'Layout Management', 'href' => '/admin/plots.php'], ['label' => 'Interactive Map']], '/admin/plots.php'); ?>
<section class="admin-section" data-interactive-plot-map>
  <div class="layout-draft-warning" role="note">
    <strong>Live inventory map — plot positions are not yet survey-verified.</strong>
    <p>Every plot is shown with its database status. Dashed boundaries and the temporary-placement zone indicate positions pending verification against the approved PDF. Saving map geometry changes only map coordinates; it does not change plot status, customer data, or bookings.</p>
  </div>
  <div class="admin-stat-grid">
    <div><strong><?= count($plots) ?></strong><span>Database plots shown</span></div>
    <div><strong><?= count(array_filter($plots, static fn(array $plot): bool => $plot['map_display']['position'] === 'pending')) ?></strong><span>Positions pending verification</span></div>
  </div>
  <p>Project: <strong><?= Security::escape($project['name']) ?></strong> · Reference: <a href="/assets/project-layout-plan.pdf" target="_blank" rel="noopener">open approved PDF</a> · <a href="/admin/calibrate.php">Review extracted boundaries</a></p>

  <div class="customer-search layout-draft-filters">
    <label for="interactive-map-search">Search plot number
      <input id="interactive-map-search" type="search" data-map-search placeholder="Enter a plot number or detail">
    </label>
    <label for="interactive-map-status">Live inventory status
      <select id="interactive-map-status" data-map-status>
        <option value="">All statuses</option>
        <option value="available">Available</option>
        <option value="reserved">Booking Pending</option>
        <option value="booked">Booked</option>
        <option value="recent_agreement">Agreement Completed</option>
        <option value="sold">Sold</option>
        <option value="blocked">Blocked</option>
      </select>
    </label>
    <button class="button button-outline-dark" type="button" data-map-reset>Reset</button>
    <output data-map-count aria-live="polite"><?= count($plots) ?> of <?= count($plots) ?> plots</output>
  </div>
  <div class="plot-map-actions">
    <div class="plot-statuses plot-statuses-expanded" aria-label="Live plot status legend">
      <?php foreach (PlotStatus::LABELS as $status => $label): ?>
        <?php
          $agreementLegend = $status === 'recent_agreement';
          $mapLegendClass = PlotMapLayout::colorClass($status, $agreementLegend);
          $mapLegendLabel = PlotMapLayout::statusLabel($status, $agreementLegend);
        ?>
        <span><i class="status-<?= Security::escape($mapLegendClass) ?>"></i><?= Security::escape($mapLegendLabel) ?></span>
      <?php endforeach; ?>
    </div>
    <div class="plot-zoom-controls" role="group" aria-label="Map zoom controls">
      <button type="button" data-map-zoom="out" aria-label="Zoom out">−</button>
      <output data-map-zoom-level aria-live="polite">100%</output>
      <button type="button" data-map-zoom="in" aria-label="Zoom in">+</button>
      <button type="button" data-map-zoom="reset">Reset</button>
      <button type="button" data-map-fullscreen>Full screen</button>
    </div>
  </div>
  <div class="plot-map-legend-note">
    <span><i aria-hidden="true"></i>Position pending verification</span>
    <span><i class="site-visit-key" aria-hidden="true"></i>Site visit scheduled</span>
  </div>

  <div class="map-admin-layout">
    <div class="plot-map-wrap">
      <?php
        $plotMapPlots = $plots;
        $plotMapShowPlan = true;
        $plotMapShowAdminDetails = true;
        include __DIR__ . '/../includes/plot-map-svg.php';
      ?>
    </div>
    <aside class="map-admin-details" aria-live="polite">
      <h2 data-map-detail-title>Select a plot</h2>
      <dl>
        <div><dt>Project</dt><dd data-map-detail-project>Not selected</dd></div>
        <div><dt>Dimensions</dt><dd data-map-detail-dimensions>Not selected</dd></div>
        <div><dt>Area</dt><dd data-map-detail-area>Not selected</dd></div>
        <div><dt>Facing</dt><dd data-map-detail-facing>Not selected</dd></div>
        <div><dt>Current price</dt><dd data-map-detail-price>Not selected</dd></div>
        <div><dt>Live status</dt><dd><span class="plot-status-indicator" data-map-detail-status>Not selected</span></dd></div>
        <div><dt>Position</dt><dd data-map-detail-position>Not selected</dd></div>
        <div><dt>Customer</dt><dd data-map-detail-customer>Not recorded</dd></div>
        <div><dt>Customer mobile</dt><dd data-map-detail-phone>Not recorded</dd></div>
        <div><dt>Marketing Associate</dt><dd data-map-detail-associate>Not recorded</dd></div>
        <div><dt>Booking</dt><dd data-map-detail-booking>Not recorded</dd></div>
        <div><dt>Agreement</dt><dd data-map-detail-agreement>Not recorded</dd></div>
        <div><dt>Registration</dt><dd data-map-detail-registration>Not recorded</dd></div>
        <div><dt>Verified payments</dt><dd data-map-detail-paid>Not recorded</dd></div>
        <div><dt>Latest payment</dt><dd data-map-detail-payment>Not recorded</dd></div>
        <div><dt>Site visit</dt><dd data-map-detail-visit>Not recorded</dd></div>
        <div><dt>Remarks</dt><dd data-map-detail-remarks>Not recorded</dd></div>
      </dl>
      <div data-map-admin-details>
        <p><a class="button button-outline-dark" data-map-plot-link href="/admin/plots.php" hidden>Edit plot details</a></p>
        <p><a class="button button-outline-dark" data-map-customer-link href="/admin/customers.php" hidden>Open customer</a></p>
        <p><a class="button button-outline-dark" data-map-booking-link href="/admin/bookings.php" hidden>Open booking</a></p>
        <h3>Map placement</h3>
        <p>Dragging or saving here replaces the current boundary with a rectangle. To preserve or edit individual corners, use <a href="/admin/calibrate.php">Review extracted boundaries</a>. Saved placements here take precedence over calibration. Mark verified only after checking the approved PDF.</p>
        <form class="map-edit-form" data-map-position-form action="/api/admin/plots.php" method="post">
          <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
          <input type="hidden" name="action" value="update_map">
          <input type="hidden" name="id" value="">
          <label>Center X<input name="x" type="number" min="0" max="<?= PlotMapLayout::WIDTH ?>" step="0.1" required></label>
          <label>Center Y<input name="y" type="number" min="0" max="<?= PlotMapLayout::HEIGHT ?>" step="0.1" required></label>
          <label>Boundary width<input name="width" type="number" min="48" max="1000" step="0.1" required></label>
          <label>Boundary height<input name="height" type="number" min="36" max="1000" step="0.1" required></label>
          <label class="map-edit-full">Position verification
            <select name="position" required>
              <option value="pending">Position pending verification</option>
              <option value="verified">Verified against approved PDF</option>
            </select>
          </label>
          <button class="button button-dark" type="submit">Save map placement</button>
        </form>
        <p class="map-admin-feedback" data-map-feedback role="status" aria-live="polite"></p>
      </div>
    </aside>
  </div>
</section>
<?php adminPageEnd(['/assets/js/admin.js', '/assets/js/interactive-plot-map.js', '/assets/js/live-plot-status.js']); ?>
