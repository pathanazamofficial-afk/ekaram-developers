<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Services/PlotMapLayout.php';
require_once __DIR__ . '/../app/Services/PlotCalibrationService.php';

$candidate = static fn(string $number, array $polygon): array => [
    'number' => $number, 'polygon' => $polygon, 'confidence' => 0.8,
];
$rectangle = [[10, 10], [50, 10], [50, 40], [10, 40]];
$result = PlotCalibrationService::validate([
    $candidate('1', $rectangle),
    $candidate('2', $rectangle),
    $candidate('2', $rectangle),
    $candidate('999', $rectangle),
    $candidate('', $rectangle),
], ['1', '2', '3']);
if (count($result['candidates']) !== 5 || array_keys($result['shapes']) !== [1]) {
    throw new RuntimeException('Duplicate, unmatched or unidentified candidates were not preserved correctly.');
}
if ($result['shapes'][1]['coordinate_space'] !== 'normalized'
    || $result['shapes'][1]['polygon'][0] !== [10 / 5000, 10 / 3537]
) {
    throw new RuntimeException('Calibrated boundaries were not saved in normalized coordinates.');
}

foreach ([
    [[0, 0], [30, 30], [0, 30], [20, 0]],
    [[0, 0], [30, 0], [30, 30], [0, 30], [30, 0]],
    [[0, 0], [5001, 0], [0, 30]],
] as $invalid) {
    try {
        PlotCalibrationService::validate([$candidate('1', $invalid)], ['1']);
    } catch (InvalidArgumentException $expected) {
        continue;
    }
    throw new RuntimeException('Invalid polygon was accepted.');
}

$actual = PlotCalibrationService::validate(PlotCalibrationService::loadCandidates(), array_map('strval', range(1, 235)));
echo 'Calibration validation passed: ' . count($actual['candidates']) . ' candidates, ' . count($actual['shapes']) . " unique matches.\n";
