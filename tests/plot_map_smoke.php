<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Services/PlotMapLayout.php';
require_once __DIR__ . '/../app/Core/Security.php';
require_once __DIR__ . '/../app/Core/Money.php';
require_once __DIR__ . '/../app/Core/PlotStatus.php';

$plots = [];
for ($number = 1; $number <= 235; $number++) {
    $plots[] = [
        'id' => $number,
        'plot_number' => (string) $number,
        'dimensions' => '60 x 30 ft',
        'length_ft' => 60,
        'width_ft' => 30,
        'map_x' => null,
        'map_y' => null,
        'map_geometry' => null,
        'status' => 'available',
        'area_sqyd' => null,
        'facing_direction' => null,
        'price_per_sqyd' => null,
        'total_price' => null,
        'project_name' => 'Quantum City @ Lam',
    ];
}

$mappedPlots = PlotMapLayout::assign($plots);
$plotIds = [];
$plotsByNumber = [];
$temporaryCount = 0;
foreach ($mappedPlots as $plot) {
    if (isset($plotIds[$plot['id']]) || !isset($plot['map_display']['points'])) {
        throw new RuntimeException('A database plot is missing a unique visible map shape');
    }
    $plotIds[$plot['id']] = true;
    $plotsByNumber[$plot['plot_number']] = $plot;
    $display = $plot['map_display'];
    if ($display['is_marker']) {
        throw new RuntimeException(sprintf('Plot %s must have a clickable boundary rather than a marker', $plot['plot_number']));
    }
    if ($display['source'] === 'Temporary placement') {
        $temporaryCount++;
    }
    foreach ($display['points'] as $point) {
        if ($point[0] < 0 || $point[0] > PlotMapLayout::WIDTH
            || $point[1] < 0 || $point[1] > PlotMapLayout::HEIGHT
        ) {
            throw new RuntimeException('A plot boundary exceeds the interactive map bounds');
        }
    }
}

$cropEstimateNumbers = ['113', '135', '139', '140', '141', '143', '171', '172', '181', '184', '213', '215', '224', '230'];
foreach ($cropEstimateNumbers as $plotNumber) {
    $display = $plotsByNumber[$plotNumber]['map_display'] ?? null;
    if ($display === null
        || $display['position'] !== 'pending'
        || !in_array($display['source'], ['Provided crop estimate', 'Extracted PDF boundary — pending review'], true)
    ) {
        throw new RuntimeException(sprintf('Plot %s must use a pending reference placement', $plotNumber));
    }
}

$extracted = $plotsByNumber['110']['map_display'];
if ($extracted['source'] !== 'Extracted PDF boundary — pending review' || $extracted['is_marker']) {
    throw new RuntimeException('An extracted PDF boundary was not used as pending plot geometry');
}
$missingShape = PlotMapLayout::assign([[
    'id' => 999,
    'plot_number' => '999',
    'map_x' => null,
    'map_y' => null,
    'map_geometry' => null,
]])[0]['map_display'];
if (!$missingShape['is_marker'] || $missingShape['position'] !== 'pending') {
    throw new RuntimeException('A plot without a boundary must remain a pending clickable marker');
}
if (abs($plotsByNumber['9']['map_display']['x'] - 3404) > 10
    || abs($plotsByNumber['59']['map_display']['x'] - 2443) > 10
) {
    throw new RuntimeException('Plots 9 and 59 must use their separate reference-plan boundaries');
}

$savedGeometry = json_encode([
    'version' => 1,
    'position' => 'verified',
    'points' => [[100, 100], [200, 100], [200, 160], [100, 160]],
], JSON_THROW_ON_ERROR);
$savedPlot = PlotMapLayout::assign([[
    'id' => 236,
    'plot_number' => '236',
    'dimensions' => '60 x 30 ft',
    'length_ft' => 60,
    'width_ft' => 30,
    'map_x' => 150,
    'map_y' => 130,
    'map_geometry' => $savedGeometry,
    'status' => 'available',
]])[0];
if ($savedPlot['map_display']['position'] !== 'verified'
    || $savedPlot['map_display']['points'] !== [[100.0, 100.0], [200.0, 100.0], [200.0, 160.0], [100.0, 160.0]]
) {
    throw new RuntimeException('Saved, verified map geometry was not preserved by the shared renderer');
}

$pinnedPlot = PlotMapLayout::assign([[
    'id' => 237,
    'plot_number' => '237',
    'dimensions' => '60 x 30 ft',
    'length_ft' => 60,
    'width_ft' => 30,
    'map_x' => 300,
    'map_y' => 400,
    'map_geometry' => null,
    'status' => 'available',
]])[0];
if ($pinnedPlot['map_display']['position'] !== 'pending'
    || $pinnedPlot['map_display']['source'] !== 'Saved map position — boundary pending'
) {
    throw new RuntimeException('A saved map pin must remain visibly pending until its boundary is verified');
}
if (PlotMapLayout::statusLabel('booked') !== 'Booked'
    || PlotMapLayout::statusLabel('booked', true) !== 'Booked'
    || PlotMapLayout::colorClass('booked', true) !== 'booked'
    || PlotMapLayout::statusLabel('recent_agreement') !== 'Agreement Completed'
    || PlotMapLayout::statusLabel('reserved') !== 'Booking Pending'
    || PlotMapLayout::colorClass('sold') !== 'sold'
    || PlotMapLayout::colorClass('available') !== 'available'
    || PlotMapLayout::statusLabel('blocked') !== 'Blocked'
    || PlotMapLayout::statusLabel('mortgage') !== 'Mortgage'
    || PlotMapLayout::colorClass('mortgage') !== 'mortgage'
    || !in_array('mortgage', PlotStatus::ADMIN_EDITABLE, true)
) {
    throw new RuntimeException('Map status labels or color states do not distinguish bookings from completed agreements');
}

if (count($mappedPlots) !== 235 || count($plotIds) !== 235) {
    throw new RuntimeException('The interactive map does not contain all 235 unique plot records');
}

$plotMapPlots = $mappedPlots;
$plotMapPlots[0]['status'] = 'mortgage';
$plotMapShowPlan = true;
$plotMapShowAdminDetails = false;
ob_start();
include __DIR__ . '/../public/includes/plot-map-svg.php';
$renderedMap = ob_get_clean();
if ($renderedMap === false
    || substr_count($renderedMap, 'data-map-plot') !== 235
    || substr_count($renderedMap, 'role="button"') !== 235
    || !str_contains($renderedMap, 'status-mortgage map-color-mortgage')
    || !str_contains($renderedMap, 'plot-map-status-key')
) {
    throw new RuntimeException('The shared SVG must render 235 individually clickable plot blocks');
}
preg_match('/<div class="plot-map-status-key"[^>]*>(.*?)<\/div>/s', $renderedMap, $legend);
foreach (PlotStatus::LABELS as $status => $label) {
    $item = 'class="status-' . PlotMapLayout::colorClass($status) . '" aria-hidden="true"></i>' . $label;
    if (!isset($legend[1]) || !str_contains($legend[1], $item)) {
        throw new RuntimeException('The map legend is missing ' . $label);
    }
}

$draftPath = __DIR__ . '/../app/data/quantum-city-layout-draft.json';
$imagePath = __DIR__ . '/../public/assets/images/quantum-city-layout-draft.png';
$draftJson = file_get_contents($draftPath);
if ($draftJson === false) {
    throw new RuntimeException('The source-plan candidate data could not be read');
}
$draft = json_decode($draftJson, true, 512, JSON_THROW_ON_ERROR);
if (($draft['coordinateSpace']['width'] ?? null) !== 5000
    || ($draft['coordinateSpace']['height'] ?? null) !== 3537
    || !is_array($draft['positions'] ?? null)
) {
    throw new RuntimeException('The approved-plan coordinate space is invalid');
}
$imageInfo = getimagesize($imagePath);
if ($imageInfo === false
    || $imageInfo[0] !== $draft['coordinateSpace']['width']
    || $imageInfo[1] !== $draft['coordinateSpace']['height']
) {
    throw new RuntimeException('The rendered site plan does not match the map coordinate space');
}

$adminPage = file_get_contents(__DIR__ . '/../public/admin/interactive-map.php');
if ($adminPage === false || stripos($adminPage, 'Untraced plots') !== false) {
    throw new RuntimeException('The admin map must not render a separate untraced-plots list');
}

echo sprintf(
    "Interactive map smoke test passed (%d unique clickable plots; %d temporary placements)\n",
    count($mappedPlots),
    $temporaryCount
);
