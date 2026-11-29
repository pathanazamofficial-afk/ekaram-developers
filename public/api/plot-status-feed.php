<?php
declare(strict_types=1);

require_once __DIR__ . '/../../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
$scope = (string) ($_GET['scope'] ?? 'public');
if (!in_array($scope, ['public', 'admin'], true)) {
    Response::json(['success' => false, 'message' => 'Invalid status scope'], 422);
}
if ($scope === 'admin') {
    Auth::requireAdminApi();
    session_write_close();
}

try {
    $where = $scope === 'public' ? "WHERE p.status = 'published'" : '';
    $rows = Database::connection()->query(
        "SELECT pl.id, pl.status FROM plots pl JOIN projects p ON p.id = pl.project_id $where ORDER BY pl.id"
    );
    $counts = array_fill_keys(array_keys(PlotStatus::LABELS), 0);
    $plots = [];
    foreach ($rows as $row) {
        $status = (string) $row['status'];
        if (!PlotStatus::isValid($status)) {
            throw new RuntimeException('Unexpected plot status in the database');
        }
        $counts[$status]++;
        $plots[] = [
            'id' => (int) $row['id'],
            'status' => $status,
            'label' => PlotMapLayout::statusLabel($status),
            'color' => PlotMapLayout::colorClass($status),
        ];
    }
    Response::json(['success' => true, 'plots' => $plots, 'counts' => $counts]);
} catch (Throwable $exception) {
    error_log('Plot status feed failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'Plot status updates are unavailable'], 500);
}
