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
$loginId = trim((string) ($_POST['login_id'] ?? ''));
$current = (string) ($_POST['current_password'] ?? '');
$password = (string) ($_POST['new_password'] ?? '');
$confirmation = (string) ($_POST['confirm_password'] ?? '');
if ($loginId === '' || mb_strlen($loginId) > 190 || preg_match('/[\x00-\x1f\x7f]/', $loginId)
    || strlen($current) > 200 || strlen($password) > 72
    || ($password !== '' && (strlen($password) < 4 || $password !== $confirmation))
    || ($password === '' && $confirmation !== '')
) {
    Response::json(['success' => false, 'message' => 'Enter a valid login ID and matching new passwords of at least four characters'], 422);
}
$pdo = Database::connection();
$limit = $pdo->prepare(
    "SELECT COUNT(*) FROM audit_logs WHERE action = 'admin_credentials_verification_failed'
     AND entity_id = :id AND created_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE"
);
$limit->execute(['id' => (int) $admin['id']]);
if ((int) $limit->fetchColumn() >= 5) {
    Response::json(['success' => false, 'message' => 'Too many attempts. Try again later'], 429);
}
$pdo->beginTransaction();
try {
    $statement = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id FOR UPDATE');
    $statement->execute(['id' => (int) $admin['id']]);
    $hash = $statement->fetchColumn();
    if ($hash === false || !password_verify($current, $hash)) {
        $pdo->rollBack();
        $pdo->prepare(
            "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id)
             VALUES (:actor, 'admin_credentials_verification_failed', 'user', :id)"
        )->execute(['actor' => (int) $admin['id'], 'id' => (int) $admin['id']]);
        Response::json(['success' => false, 'message' => 'Current password is incorrect'], 403);
    }
    $conflict = $pdo->prepare(
        "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
         LEFT JOIN admin_login_credentials c ON c.user_id = u.id
         WHERE r.code = 'admin' AND u.id <> :id AND c.user_id IS NULL
           AND (u.email = :email OR u.phone = :phone) LIMIT 1 FOR UPDATE"
    );
    $conflict->execute(['id' => (int) $admin['id'], 'email' => $loginId, 'phone' => $loginId]);
    if ($conflict->fetchColumn() !== false) {
        $pdo->rollBack();
        Response::json(['success' => false, 'message' => 'That login ID is already in use'], 409);
    }
    $statement = $pdo->prepare('SELECT user_id FROM admin_login_credentials WHERE user_id = :id FOR UPDATE');
    $statement->execute(['id' => (int) $admin['id']]);
    $exists = $statement->fetchColumn() !== false;
    $statement = $pdo->prepare($exists
        ? 'UPDATE admin_login_credentials SET login_id = :login_id WHERE user_id = :id'
        : 'INSERT INTO admin_login_credentials (user_id, login_id) VALUES (:id, :login_id)');
    $statement->execute(['id' => (int) $admin['id'], 'login_id' => $loginId]);
    if ($password !== '') {
        $statement = $pdo->prepare('UPDATE users SET password_hash = :hash, session_version = session_version + 1 WHERE id = :id');
        $statement->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => (int) $admin['id']]);
    } else {
        $pdo->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = :id')
            ->execute(['id' => (int) $admin['id']]);
    }
    $statement = $pdo->prepare('SELECT session_version FROM users WHERE id = :id');
    $statement->execute(['id' => (int) $admin['id']]);
    $version = (int) $statement->fetchColumn();
    $pdo->prepare('UPDATE admin_password_reset_tokens SET consumed_at = UTC_TIMESTAMP() WHERE user_id = :id AND consumed_at IS NULL')
        ->execute(['id' => (int) $admin['id']]);
    $pdo->prepare(
        "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, after_data)
         VALUES (:actor, 'admin_credentials_updated', 'user', :id, :after_data)"
    )->execute([
        'actor' => (int) $admin['id'], 'id' => (int) $admin['id'],
        'after_data' => json_encode(['login_id' => $loginId, 'password_changed' => $password !== ''], JSON_THROW_ON_ERROR),
    ]);
    $pdo->commit();
    session_regenerate_id(true);
    $_SESSION['session_version'] = $version;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    Response::json(['success' => true, 'message' => 'Credentials updated. Use the new login ID next time.']);
} catch (PDOException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($exception->getCode() === '23000') {
        Response::json(['success' => false, 'message' => 'That login ID is already in use'], 409);
    }
    error_log('Admin credential update failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'Credentials could not be updated'], 500);
}
