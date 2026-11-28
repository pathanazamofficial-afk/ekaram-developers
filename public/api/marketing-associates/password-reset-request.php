<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
Security::startSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Response::json(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.'], 403);
}

$loginId = trim((string) ($_POST['login_id'] ?? ''));
if ($loginId === '' || mb_strlen($loginId) > 64) {
    Response::json(['success' => false, 'message' => 'Enter a valid Login ID.'], 422);
}

$pdo = Database::connection();
$ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
if ($ip !== '') {
    $limit = $pdo->prepare(
        "SELECT COUNT(*) FROM audit_logs
         WHERE action = 'marketing_associate_password_reset_request_attempt'
           AND ip_address = :ip
           AND created_at >= UTC_TIMESTAMP() - INTERVAL 1 HOUR"
    );
    $limit->execute(['ip' => $ip]);
    if ((int) $limit->fetchColumn() >= 5) {
        Response::json([
            'success' => true,
            'message' => 'If the Login ID belongs to an associate account, the request has been submitted for administrator review.',
        ]);
    }
    $pdo->prepare(
        "INSERT INTO audit_logs (action, entity_type, ip_address)
         VALUES ('marketing_associate_password_reset_request_attempt', 'marketing_associate', :ip)"
    )->execute(['ip' => $ip]);
}

$statement = $pdo->prepare(
    "SELECT ma.id
     FROM marketing_associates ma
     JOIN users u ON u.id = ma.user_id
     JOIN roles r ON r.id = u.role_id AND r.code = 'marketing_associate'
     WHERE ma.login_id = :login_id
     LIMIT 1"
);
$statement->execute(['login_id' => $loginId]);
$associateId = $statement->fetchColumn();
if ($associateId !== false) {
    try {
        $pdo->prepare(
            "INSERT INTO marketing_associate_password_reset_requests (associate_id, request_status)
             VALUES (:associate_id, 'pending')"
        )->execute(['associate_id' => (int) $associateId]);
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '23000') {
            error_log('Marketing Associate password reset request failed: ' . $exception->getMessage());
            Response::json(['success' => false, 'message' => 'Unable to submit the request right now. Please try again later.'], 500);
        }
    }
}

Response::json([
    'success' => true,
    'message' => 'If the Login ID belongs to an associate account, the request has been submitted for administrator review.',
]);
