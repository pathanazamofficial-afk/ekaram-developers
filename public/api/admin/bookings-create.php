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

$name = trim((string) ($_POST['full_name'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$address = trim((string) ($_POST['address'] ?? ''));
$notes = trim((string) ($_POST['notes'] ?? ''));
$projectId = filter_var($_POST['project_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$plotId = filter_var($_POST['plot_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($name === '' || mb_strlen($name) > 150
    || !preg_match('/^[0-9+()\-\s]{8,25}$/', $phone)
    || ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190))
    || mb_strlen($address) > 500
    || mb_strlen($notes) > 1800
    || $projectId === false
    || $plotId === false
    || ($_POST['consent'] ?? '') !== '1'
) {
    Response::json(['success' => false, 'message' => 'Enter valid customer and plot details and confirm customer consent'], 422);
}

$pdo = Database::connection();
$pdo->beginTransaction();
try {
    $projectStatement = $pdo->prepare(
        "SELECT id FROM projects WHERE id = :id AND status = 'published' FOR UPDATE"
    );
    $projectStatement->execute(['id' => (int) $projectId]);
    if ($projectStatement->fetchColumn() === false) {
        $pdo->rollBack();
        Response::json(['success' => false, 'message' => 'Select a published project'], 422);
    }

    $customerStatement = $pdo->prepare(
        'SELECT id FROM customers WHERE phone = :phone ORDER BY id LIMIT 1 FOR UPDATE'
    );
    $customerStatement->execute(['phone' => $phone]);
    $customerId = $customerStatement->fetchColumn();
    if ($customerId === false) {
        $pdo->prepare(
            'INSERT INTO customers (full_name, phone, email, address, consent_at)
             VALUES (:name, :phone, :email, :address, UTC_TIMESTAMP())'
        )->execute([
            'name' => $name,
            'phone' => $phone,
            'email' => $email !== '' ? $email : null,
            'address' => $address !== '' ? $address : null,
        ]);
        $customerId = (int) $pdo->lastInsertId();
    } else {
        $customerId = (int) $customerId;
        $pdo->prepare('UPDATE customers SET consent_at = UTC_TIMESTAMP() WHERE id = :id')
            ->execute(['id' => $customerId]);
    }

    $leadMessage = 'Admin-created plot booking';
    if ($notes !== '') {
        $leadMessage .= ': ' . $notes;
    }
    $pdo->prepare(
        "INSERT INTO leads
         (customer_id, project_id, source, enquiry_type, interest, message, status, created_by)
         VALUES (:customer_id, :project_id, 'admin', 'booking_request', 'plot', :message, 'new', :created_by)"
    )->execute([
        'customer_id' => $customerId,
        'project_id' => (int) $projectId,
        'message' => $leadMessage,
        'created_by' => (int) $admin['id'],
    ]);
    $leadId = (int) $pdo->lastInsertId();

    $reservation = BookingService::reserveForAdmin(
        $pdo,
        (int) $admin['id'],
        $leadId,
        (int) $plotId
    );
    $pdo->commit();

    Response::json([
        'success' => true,
        'message' => 'Booking created. The plot is reserved for 10 hours and is awaiting admin confirmation.',
        'booking_reference' => $reservation['reference'],
        'redirect_url' => '/admin/booking.php?id=' . (int) $reservation['id'],
    ], 201);
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    Response::json(['success' => false, 'message' => $exception->getMessage()], 409);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Admin booking creation failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'The booking could not be created'], 500);
}
