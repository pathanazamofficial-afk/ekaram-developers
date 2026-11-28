<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
require_once __DIR__ . '/../../../app/Services/PlotCalibrationService.php';
Security::startSession();
$admin = Auth::requireAdminApi();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Response::json(['success' => false, 'message' => 'Invalid request token'], 403);
}
$raw = (string) ($_POST['candidates'] ?? '');
$revision = (string) ($_POST['revision'] ?? '');
if (strlen($raw) > 1000000 || !preg_match('/^[a-f0-9]{64}$/D', $revision)) {
    Response::json(['success' => false, 'message' => 'Invalid calibration request'], 422);
}

$pdo = Database::connection();
$statement = $pdo->prepare(
    "SELECT p.id, pl.plot_number FROM plots pl JOIN projects p ON p.id = pl.project_id
     WHERE p.name LIKE :name ORDER BY CAST(pl.plot_number AS UNSIGNED), pl.plot_number"
);
$statement->execute(['name' => '%Quantum City%']);
$rows = $statement->fetchAll();
try {
    $candidates = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($candidates) || !array_is_list($candidates) || count($rows) !== 235
        || count(array_unique(array_column($rows, 'id'))) !== 1
        || count(array_unique(array_column($rows, 'plot_number'))) !== 235
    ) {
        throw new InvalidArgumentException('Expected one project with 235 plots and a list of regions.');
    }
    $result = PlotCalibrationService::validate($candidates, array_column($rows, 'plot_number'));
} catch (JsonException | InvalidArgumentException $exception) {
    Response::json(['success' => false, 'message' => $exception->getMessage()], 422);
}

$directory = dirname(PlotCalibrationService::SHAPES);
$lock = fopen($directory . '/.plot-calibration.lock', 'c');
if ($lock === false || !flock($lock, LOCK_EX)) {
    error_log('Unable to lock plot calibration files.');
    Response::json(['success' => false, 'message' => 'Unable to lock map calibration'], 500);
}
$temporary = [];
$oldShapes = null;
$oldReview = null;
$filesChanged = false;
try {
    if (!hash_equals(PlotCalibrationService::revision(), $revision)) {
        Response::json(['success' => false, 'message' => 'Map data changed in another session. Reload before saving.'], 409);
    }
    $oldShapes = is_file(PlotCalibrationService::SHAPES) ? PlotCalibrationService::readOptional(PlotCalibrationService::SHAPES) : null;
    $oldReview = is_file(PlotCalibrationService::REVIEW) ? PlotCalibrationService::readOptional(PlotCalibrationService::REVIEW) : null;
    $payloads = [
        PlotCalibrationService::SHAPES => json_encode((object) $result['shapes'], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n",
        PlotCalibrationService::REVIEW => json_encode(['candidates' => $result['candidates']], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n",
    ];
    foreach ($payloads as $path => $payload) {
        $temp = tempnam($directory, 'cal-');
        if ($temp === false) {
            throw new RuntimeException('Unable to create a temporary calibration file.');
        }
        $temporary[$path] = $temp;
        if (file_put_contents($temp, $payload, LOCK_EX) !== strlen($payload)) {
            throw new RuntimeException('Unable to write calibration data.');
        }
    }
    $pdo->beginTransaction();
    $pdo->prepare(
        'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, before_data, after_data)
         VALUES (:actor, :action, :type, :entity, :before_data, :after_data)'
    )->execute([
        'actor' => (int) $admin['id'],
        'action' => 'plot_map_calibrated',
        'type' => 'project',
        'entity' => (int) $rows[0]['id'],
        'before_data' => json_encode(['revision' => $revision], JSON_THROW_ON_ERROR),
        'after_data' => json_encode(['regions' => count($result['candidates']), 'matched' => count($result['shapes'])], JSON_THROW_ON_ERROR),
    ]);
    foreach ($temporary as $path => $temp) {
        if (!rename($temp, $path)) {
            throw new RuntimeException('Unable to replace calibration file.');
        }
        $filesChanged = true;
        unset($temporary[$path]);
    }
    $newRevision = PlotCalibrationService::revision();
    $pdo->commit();
    flock($lock, LOCK_UN);
    fclose($lock);
    Response::json(['success' => true, 'message' => 'Map shapes saved; verify them against the PDF.', 'revision' => $newRevision]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($filesChanged) {
        foreach ([PlotCalibrationService::SHAPES => $oldShapes, PlotCalibrationService::REVIEW => $oldReview] as $path => $old) {
            $restored = $old === null ? (!file_exists($path) || unlink($path)) : file_put_contents($path, $old, LOCK_EX) === strlen($old);
            if (!$restored) {
                error_log('Failed to restore map calibration file: ' . $path);
            }
        }
    }
    foreach ($temporary as $temp) {
        if (is_file($temp) && !unlink($temp)) {
            error_log('Failed to remove temporary calibration file: ' . $temp);
        }
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    error_log('Map calibration save failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'Map calibration could not be saved; check server logs'], 500);
}
