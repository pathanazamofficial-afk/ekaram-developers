<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/_layout.php';
$projectFilter = filter_var($_GET['project_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$statuses = array_keys(PlotStatus::LABELS);
if ($statusFilter !== '' && !in_array($statusFilter, $statuses, true)) {
    $statusFilter = '';
}
$projects = $associatePdo->query("SELECT id, name FROM projects WHERE status = 'published' ORDER BY name")->fetchAll();
$defaultProject = $associatePdo->query(
    "SELECT id FROM projects WHERE status = 'published' AND name LIKE '%Quantum City%' ORDER BY id DESC LIMIT 1"
)->fetchColumn();
if ($projectFilter !== false && $projectFilter !== null) {
    $projectFilter = (int) $projectFilter;
} else {
    $projectFilter = $defaultProject !== false ? (int) $defaultProject : null;
}
$selectedProject = null;
foreach ($projects as $project) {
    if ($projectFilter === (int) $project['id']) {
        $selectedProject = $project;
        break;
    }
}
$plotMapShowPlan = $selectedProject !== null && stripos((string) $selectedProject['name'], 'Quantum City') !== false;
$plots = PlotMapService::load($associatePdo, $projectFilter, false, $plotMapShowPlan, true);
associatePageStart($associate, $associateProfile, 'Plot Availability', 'plots', [['label' => 'Plot Availability']]);
?>
<section class="admin-section" data-interactive-plot-map>
  <div class="layout-draft-warning" role="note">
    <strong>Live plot availability — positions are pending verification.</strong>
    <p>Every plot for the selected project is shown with its current database status. Dashed boundaries indicate that the plot position still needs verification against the approved PDF. This page is read-only; contact Admin for plot or booking changes.</p>
  </div>
  <form class="customer-search" method="get" action="/marketing-associate/plots.php">
    <label>Project<select name="project_id"><?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>" <?= $projectFilter === (int) $project['id'] ? 'selected' : '' ?>><?= Security::escape($project['name']) ?></option><?php endforeach; ?></select></label>
    <label>Search plot number<input type="search" data-map-search placeholder="Enter a plot number"></label>
    <label>Status<select name="status" data-map-status><option value="">All statuses</option><?php foreach ($statuses as $status): ?><option value="<?= Security::escape($status) ?>" <?= $statusFilter === $status ? 'selected' : '' ?>><?= Security::escape(PlotMapLayout::statusLabel($status, $status === 'recent_agreement')) ?></option><?php endforeach; ?></select></label>
    <button class="button button-dark" type="submit">Load project</button><a class="button button-outline-dark" href="/marketing-associate/plots.php">Clear</a>
  </form>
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
  <div class="plot-map-legend-note"><span><i aria-hidden="true"></i>Position pending verification</span><span><i class="site-visit-key" aria-hidden="true"></i>Site visit scheduled</span></div>
  <p data-map-count aria-live="polite"><?= count($plots) ?> of <?= count($plots) ?> plots</p>
  <div class="plot-map-wrap">
    <?php
      $plotMapPlots = $plots;
      $plotMapShowAdminDetails = false;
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
      <div><dt>Live status</dt><dd><span class="plot-status-indicator" data-map-detail-status>Not selected</span></dd></div>
      <div><dt>Rate</dt><dd data-map-detail-rate>Not selected</dd></div>
      <div><dt>Total price</dt><dd data-map-detail-price>Not selected</dd></div>
      <div><dt>Position</dt><dd data-map-detail-position>Not selected</dd></div>
    </dl>
  </aside>
</section>
<?php associatePageEnd(['/assets/js/associate-form.js', '/assets/js/interactive-plot-map.js', '/assets/js/live-plot-status.js']); ?>
