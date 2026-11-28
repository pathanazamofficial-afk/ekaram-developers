<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';
require_once __DIR__ . '/../../app/Services/PlotCalibrationService.php';
require_once __DIR__ . '/_layout.php';
Security::startSession();
$admin = Auth::requireAdminPage();
$pdo = Database::connection();
$statement = $pdo->prepare(
    "SELECT pl.plot_number FROM plots pl JOIN projects p ON p.id = pl.project_id
     WHERE p.name LIKE :name ORDER BY CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
);
$statement->execute(['name' => '%Quantum City%']);
$numbers = $statement->fetchAll(PDO::FETCH_COLUMN);
$state = PlotCalibrationService::loadState();
$initialData = [
    'numbers' => $numbers,
    'candidates' => $state['candidates'],
    'revision' => $state['revision'],
];
?>
<?php adminPageStart($admin, 'Calibrate Map', 'calibrate', [['label' => 'Layout Management', 'href' => '/admin/plots.php'], ['label' => 'Calibrate Map']], '/admin/interactive-map.php'); ?>
<section class="admin-section map-calibration" data-calibration
         data-initial="<?= Security::escape(json_encode($initialData, JSON_THROW_ON_ERROR)) ?>"
         data-csrf="<?= Security::escape(Security::csrfToken()) ?>">
  <div class="layout-draft-warning">
    <strong>Review against the PDF before relying on plot boundaries.</strong>
    <p>OCR confidence is not survey accuracy. Saving updates map geometry only; existing plot, customer, and booking records are not modified. Saved database map geometry takes precedence over these extracted shapes.</p>
  </div>
  <div class="calibration-toolbar">
    <label>Plot number <input data-calibration-number type="text" inputmode="numeric" maxlength="8" placeholder="Select a region"></label>
    <button type="button" class="button button-outline-dark" data-calibration-assign>Update number</button>
    <button type="button" class="button button-outline-dark" data-calibration-mode="select">Select / edit corners</button>
    <button type="button" class="button button-outline-dark" data-calibration-mode="polygon">Draw polygon</button>
    <button type="button" class="button button-outline-dark" data-calibration-mode="rectangle">Draw rectangle</button>
    <button type="button" class="button button-outline-dark" data-calibration-finish>Finish polygon</button>
    <button type="button" class="button button-outline-dark" data-calibration-delete>Delete region</button>
    <button type="button" class="button button-outline-dark" data-calibration-undo>Undo</button>
    <button type="button" class="button button-outline-dark" data-calibration-redo>Redo</button>
    <button type="button" class="button button-dark" data-calibration-save>Save map shapes</button>
    <button type="button" class="button button-outline-dark" data-calibration-export>Export JSON</button>
    <label>Import JSON <input type="file" accept=".json,application/json" data-calibration-import></label>
  </div>
  <p data-calibration-status role="status" aria-live="polite">Select a region, or choose a missing plot and draw its boundary.</p>
  <p>Green: higher OCR confidence · Orange: low confidence · Red: unidentified, unexpected, or duplicate number.</p>
  <div class="calibration-layout">
    <div class="calibration-viewport">
      <svg viewBox="0 0 5000 3537" data-calibration-svg aria-label="Plot boundary calibration">
        <image href="/assets/images/quantum-city-layout-draft.png" width="5000" height="3537"></image>
        <g data-calibration-shapes></g>
        <g data-calibration-drawing></g>
      </svg>
    </div>
    <aside class="calibration-unmatched">
      <h2>Unmatched plots <span data-calibration-count></span></h2>
      <p>Choose a number, then draw its shape. Duplicates remain unmatched until corrected.</p>
      <div data-calibration-unmatched></div>
    </aside>
  </div>
</section>
<?php adminPageEnd(['/assets/js/calibrate-map.js']); ?>
