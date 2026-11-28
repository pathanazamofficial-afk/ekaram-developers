<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/Services/BulkPlotStatusService.php';
$admin = Auth::requireAdminApi();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Response::json(['success' => false, 'message' => 'Invalid request token'], 403);
}
try {
    $changes = BulkPlotStatusService::parse($_POST);
    $updated = BulkPlotStatusService::apply(Database::connection(), (int) $admin['id'], $changes);
    Response::json(['success' => true, 'message' => $updated . ' plot statuses updated.']);
} catch (InvalidArgumentException | DomainException $exception) {
    Response::json(['success' => false, 'message' => $exception->getMessage()], 422);
} catch (Throwable $exception) {
    error_log('Bulk plot status update failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'Could not update plot statuses; no changes were saved.'], 500);
}
