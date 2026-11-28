<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$pdo = Database::connection();
$projectStatement = $pdo->prepare(
    "SELECT id FROM projects WHERE name LIKE :name ORDER BY id DESC LIMIT 1"
);
$projectStatement->execute(['name' => '%Quantum City%']);
$projectId = $projectStatement->fetchColumn();
if ($projectId === false) {
    throw new RuntimeException('Quantum City project not found in the local database.');
}

$publicPlots = PlotMapService::load($pdo, (int) $projectId);
$associatePlots = PlotMapService::load($pdo, (int) $projectId, false, true, true);
$adminPlots = PlotMapService::load($pdo, (int) $projectId, true);
$ids = [];
$numbers = [];
foreach ($adminPlots as $index => $plot) {
    $id = (int) $plot['id'];
    $numberText = trim((string) $plot['plot_number']);
    $number = ctype_digit($numberText) ? (int) $numberText : 0;
    if ($id < 1 || isset($ids[$id]) || !isset($plot['map_display']['points'])
        || $number < 1 || $number > 235 || isset($numbers[$number])
        || (int) $publicPlots[$index]['id'] !== $id
        || (int) $associatePlots[$index]['id'] !== $id
        || $publicPlots[$index]['status'] !== $plot['status']
        || $associatePlots[$index]['status'] !== $plot['status']
        || $publicPlots[$index]['agreement_completed'] !== $plot['agreement_completed']
        || $associatePlots[$index]['agreement_completed'] !== $plot['agreement_completed']
        || $publicPlots[$index]['map_display']['points'] !== $plot['map_display']['points']
        || $associatePlots[$index]['map_display']['points'] !== $plot['map_display']['points']
    ) {
        throw new RuntimeException('A database plot is duplicated or missing its map geometry.');
    }
    $ids[$id] = true;
    $numbers[$number] = true;
}

if (count($publicPlots) !== 235 || count($associatePlots) !== 235
    || count($adminPlots) !== 235 || count($ids) !== 235 || count($numbers) !== 235
) {
    throw new RuntimeException(sprintf('Expected 235 unique Quantum City plots; found %d.', count($ids)));
}
if (array_key_exists('customer_phone', $publicPlots[0])
    || array_key_exists('booking_id', $publicPlots[0])
    || !array_key_exists('customer_phone', $adminPlots[0])
) {
    throw new RuntimeException('Admin-only plot tracking details are exposed to the wrong map audience.');
}

echo sprintf("Local database map smoke test passed (same %d plots, statuses and positions across all views)\n", count($adminPlots));
