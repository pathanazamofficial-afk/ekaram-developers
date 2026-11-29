<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';
Security::startSession();
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your session expired. Refresh the page and try again.';
    } else {
        $identity = trim((string) ($_POST['identity'] ?? ''));
        if ($identity === '' || mb_strlen($identity) > 190) {
            http_response_code(422);
            $error = 'Enter a valid login ID.';
        } else {
            $pdo = Database::connection();
            $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
            $limit = $pdo->prepare(
                "SELECT COUNT(*) FROM audit_logs WHERE action = 'admin_password_reset_requested'
                 AND ip_address = :ip AND created_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE"
            );
            $limit->execute(['ip' => $ip]);
            if ((int) $limit->fetchColumn() >= 5) {
                http_response_code(429);
                $error = 'Too many requests. Try again later.';
            } else {
                $statement = $pdo->prepare(
                    "SELECT u.id, c.verified_recovery_email FROM admin_login_credentials c
                     JOIN users u ON u.id = c.user_id JOIN roles r ON r.id = u.role_id
                     WHERE c.login_id = :login AND r.code = 'admin' AND u.account_status = 'active'"
                );
                $statement->execute(['login' => $identity]);
                $user = $statement->fetch();
                $accountLimited = false;
                if ($user !== false) {
                    $accountLimit = $pdo->prepare(
                        "SELECT COUNT(*) FROM audit_logs WHERE action = 'admin_password_reset_requested'
                         AND entity_id = :id AND created_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE"
                    );
                    $accountLimit->execute(['id' => (int) $user['id']]);
                    $accountLimited = (int) $accountLimit->fetchColumn() >= 5;
                }
                $pdo->prepare("INSERT INTO audit_logs (action, entity_type, entity_id, ip_address) VALUES ('admin_password_reset_requested', 'user', :id, :ip)")
                    ->execute(['id' => $user === false ? null : (int) $user['id'], 'ip' => $ip]);
                if (!$accountLimited && $user !== false && filter_var($user['verified_recovery_email'], FILTER_VALIDATE_EMAIL)) {
                    $url = appConfig()['url'];
                    $parts = parse_url($url);
                    $sender = (string) getenv('ADMIN_RECOVERY_FROM');
                    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
                        || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                        || isset($parts['query']) || isset($parts['fragment'])
                        || !filter_var($sender, FILTER_VALIDATE_EMAIL)
                    ) {
                        error_log('Administrator recovery is not configured with an HTTPS APP_URL and ADMIN_RECOVERY_FROM.');
                    } else {
                        $token = bin2hex(random_bytes(32));
                        $pdo->prepare(
                            'INSERT INTO admin_password_reset_tokens (user_id, token_hash, expires_at)
                             VALUES (:id, :hash, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE))'
                        )->execute(['id' => (int) $user['id'], 'hash' => hash('sha256', $token, true)]);
                        $link = $url . '/admin/reset-password.php#' . $token;
                        if (!mail($user['verified_recovery_email'], 'Administrator password recovery', "Open this link to reset your administrator password. It expires in 15 minutes:\n\n" . $link . "\n", "From: " . $sender . "\r\n")) {
                            error_log('Administrator password recovery email could not be sent.');
                        }
                    }
                }
                $message = 'If recovery is configured for this login ID, a reset link will be sent.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Admin password recovery</title><link rel="stylesheet" href="/assets/css/style.css"><link rel="stylesheet" href="/assets/css/admin.css"></head>
<body class="admin-page"><main class="admin-auth">
  <h1>Administrator password recovery</h1>
  <?php if ($error !== ''): ?><p class="admin-alert" role="alert"><?= Security::escape($error) ?></p><?php endif; ?>
  <?php if ($message !== ''): ?><p role="status"><?= Security::escape($message) ?></p><?php endif; ?>
  <form method="post" class="admin-form">
    <input type="hidden" name="csrf_token" value="<?= Security::escape(Security::csrfToken()) ?>">
    <label>Login ID<input name="identity" required maxlength="190" autocomplete="username"></label>
    <button class="button button-dark" type="submit">Send recovery link</button>
  </form>
  <p><a href="/admin/login.php">Return to sign in</a></p>
</main></body></html>
