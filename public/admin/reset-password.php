<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';
header('Referrer-Policy: no-referrer');
Security::startSession();
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string) ($_POST['token'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['confirmation'] ?? '');
    if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your session expired. Open the recovery link again.';
    } elseif (!preg_match('/^[a-f0-9]{64}$/D', $token) || strlen($password) < 4
        || strlen($password) > 72 || $password !== $confirmation
    ) {
        http_response_code(422);
        $error = 'Enter matching passwords of 4 to 72 bytes using a valid recovery link.';
    } else {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $statement = $pdo->prepare(
                "SELECT t.id, t.user_id FROM admin_password_reset_tokens t
                 JOIN users u ON u.id = t.user_id JOIN roles r ON r.id = u.role_id
                 WHERE t.token_hash = :hash AND t.consumed_at IS NULL AND t.expires_at > UTC_TIMESTAMP()
                   AND r.code = 'admin' AND u.account_status = 'active' FOR UPDATE"
            );
            $statement->execute(['hash' => hash('sha256', $token, true)]);
            $row = $statement->fetch();
            if ($row === false) {
                $pdo->rollBack();
                http_response_code(400);
                $error = 'This recovery link is invalid, expired or already used.';
            } else {
                $pdo->prepare('UPDATE users SET password_hash = :hash, session_version = session_version + 1 WHERE id = :id')
                    ->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => (int) $row['user_id']]);
                $pdo->prepare('UPDATE admin_password_reset_tokens SET consumed_at = UTC_TIMESTAMP() WHERE user_id = :id AND consumed_at IS NULL')
                    ->execute(['id' => (int) $row['user_id']]);
                $pdo->prepare("INSERT INTO audit_logs (action, entity_type, entity_id) VALUES ('admin_password_reset', 'user', :id)")
                    ->execute(['id' => (int) $row['user_id']]);
                $pdo->commit();
                $message = 'Password updated. You can now sign in.';
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Administrator password reset failed: ' . $exception->getMessage());
            http_response_code(500);
            $error = 'The password could not be updated.';
        }
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Reset administrator password</title><link rel="stylesheet" href="/assets/css/style.css"><link rel="stylesheet" href="/assets/css/admin.css"><script src="/assets/js/admin-password-reset.js" defer></script></head>
<body class="admin-page"><main class="admin-auth">
  <h1>Reset administrator password</h1>
  <?php if ($error !== ''): ?><p class="admin-alert" role="alert"><?= Security::escape($error) ?></p><?php endif; ?>
  <?php if ($message !== ''): ?><p role="status"><?= Security::escape($message) ?></p><?php else: ?>
  <form method="post" class="admin-form">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <input type="hidden" name="token" id="admin-reset-token" value="<?= Security::escape((string) ($_POST['token'] ?? '')) ?>">
    <label>New password<input type="password" name="password" required minlength="4" maxlength="72" autocomplete="new-password"></label>
    <label>Confirm password<input type="password" name="confirmation" required minlength="4" maxlength="72" autocomplete="new-password"></label>
    <button class="button button-dark" type="submit">Reset password</button>
  </form>
  <?php endif; ?>
  <p><a href="/admin/login.php">Return to sign in</a></p>
</main></body></html>
