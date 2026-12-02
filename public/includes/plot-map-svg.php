<?php
declare(strict_types=1);

$plotMapShowPlan = $plotMapShowPlan ?? true;
$plotMapShowAdminDetails = $plotMapShowAdminDetails ?? false;
?>
<div class="plot-map-viewport" data-map-viewport data-plot-board data-live-plot-sync="<?= $plotMapShowAdminDetails ? 'admin' : 'public' ?>">
  <div class="plot-map-status-key" aria-label="Plot status legend">
    <?php foreach (PlotStatus::LABELS as $status => $label): ?>
      <span><i class="status-<?= Security::escape(PlotMapLayout::colorClass($status)) ?>" aria-hidden="true"></i><?= Security::escape($label) ?></span>
    <?php endforeach; ?>
  </div>
  <svg class="project-layout-map" data-project-layout-map viewBox="0 0 <?= PlotMapLayout::WIDTH ?> <?= PlotMapLayout::HEIGHT ?>" role="group" aria-label="Interactive map with <?= count($plotMapPlots) ?> clickable plots">
    <?php if ($plotMapShowPlan): ?>
      <image href="/assets/images/quantum-city-layout-draft.png" x="0" y="0" width="5000" height="3537" aria-hidden="true"></image>
    <?php else: ?>
      <rect class="map-reference-background" x="0" y="0" width="5000" height="3537"></rect>
      <text class="map-reference-title" x="180" y="210">Project layout reference</text>
      <text class="map-reference-subtitle" x="180" y="275">Plot positions pending verification against the approved PDF</text>
    <?php endif; ?>
    <rect class="map-temporary-zone" x="5050" y="0" width="1600" height="3537"></rect>
    <text class="map-temporary-heading" x="5120" y="64">Temporary placements</text>
    <text class="map-temporary-subheading" x="5120" y="102">Position pending verification</text>
    <?php foreach ($plotMapPlots as $plot): ?>
      <?php
        $status = PlotStatus::isValid((string) $plot['status']) ? (string) $plot['status'] : 'blocked';
        $agreementCompleted = (bool) ($plot['agreement_completed'] ?? false);
        $statusLabel = PlotMapLayout::statusLabel($status, $agreementCompleted);
        $colorClass = PlotMapLayout::colorClass($status, $agreementCompleted);
        $areaLabel = $plot['area_sqyd'] !== null
            ? number_format((float) $plot['area_sqyd'], 2, '.', ',') . ' sq. yds.'
            : 'Area not specified';
        $facing = (string) ($plot['facing_direction'] ?? '');
        $facingLabel = $facing !== '' ? $facing . ' facing' : 'Facing not specified';
        $rateLabel = $plot['price_per_sqyd'] !== null
            ? '₹' . Money::formatIndian((string) $plot['price_per_sqyd'])
            : 'Rate not set';
        $priceLabel = $plot['total_price'] !== null
            ? '₹' . Money::formatIndian((string) $plot['total_price'])
            : 'Price not available';
        $plotNumber = (string) $plot['plot_number'];
        $searchText = implode(' ', [$plotNumber, $statusLabel, (string) $plot['dimensions'], $areaLabel, $facingLabel]);
        $points = $plot['map_display']['points'];
        $pointsAttribute = implode(' ', array_map(
            static fn(array $point): string => number_format((float) $point[0], 2, '.', '') . ',' . number_format((float) $point[1], 2, '.', ''),
            $points
        ));
        $mapDisplay = $plot['map_display'];
        $mapPosition = $mapDisplay['position'];
        $plotLabel = 'Plot ' . $plotNumber . ', ' . $statusLabel . ', ' . $areaLabel . ', position ' . $mapPosition;
        $adminDetails = $plotMapShowAdminDetails ? [
            'customer' => (string) ($plot['customer_name'] ?? ''),
            'phone' => (string) ($plot['customer_phone'] ?? ''),
            'customer_id' => (string) ($plot['customer_id'] ?? ''),
            'associate' => (string) ($plot['associate_name'] ?? ''),
            'booking_id' => (string) ($plot['booking_id'] ?? ''),
            'booking_reference' => (string) ($plot['booking_reference'] ?? ''),
            'booking_status' => (string) ($plot['booking_status'] ?? ''),
            'booking_price' => $plot['booking_price'] === null ? '' : '₹' . Money::formatIndian((string) $plot['booking_price']),
            'agreement_status' => (string) ($plot['agreement_status'] ?? 'Not recorded'),
            'registration_status' => (string) ($plot['registration_status'] ?? 'Not recorded'),
            'paid_amount' => $plot['paid_amount'] === null ? '' : '₹' . Money::formatIndian((string) $plot['paid_amount']),
            'latest_payment' => (string) ($plot['latest_payment'] ?? ''),
            'remarks' => (string) ($plot['remarks'] ?? ''),
            'site_visit' => (string) ($plot['site_visit'] ?? ''),
        ] : null;
      ?>
      <g class="plot map-plot plot-<?= Security::escape($status) ?> status-<?= Security::escape($status) ?> map-color-<?= Security::escape($colorClass) ?> map-position-<?= Security::escape($mapPosition) ?>"
         data-map-plot
         data-plot-id="<?= (int) $plot['id'] ?>"
         data-plot="<?= Security::escape($plotNumber) ?>"
         data-project-name="<?= Security::escape((string) ($plot['project_name'] ?? 'Quantum City @ Lam')) ?>"
         data-search="<?= Security::escape($searchText) ?>"
         data-facing="<?= Security::escape($facing) ?>"
         data-status="<?= Security::escape($status) ?>"
         data-booking-status="<?= Security::escape((string) ($plot['booking_status'] ?? '')) ?>"
         data-agreement-completed="<?= $agreementCompleted || $status === 'recent_agreement' ? '1' : '0' ?>"
         data-area="<?= Security::escape($areaLabel) ?>"
         data-facing-label="<?= Security::escape($facingLabel) ?>"
         data-rate="<?= Security::escape($rateLabel) ?>"
         data-price="<?= Security::escape($priceLabel) ?>"
         data-status-label="<?= Security::escape($statusLabel) ?>"
         data-dimensions="<?= Security::escape((string) $plot['dimensions']) ?>"
         data-position="<?= Security::escape($mapPosition) ?>"
         data-map-marker="<?= $mapDisplay['is_marker'] ? '1' : '0' ?>"
         data-position-source="<?= Security::escape((string) $mapDisplay['source']) ?>"
         data-x="<?= number_format((float) $mapDisplay['x'], 2, '.', '') ?>"
         data-y="<?= number_format((float) $mapDisplay['y'], 2, '.', '') ?>"
         data-width="<?= number_format((float) $mapDisplay['width'], 2, '.', '') ?>"
         data-height="<?= number_format((float) $mapDisplay['height'], 2, '.', '') ?>"
         data-points="<?= Security::escape($pointsAttribute) ?>"
         <?= isset($plot['site_visit']) && $plot['site_visit'] !== null ? 'data-has-site-visit="1"' : '' ?>
         <?= $adminDetails !== null ? 'data-admin-details="' . Security::escape(json_encode($adminDetails, JSON_THROW_ON_ERROR)) . '"' : '' ?>
         transform="translate(0 0)"
         role="button"
         tabindex="0"
         aria-label="<?= Security::escape($plotLabel) ?>">
        <polygon class="map-plot-shape" points="<?= Security::escape($pointsAttribute) ?>" vector-effect="non-scaling-stroke"></polygon>
        <text class="map-plot-number" x="<?= number_format((float) $mapDisplay['x'], 2, '.', '') ?>" y="<?= number_format((float) $mapDisplay['y'], 2, '.', '') ?>" text-anchor="middle" dominant-baseline="central"><?= Security::escape($plotNumber) ?></text>
        <?php if ($plotMapShowAdminDetails): ?>
          <rect class="map-plot-resize-handle" data-map-resize-handle
                x="<?= number_format((float) $mapDisplay['x'] + ((float) $mapDisplay['width'] / 2) - 20, 2, '.', '') ?>"
                y="<?= number_format((float) $mapDisplay['y'] + ((float) $mapDisplay['height'] / 2) - 20, 2, '.', '') ?>"
                width="40" height="40" rx="6" aria-label="Resize plot boundary"></rect>
        <?php endif; ?>
        <?php if (isset($plot['site_visit']) && $plot['site_visit'] !== null): ?>
          <circle class="map-site-visit-indicator" cx="<?= number_format((float) $mapDisplay['x'] + ((float) $mapDisplay['width'] / 2), 2, '.', '') ?>" cy="<?= number_format((float) $mapDisplay['y'] - ((float) $mapDisplay['height'] / 2), 2, '.', '') ?>" r="12" aria-label="Site visit scheduled"></circle>
        <?php endif; ?>
      </g>
    <?php endforeach; ?>
  </svg>
</div>
