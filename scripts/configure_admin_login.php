<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../app/bootstrap.php';

$pdo = Database::connection();
if (($argv[1] ?? '') === '--list') {
    $users = $pdo->query(
        "SELECT u.id, u.full_name, u.account_status, c.login_id
         FROM users u JOIN roles r ON r.id = u.role_id
         LEFT JOIN admin_login_credentials c ON c.user_id = u.id
         WHERE r.code = 'admin' ORDER BY u.id"
    );
    foreach ($users as $user) {
        fwrite(STDOUT, sprintf("%d\t%s\t%s\t%s\n", $user['id'], $user['full_name'], $user['account_status'], $user['login_id'] ?? '(not configured)'));
    }
    exit;
}
$operation = $argv[1] ?? '';
if (!in_array($operation, ['--configure', '--enroll-recovery'], true) || count($argv) !== 4
    || !ctype_digit($argv[2]) || (int) $argv[2] < 1
    || strlen($argv[3]) > 190 || !filter_var($argv[3], FILTER_VALIDATE_EMAIL)
) {
    fwrite(STDERR, "Use --list, --configure <admin-id> <independently-verified-recovery-email>, or --enroll-recovery <admin-id> <independently-verified-recovery-email>. Only --configure reads a new password from standard input.\n");
    exit(2);
}
$password = '';
if ($operation === '--configure') {
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if (strlen($password) < 4 || strlen($password) > 72) {
        fwrite(STDERR, "The password must contain 4 to 72 bytes.\n");
        exit(2);
    }
}
$userId = (int) $argv[2];
$pdo->beginTransaction();
try {
    $statement = $pdo->prepare(
        "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
         WHERE u.id = :id AND r.code = 'admin' AND u.account_status = 'active' FOR UPDATE"
    );
    $statement->execute(['id' => $userId]);
    if ($statement->fetchColumn() === false) {
        throw new RuntimeException('The selected account is not an active administrator.');
    }
    $statement = $pdo->prepare('SELECT verified_recovery_email FROM admin_login_credentials WHERE user_id = :id FOR UPDATE');
    $statement->execute(['id' => $userId]);
    $credentials = $statement->fetch();
    if ($operation === '--enroll-recovery') {
        if ($credentials === false) {
            throw new RuntimeException('This administrator has no login ID; use --configure first.');
        }
        if ($credentials['verified_recovery_email'] !== null && $credentials['verified_recovery_email'] !== '') {
            throw new RuntimeException('A recovery address is already configured; this command cannot replace it.');
        }
        $pdo->prepare('UPDATE admin_login_credentials SET verified_recovery_email = :email WHERE user_id = :id')
            ->execute(['id' => $userId, 'email' => $argv[3]]);
        $pdo->prepare('UPDATE admin_password_reset_tokens SET consumed_at = UTC_TIMESTAMP() WHERE user_id = :id AND consumed_at IS NULL')
            ->execute(['id' => $userId]);
        $pdo->prepare(
            "INSERT INTO audit_logs (action, entity_type, entity_id)
             VALUES ('admin_recovery_enrolled_by_server_operator', 'user', :id)"
        )->execute(['id' => $userId]);
        $pdo->commit();
        fwrite(STDOUT, "Recovery address enrolled. The login ID and password were not changed.\n");
        exit;
    }
    if ($credentials !== false) {
        throw new RuntimeException('This administrator already has a login ID; use Admin Settings or password recovery.');
    }
    $pdo->prepare('INSERT INTO admin_login_credentials (user_id, login_id, verified_recovery_email) VALUES (:id, :login, :email)')
        ->execute(['id' => $userId, 'login' => 'admin', 'email' => $argv[3]]);
    $pdo->prepare('UPDATE users SET password_hash = :hash, session_version = session_version + 1 WHERE id = :id')
        ->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $userId]);
    $pdo->prepare(
        "INSERT INTO audit_logs (action, entity_type, entity_id, after_data)
         VALUES ('admin_login_configured_by_server_operator', 'user', :id, :data)"
    )->execute(['id' => $userId, 'data' => json_encode(['login_id' => 'admin'], JSON_THROW_ON_ERROR)]);
    $pdo->commit();
    fwrite(STDOUT, "Administrator login configured. No other accounts were changed.\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Administrator setup failed: " . $exception->getMessage() . "\n");
    exit(1);
}
