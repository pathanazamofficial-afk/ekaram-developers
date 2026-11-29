<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/bootstrap.php';
Security::startSession();
$admin = Auth::requireAdminApi();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Response::json(['success' => false, 'message' => 'Invalid request token'], 403);
}
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$targetId = filter_var($_POST['plot_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$price = trim((string) ($_POST['total_price'] ?? ''));
$remarks = trim((string) ($_POST['admin_remarks'] ?? ''));
if ($id === false || $targetId === false || !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $price)
    || (float) $price <= 0 || mb_strlen($remarks) > 2000
) {
    Response::json(['success' => false, 'message' => 'Enter valid booking details'], 422);
}
$pdo = Database::connection();
$pdo->beginTransaction();
try {
    $find = $pdo->prepare('SELECT plot_id FROM bookings WHERE id = :id');
    $find->execute(['id' => $id]);
    $oldPlotId = $find->fetchColumn();
    if ($oldPlotId === false) {
        throw new DomainException('Booking not found');
    }
    $ids = array_unique([(int) $oldPlotId, (int) $targetId]);
    sort($ids, SORT_NUMERIC);
    $plots = [];
    $lockPlot = $pdo->prepare('SELECT id, project_id, status FROM plots WHERE id = :id FOR UPDATE');
    foreach ($ids as $plotId) {
        $lockPlot->execute(['id' => $plotId]);
        $plot = $lockPlot->fetch();
        if ($plot === false) {
            throw new DomainException('Plot not found');
        }
        $plots[$plotId] = $plot;
    }
    $statement = $pdo->prepare('SELECT id, plot_id, status, total_price, admin_remarks FROM bookings WHERE id = :id FOR UPDATE');
    $statement->execute(['id' => $id]);
    $booking = $statement->fetch();
    if ($booking === false || (int) $booking['plot_id'] !== (int) $oldPlotId) {
        throw new DomainException('Booking changed; reload and try again');
    }
    $transfer = (int) $targetId !== (int) $oldPlotId;
    $priceChanged = number_format((float) $price, 2, '.', '') !== (string) $booking['total_price'];
    if ($transfer || $priceChanged) {
        if (in_array($booking['status'], ['cancelled', 'expired'], true)) {
            throw new DomainException('A cancelled or expired booking cannot change its plot or price');
        }
        foreach (['plot_collections', 'booking_milestones', 'commission_batches', 'commissions'] as $table) {
            $check = $pdo->prepare("SELECT id FROM $table WHERE booking_id = :id LIMIT 1 FOR UPDATE");
            $check->execute(['id' => $id]);
            if ($check->fetchColumn() !== false) {
                throw new DomainException('Price or plot cannot change while payment, agreement or commission records exist');
            }
        }
    }
    if ($transfer) {
        if (($_POST['confirm_transfer'] ?? '') !== '1') {
            throw new DomainException('Confirm the plot transfer before saving');
        }
        if ($booking['status'] !== 'confirmed' || $plots[(int) $oldPlotId]['status'] !== 'booked'
            || $plots[(int) $targetId]['status'] !== 'available'
            || (int) $plots[(int) $oldPlotId]['project_id'] !== (int) $plots[(int) $targetId]['project_id']
        ) {
            throw new DomainException('Only a confirmed booking on a Booked plot can transfer to an Available plot in the same project');
        }
        $other = $pdo->prepare("SELECT id FROM bookings WHERE plot_id IN (:old_id, :new_id) AND id <> :id AND status IN ('reserved','pending_approval','confirmed') LIMIT 1 FOR UPDATE");
        $other->execute(['old_id' => (int) $oldPlotId, 'new_id' => (int) $targetId, 'id' => (int) $id]);
        if ($other->fetchColumn() !== false) {
            throw new DomainException('Another active booking or request exists on one of these plots');
        }
        $changePlot = $pdo->prepare('UPDATE plots SET status = :status WHERE id = :id');
        $changePlot->execute(['status' => 'available', 'id' => (int) $oldPlotId]);
        $changePlot->execute(['status' => 'booked', 'id' => (int) $targetId]);
        $history = $pdo->prepare(
            "INSERT INTO plot_status_history (plot_id, old_status, new_status, changed_by, note)
             VALUES (:plot, :old, :new, :actor, 'Admin-confirmed booking transfer')"
        );
        $history->execute(['plot' => (int) $oldPlotId, 'old' => 'booked', 'new' => 'available', 'actor' => (int) $admin['id']]);
        $history->execute(['plot' => (int) $targetId, 'old' => 'available', 'new' => 'booked', 'actor' => (int) $admin['id']]);
    }
    $pdo->prepare('UPDATE bookings SET plot_id = :plot_id, total_price = :price, admin_remarks = :remarks WHERE id = :id')
        ->execute(['plot_id' => (int) $targetId, 'price' => $price, 'remarks' => $remarks !== '' ? $remarks : null, 'id' => (int) $id]);
    $pdo->prepare(
        "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, before_data, after_data)
         VALUES (:actor, 'booking_details_updated', 'booking', :id, :before_data, :after_data)"
    )->execute([
        'actor' => (int) $admin['id'], 'id' => (int) $id,
        'before_data' => json_encode($booking, JSON_THROW_ON_ERROR),
        'after_data' => json_encode(['plot_id' => (int) $targetId, 'total_price' => $price, 'admin_remarks' => $remarks], JSON_THROW_ON_ERROR),
    ]);
    $pdo->commit();
    Response::json(['success' => true, 'message' => 'Booking details saved']);
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    Response::json(['success' => false, 'message' => $exception->getMessage()], 409);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Booking details update failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'Booking details could not be saved'], 500);
}
