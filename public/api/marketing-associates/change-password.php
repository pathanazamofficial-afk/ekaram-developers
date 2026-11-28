<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
Security::startSession();
$associate = Auth::requireMarketingAssociatePasswordApi();
header('Cache-Control: no-store, private');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Response::json(['success' => false, 'message' => 'Your session expired. Refresh the page and try again.'], 403);
}

$newPassword = (string) ($_POST['new_password'] ?? '');
$confirmPassword = (string) ($_POST['confirm_password'] ?? '');
$currentPassword = (string) ($_POST['current_password'] ?? '');
if (!MarketingAssociateAccountService::validPassword($newPassword)
    || !hash_equals($newPassword, $confirmPassword)
) {
    Response::json(['success' => false, 'message' => 'Use at least 8 characters with a letter and a number, and make sure both new passwords match.'], 422);
}

$pdo = Database::connection();
$statement = $pdo->prepare(
    'SELECT u.password_hash, u.session_version, ma.must_change_password
     FROM users u JOIN marketing_associates ma ON ma.user_id = u.id
     WHERE u.id = :user_id FOR UPDATE'
);
$pdo->beginTransaction();
try {
    $statement->execute(['user_id' => (int) $associate['id']]);
    $account = $statement->fetch();
    if ($account === false) {
        $pdo->rollBack();
        Response::json(['success' => false, 'message' => 'Associate account not found.'], 404);
    }
    $mustChange = (bool) $account['must_change_password'];
    if ((!$mustChange && !password_verify($currentPassword, $account['password_hash']))
        || ($mustChange && password_verify($newPassword, $account['password_hash']))
    ) {
        $pdo->rollBack();
        Response::json(['success' => false, 'message' => $mustChange ? 'Choose a password different from the temporary password.' : 'Current password is incorrect.'], 422);
    }

    $nextVersion = (int) $account['session_version'] + 1;
    $pdo->prepare(
        'UPDATE users SET password_hash = :password_hash, session_version = :session_version WHERE id = :user_id'
    )->execute([
        'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
        'session_version' => $nextVersion,
        'user_id' => (int) $associate['id'],
    ]);
    $pdo->prepare('UPDATE marketing_associates SET must_change_password = 0 WHERE user_id = :user_id')
        ->execute(['user_id' => (int) $associate['id']]);
    $pdo->prepare(
        "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, ip_address)
         VALUES (:actor, 'marketing_associate_password_changed', 'marketing_associate', :entity_id, :ip)"
    )->execute([
        'actor' => (int) $associate['id'],
        'entity_id' => (int) $associate['id'],
        'ip' => substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
    ]);
    $pdo->commit();

    session_regenerate_id(true);
    $_SESSION['session_version'] = $nextVersion;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    Response::json(['success' => true, 'message' => 'Password changed successfully.', 'redirect_url' => '/marketing-associate/index.php']);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Marketing Associate password change failed: ' . $exception->getMessage());
    Response::json(['success' => false, 'message' => 'Password could not be changed. Please try again.'], 500);
}
