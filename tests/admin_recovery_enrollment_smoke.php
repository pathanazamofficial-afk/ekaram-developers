<?php
declare(strict_types=1);

if (getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_DATABASE') !== 'ekaram_isolated_admin_20261129') {
    throw new RuntimeException('Run only against the dedicated local isolated admin test database.');
}

$case = $argv[1] ?? '';
if ($case === '') {
    foreach (['enroll', 'existing', 'missing', 'inactive', 'invalid'] as $test) {
        $process = proc_open([PHP_BINARY, __FILE__, $test], [
            0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not start enrollment test.');
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        if ($exit !== ($test === 'enroll' ? 0 : ($test === 'invalid' ? 2 : 1))
            || !str_contains($output, 'FIXTURE_CHECK_PASSED')
        ) {
            throw new RuntimeException("Enrollment case $test failed: $output $errors");
        }
    }
    echo "Admin recovery enrollment checks passed using temporary tables.\n";
    exit;
}

require_once __DIR__ . '/../app/bootstrap.php';
$pdo = Database::connection();
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'ekaram_isolated_admin_20261129') {
    throw new RuntimeException('Wrong test database.');
}
foreach ([
    'CREATE TEMPORARY TABLE roles (id INT PRIMARY KEY, code VARCHAR(40))',
    'CREATE TEMPORARY TABLE users (id INT PRIMARY KEY, role_id INT, account_status VARCHAR(30), password_hash VARCHAR(255), session_version INT)',
    'CREATE TEMPORARY TABLE admin_login_credentials (user_id INT PRIMARY KEY, login_id VARCHAR(190), verified_recovery_email VARCHAR(190))',
    'CREATE TEMPORARY TABLE admin_password_reset_tokens (user_id INT, consumed_at DATETIME NULL)',
    'CREATE TEMPORARY TABLE audit_logs (action VARCHAR(100), entity_type VARCHAR(30), entity_id INT)',
] as $sql) {
    $pdo->exec($sql);
}
$pdo->exec("INSERT INTO roles VALUES (1, 'admin')");
$pdo->prepare('INSERT INTO users VALUES (1, 1, :status, :hash, 7)')
    ->execute(['status' => $case === 'inactive' ? 'inactive' : 'active', 'hash' => 'unchanged-hash']);
if ($case !== 'missing') {
    $pdo->prepare('INSERT INTO admin_login_credentials VALUES (1, :login, :email)')
        ->execute(['login' => 'unchanged-login', 'email' => $case === 'existing' ? 'old@example.invalid' : null]);
}
$pdo->exec('INSERT INTO admin_password_reset_tokens VALUES (1, NULL)');

register_shutdown_function(static function () use ($pdo, $case): void {
    $user = $pdo->query('SELECT password_hash, session_version FROM users WHERE id = 1')->fetch();
    $credentials = $pdo->query('SELECT login_id, verified_recovery_email FROM admin_login_credentials WHERE user_id = 1')->fetch();
    $token = $pdo->query('SELECT consumed_at FROM admin_password_reset_tokens WHERE user_id = 1')->fetchColumn();
    $audits = (int) $pdo->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    $expectedEmail = $case === 'enroll' ? 'verified@example.invalid' : ($case === 'existing' ? 'old@example.invalid' : null);
    if ($user['password_hash'] !== 'unchanged-hash' || (int) $user['session_version'] !== 7
        || ($case === 'missing' ? $credentials !== false
            : ($credentials['login_id'] !== 'unchanged-login' || $credentials['verified_recovery_email'] !== $expectedEmail))
        || (($case === 'enroll') !== ($token !== null))
        || $audits !== ($case === 'enroll' ? 1 : 0)
    ) {
        fwrite(STDERR, "Fixture verification failed for $case.\n");
        exit(1);
    }
    echo "FIXTURE_CHECK_PASSED\n";
});

$argv = ['', '--enroll-recovery', '1', $case === 'invalid' ? 'invalid' : 'verified@example.invalid'];
require __DIR__ . '/../scripts/configure_admin_login.php';
