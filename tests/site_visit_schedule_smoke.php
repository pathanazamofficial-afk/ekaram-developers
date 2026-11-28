<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$timezone = $app['timezone'];
$tomorrow = (new DateTimeImmutable('tomorrow', new DateTimeZone($timezone)))->format('Y-m-d');
$expectedStarts = ['slot_1' => '10:00', 'slot_2' => '12:00', 'slot_3' => '14:00', 'slot_4' => '16:00'];

foreach ($expectedStarts as $slot => $expectedStart) {
    $schedule = SiteVisitSchedule::parse($tomorrow, $slot, $timezone);
    if ($schedule === null || $schedule['key'] !== $slot) {
        throw new RuntimeException('A valid future site visit slot was rejected');
    }

    $start = new DateTimeImmutable($schedule['start_utc'], new DateTimeZone('UTC'));
    $end = new DateTimeImmutable($schedule['end_utc'], new DateTimeZone('UTC'));
    if ($start->setTimezone(new DateTimeZone($timezone))->format('H:i') !== $expectedStart
        || $end->getTimestamp() - $start->getTimestamp() !== 7200
    ) {
        throw new RuntimeException('A site visit slot did not preserve its local start and two-hour duration');
    }
}

$yesterday = (new DateTimeImmutable('yesterday', new DateTimeZone($timezone)))->format('Y-m-d');
if (SiteVisitSchedule::parse($yesterday, 'slot_1', $timezone) !== null
    || SiteVisitSchedule::parse('2024-02-30', 'slot_1', $timezone) !== null
    || SiteVisitSchedule::parse($tomorrow, 'slot_5', $timezone) !== null
) {
    throw new RuntimeException('An invalid or past site visit schedule was accepted');
}

$pdo = Database::connection();
$columns = [];
foreach ($pdo->query('SHOW COLUMNS FROM site_visits')->fetchAll() as $column) {
    $columns[$column['Field']] = $column['Type'];
}
foreach (['vehicle_type', 'admin_remarks', 'status'] as $requiredColumn) {
    if (!isset($columns[$requiredColumn])) {
        throw new RuntimeException('The site visit dashboard migration is missing ' . $requiredColumn);
    }
}
if (!str_contains($columns['status'], "'rejected'")) {
    throw new RuntimeException('Site visit rejection is not available in the migrated status enum');
}
$indexes = $pdo->query('SHOW INDEX FROM site_visits')->fetchAll(PDO::FETCH_COLUMN, 2);
if (!in_array('idx_site_visits_project_date_status', $indexes, true)) {
    throw new RuntimeException('The site visit dashboard filter index is missing');
}

echo "Site visit dashboard smoke test passed\n";
