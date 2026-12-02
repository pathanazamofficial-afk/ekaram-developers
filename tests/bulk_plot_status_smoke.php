<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Core/PlotStatus.php';
require_once __DIR__ . '/../app/Services/BulkPlotStatusService.php';
$parsed = BulkPlotStatusService::parse(['booked' => '5-7, 40', 'blocked' => "41\n42"]);
if ($parsed !== [5 => 'booked', 6 => 'booked', 7 => 'booked', 40 => 'booked', 41 => 'blocked', 42 => 'blocked']) {
    throw new RuntimeException('Range parsing failed.');
}
if (BulkPlotStatusService::parse(['reserved' => '8']) !== [8 => 'reserved']) {
    throw new RuntimeException('Booking Pending must be accepted in bulk input.');
}
if (BulkPlotStatusService::parse(['mortgage' => '9']) !== [9 => 'mortgage']) {
    throw new RuntimeException('Mortgage must be accepted in bulk input.');
}
foreach ([
    ['booked' => '7-5'], ['booked' => '5-236'], ['booked' => '1', 'sold' => '1'],
    ['booked' => '1;2'], ['booked' => ''], ['booked' => '0'],
] as $invalid) {
    try {
        BulkPlotStatusService::parse($invalid);
    } catch (InvalidArgumentException $expected) {
        continue;
    }
    throw new RuntimeException('Invalid bulk input was accepted.');
}
echo "Bulk plot status parsing passed.\n";
