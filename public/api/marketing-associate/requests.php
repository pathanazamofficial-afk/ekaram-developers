<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
Security::startSession();
$associate = Auth::requireMarketingAssociateApi();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Response::json(['success' => false, 'message' => 'Invalid request token'], 403);
}

$action = (string) ($_POST['action'] ?? '');
$userId = (int) $associate['id'];
$pdo = Database::connection();
if (in_array($action, ['cancel_site_visit', 'reschedule_site_visit'], true)) {
    $visitId = positiveRequestId($_POST['site_visit_id'] ?? null);
    $schedule = $action === 'reschedule_site_visit'
        ? SiteVisitSchedule::parse(
            trim((string) ($_POST['visit_date'] ?? '')),
            (string) ($_POST['time_slot'] ?? ''),
            $app['timezone']
        )
        : null;
    if ($visitId === null || ($action === 'reschedule_site_visit' && $schedule === null)) {
        Response::json(['success' => false, 'message' => 'Choose a valid pending site visit and future time slot'], 422);
    }

    $pdo->beginTransaction();
    try {
        $visitStatement = $pdo->prepare(
            'SELECT id, status, preferred_start FROM site_visits
             WHERE id = :id AND assigned_to = :user_id FOR UPDATE'
        );
        $visitStatement->execute(['id' => $visitId, 'user_id' => $userId]);
        $visit = $visitStatement->fetch();
        if ($visit === false) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Site visit request not found'], 404);
        }
        if ($visit['status'] !== 'requested') {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Only pending requests can be changed'], 409);
        }

        if ($action === 'cancel_site_visit') {
            $pdo->prepare("UPDATE site_visits SET status = 'cancelled' WHERE id = :id")
                ->execute(['id' => $visitId]);
            $auditAction = 'site_visit_cancelled_by_associate';
            $after = ['status' => 'cancelled'];
        } else {
            $pdo->prepare(
                'UPDATE site_visits SET preferred_start = :preferred_start, preferred_end = :preferred_end
                 WHERE id = :id'
            )->execute([
                'preferred_start' => $schedule['start_utc'],
                'preferred_end' => $schedule['end_utc'],
                'id' => $visitId,
            ]);
            $auditAction = 'site_visit_reschedule_requested';
            $after = [
                'status' => 'requested',
                'preferred_start' => $schedule['start_utc'],
                'time_slot' => $schedule['key'],
            ];
        }

        $pdo->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, before_data, after_data)
             VALUES (:actor, :action, \'site_visit\', :entity_id, :before_data, :after_data)'
        )->execute([
            'actor' => $userId,
            'action' => $auditAction,
            'entity_id' => $visitId,
            'before_data' => json_encode([
                'status' => $visit['status'],
                'preferred_start' => $visit['preferred_start'],
            ], JSON_THROW_ON_ERROR),
            'after_data' => json_encode($after, JSON_THROW_ON_ERROR),
        ]);
        if ($action === 'reschedule_site_visit') {
            $admins = $pdo->query(
                "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE r.code = 'admin' AND u.account_status = 'active'"
            )->fetchAll(PDO::FETCH_COLUMN);
            $notify = $pdo->prepare(
                "INSERT INTO notifications (user_id, title, message, target_type, target_id)
                 VALUES (:user_id, 'Site visit reschedule requested', :message, 'site_visit', :target_id)"
            );
            foreach ($admins as $adminId) {
                $notify->execute([
                    'user_id' => (int) $adminId,
                    'message' => $associate['full_name'] . ' requested a new time for site visit SV-'
                        . str_pad((string) $visitId, 6, '0', STR_PAD_LEFT) . '.',
                    'target_id' => $visitId,
                ]);
            }
        }
        $pdo->commit();
        Response::json([
            'success' => true,
            'message' => $action === 'cancel_site_visit'
                ? 'Pending site visit request cancelled'
                : 'Reschedule request sent to Admin',
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Marketing Associate site visit update failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'The site visit request could not be updated'], 500);
    }
}

$customerMode = (string) ($_POST['customer_mode'] ?? 'new');
$existingCustomerId = positiveRequestId($_POST['existing_customer_id'] ?? null);
$name = trim((string) ($_POST['customer_name'] ?? ''));
$phone = trim((string) ($_POST['customer_phone'] ?? ''));
$email = trim((string) ($_POST['customer_email'] ?? ''));
$address = trim((string) ($_POST['address'] ?? ''));
$projectId = positiveRequestId($_POST['project_id'] ?? null);
$message = trim((string) ($_POST['message'] ?? ''));
if (!in_array($action, ['booking_request', 'site_visit_request'], true)
    || $projectId === null
    || !in_array($customerMode, ['new', 'existing'], true)
    || ($customerMode === 'existing' && $existingCustomerId === null)
    || ($customerMode === 'new' && (
        mb_strlen($name) < 2 || mb_strlen($name) > 150
        || !preg_match('/^[0-9+()\-\s]{8,25}$/', $phone)
        || ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190))
    ))
    || mb_strlen($address) > 500 || mb_strlen($message) > 2000
) {
    Response::json(['success' => false, 'message' => 'Enter valid customer contact and project details'], 422);
}

$visitSchedule = null;
$vehicleType = null;
$visitPlotId = null;
if ($action === 'site_visit_request') {
    $visitSchedule = SiteVisitSchedule::parse(
        trim((string) ($_POST['visit_date'] ?? '')),
        (string) ($_POST['time_slot'] ?? ''),
        $app['timezone']
    );
    $vehicleType = (string) ($_POST['vehicle_type'] ?? '');
    $plotInput = trim((string) ($_POST['plot_id'] ?? ''));
    $visitPlotId = $plotInput === '' ? null : positiveRequestId($plotInput);
    $visitorCount = filter_var(
        $_POST['visitor_count'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 50]]
    );
    if ($visitSchedule === null || !in_array($vehicleType, ['own', 'company'], true)
        || ($plotInput !== '' && $visitPlotId === null)
        || $visitorCount === false
    ) {
        Response::json(['success' => false, 'message' => 'Choose a future date, one of the four time slots, vehicle type and a valid visitor count'], 422);
    }
}
if ($action === 'booking_request') {
    $bookingPlotId = positiveRequestId($_POST['plot_id'] ?? null);
    if ($bookingPlotId === null) {
        Response::json(['success' => false, 'message' => 'Select an available plot'], 422);
    }
}

try {
    $pdo->beginTransaction();
    $projectCheck = $pdo->prepare("SELECT id FROM projects WHERE id = :id AND status = 'published' FOR UPDATE");
    $projectCheck->execute(['id' => $projectId]);
    if ($projectCheck->fetchColumn() === false) {
        $pdo->rollBack();
        Response::json(['success' => false, 'message' => 'The selected project is unavailable'], 422);
    }

    if ($customerMode === 'existing') {
        $customerStatement = $pdo->prepare(
            'SELECT c.id, c.full_name, c.phone, c.email, c.address
             FROM customers c
             WHERE c.id = :customer_id
               AND EXISTS (
                 SELECT 1 FROM leads own_lead
                 WHERE own_lead.customer_id = c.id AND own_lead.assigned_to = :user_id
               )
             FOR UPDATE'
        );
        $customerStatement->execute(['customer_id' => $existingCustomerId, 'user_id' => $userId]);
        $customer = $customerStatement->fetch();
        if ($customer === false) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Select one of your assigned customers'], 403);
        }
        $customerId = (int) $customer['id'];
        $name = (string) $customer['full_name'];
        $phone = (string) $customer['phone'];
        $email = (string) ($customer['email'] ?? '');
        $address = $address !== '' ? $address : (string) ($customer['address'] ?? '');
    } else {
        $customerStatement = $pdo->prepare(
            'SELECT id FROM customers WHERE phone = :phone ORDER BY id LIMIT 1 FOR UPDATE'
        );
        $customerStatement->execute(['phone' => $phone]);
        $customerId = $customerStatement->fetchColumn();
        if ($customerId !== false) {
            $ownershipCheck = $pdo->prepare(
                'SELECT 1 FROM leads WHERE customer_id = :customer_id AND assigned_to = :user_id LIMIT 1'
            );
            $ownershipCheck->execute(['customer_id' => $customerId, 'user_id' => $userId]);
            if ($ownershipCheck->fetchColumn() === false) {
                $pdo->rollBack();
                Response::json(['success' => false, 'message' => 'This mobile number already belongs to a customer not assigned to you. Ask Admin to assign the customer.'], 409);
            }
            $customerId = (int) $customerId;
        } else {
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
        }
    }

    $pdo->prepare(
        'INSERT INTO leads
         (customer_id, project_id, source, enquiry_type, interest, message, status, assigned_to,
          lead_owner_id, ownership_locked_at, created_by, created_at, updated_at)
         VALUES (:customer_id, :project_id, \'marketing_associate\', :enquiry_type, :interest, :message,
                 \'new\', :assigned_to, :owner_id, UTC_TIMESTAMP(), :creator, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
    )->execute([
        'customer_id' => $customerId,
        'project_id' => $projectId,
        'enquiry_type' => $action === 'booking_request' ? 'booking_request' : 'site_visit',
        'interest' => $action === 'booking_request' ? 'plot' : 'site_visit',
        'message' => $message !== '' ? $message : null,
        'assigned_to' => $userId,
        'owner_id' => $userId,
        'creator' => $userId,
    ]);
    $leadId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        "INSERT INTO lead_ownership_history
         (lead_id, old_owner_id, new_owner_id, changed_by, reason)
         VALUES (:lead_id, NULL, :owner_id, :actor, 'Created and owned by Marketing Associate')"
    )->execute(['lead_id' => $leadId, 'owner_id' => $userId, 'actor' => $userId]);

    if ($action === 'booking_request') {
        $booking = BookingService::reserve($pdo, $userId, $leadId, $bookingPlotId);
        $adminIds = $pdo->query(
            "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.code = 'admin' AND u.account_status = 'active'"
        )->fetchAll(PDO::FETCH_COLUMN);
        $notify = $pdo->prepare(
            "INSERT INTO notifications (user_id, title, message, target_type, target_id)
             VALUES (:user_id, 'Marketing Associate booking request', :message, 'booking', :target_id)"
        );
        foreach ($adminIds as $adminId) {
            $notify->execute([
                'user_id' => (int) $adminId,
                'message' => $associate['full_name'] . ' submitted booking request ' . $booking['reference'] . ' for admin confirmation.',
                'target_id' => (int) $booking['id'],
            ]);
        }
        $pdo->commit();
        Response::json([
            'success' => true,
            'message' => 'Booking request submitted. The plot is reserved for 10 hours while an administrator reviews it.',
            'booking_reference' => $booking['reference'],
        ], 201);
    }

    $food = (string) ($_POST['preferred_food'] ?? 'unspecified');
    if (!in_array($food, ['veg', 'non_veg', 'unspecified'], true)
    ) {
        $pdo->rollBack();
        Response::json(['success' => false, 'message' => 'Choose a valid project, plot and food preference'], 422);
    }
    if ($visitPlotId !== null) {
        $plotCheck = $pdo->prepare(
            "SELECT id FROM plots
             WHERE id = :plot_id AND project_id = :project_id AND status = 'available'
             FOR UPDATE"
        );
        $plotCheck->execute(['plot_id' => $visitPlotId, 'project_id' => $projectId]);
        if ($plotCheck->fetchColumn() === false) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'The selected plot is unavailable for this project'], 422);
        }
    }
    if ($address === '') {
        $pdo->rollBack();
        Response::json(['success' => false, 'message' => 'Enter the customer address for the site visit'], 422);
    }
    $pdo->prepare(
        "INSERT INTO site_visits
         (lead_id, customer_id, project_id, plot_id, assigned_to, vehicle_type, preferred_food, visit_address,
          preferred_start, preferred_end, status, notes, created_at, updated_at)
         VALUES (:lead_id, :customer_id, :project_id, :plot_id, :assigned_to, :vehicle_type, :food, :address,
                 :preferred_start, :preferred_end, 'requested', :notes, UTC_TIMESTAMP(), UTC_TIMESTAMP())"
    )->execute([
        'lead_id' => $leadId,
        'customer_id' => $customerId,
        'project_id' => $projectId,
        'plot_id' => $visitPlotId,
        'assigned_to' => $userId,
        'vehicle_type' => $vehicleType,
        'food' => $food,
        'address' => $address !== '' ? $address : null,
        'preferred_start' => $visitSchedule['start_utc'],
        'preferred_end' => $visitSchedule['end_utc'],
        'notes' => json_encode([
            'visitor_count' => $visitorCount,
            'requested_by_role' => 'marketing_associate',
            'time_slot' => $visitSchedule['key'],
        ], JSON_THROW_ON_ERROR),
    ]);
    $visitId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, after_data)
         VALUES (:actor, \'site_visit_requested\', \'site_visit\', :entity_id, :after_data)'
    )->execute([
        'actor' => $userId,
        'entity_id' => $visitId,
        'after_data' => json_encode([
            'status' => 'requested',
            'project_id' => $projectId,
            'plot_id' => $visitPlotId,
            'vehicle_type' => $vehicleType,
            'preferred_start' => $visitSchedule['start_utc'],
            'time_slot' => $visitSchedule['key'],
        ], JSON_THROW_ON_ERROR),
    ]);
    $adminIds = $pdo->query(
        "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
         WHERE r.code = 'admin' AND u.account_status = 'active'"
    )->fetchAll(PDO::FETCH_COLUMN);
    $notify = $pdo->prepare(
        "INSERT INTO notifications (user_id, title, message, target_type, target_id)
         VALUES (:user_id, 'Marketing Associate site visit request', :message, 'site_visit', :target_id)"
    );
    foreach ($adminIds as $adminId) {
        $notify->execute([
            'user_id' => (int) $adminId,
            'message' => $associate['full_name'] . ' requested site visit SV-'
                . str_pad((string) $visitId, 6, '0', STR_PAD_LEFT) . ' for ' . $name . '.',
            'target_id' => $visitId,
        ]);
    }
    $pdo->commit();
    Response::json([
        'success' => true,
        'message' => 'Site visit request submitted for admin confirmation',
        'request_reference' => 'SV-' . str_pad((string) $visitId, 6, '0', STR_PAD_LEFT),
        'status' => 'requested',
    ], 201);
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    Response::json(['success' => false, 'message' => $exception->getMessage()], 409);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Marketing Associate request failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'Your request could not be submitted'], 500);
}

function positiveRequestId(mixed $value): ?int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}
