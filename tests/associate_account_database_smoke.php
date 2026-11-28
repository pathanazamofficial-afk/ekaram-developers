<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$pdo = Database::connection();
if ($pdo->inTransaction()) {
    throw new RuntimeException('Run this smoke test without an existing transaction');
}

Security::startSession();
$savedSession = $_SESSION;
$pdo->beginTransaction();
try {
    $roleId = $pdo->query("SELECT id FROM roles WHERE code = 'marketing_associate'")->fetchColumn();
    if ($roleId === false) {
        throw new RuntimeException('The Marketing Associate role is not configured');
    }

    $marker = bin2hex(random_bytes(6));
    $phoneDigits = (string) random_int(6000000000, 9999999999);
    $phone = '+91' . $phoneDigits;
    $testPassword = 'AssociateSmoke2026';
    $email = 'associate-smoke-' . $marker . '@example.invalid';
    $legacyEmployeeId = 'LEGACY' . strtoupper($marker);
    $joinedAt = '2020-01-02';
    $pdo->prepare(
        "INSERT INTO users (role_id, full_name, email, phone, password_hash, account_status)
         VALUES (:role_id, :full_name, :email, :phone, :password_hash, 'active')"
    )->execute([
        'role_id' => (int) $roleId,
        'full_name' => 'Account security smoke ' . $marker,
        'email' => $email,
        'phone' => $phone,
        'password_hash' => password_hash($testPassword, PASSWORD_DEFAULT),
    ]);
    $userId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO marketing_associates
         (user_id, must_change_password, designation_code, approval_status)
         VALUES (:user_id, 1, 'deputy_director', 'approved')"
    )->execute([
        'user_id' => $userId,
    ]);
    $associateId = (int) $pdo->lastInsertId();
    $loginId = 'MA' . str_pad((string) $associateId, 6, '0', STR_PAD_LEFT);
    $pdo->prepare(
        'INSERT INTO employee_profiles (user_id, employee_code, joined_at)
         VALUES (:user_id, :employee_code, :joined_at)'
    )->execute([
        'user_id' => $userId,
        'employee_code' => $legacyEmployeeId,
        'joined_at' => $joinedAt,
    ]);
    $pdo->prepare(
        'INSERT INTO marketing_associate_profiles (user_id, reporting_manager_id) VALUES (:user_id, NULL)'
    )->execute(['user_id' => $userId]);
    $collisions = $pdo->query(
        "SELECT assigned_id, COUNT(*) FROM (
           SELECT COALESCE(NULLIF(ep.employee_code, ''), CONCAT('MA', LPAD(ma.id, 6, '0'))) AS assigned_id
           FROM marketing_associates ma
           LEFT JOIN employee_profiles ep ON ep.user_id = ma.user_id
         ) AS identifiers
         GROUP BY assigned_id HAVING COUNT(*) > 1"
    )->fetchAll();
    $expect(!$collisions, 'The employee-ID migration preflight detected a collision in the test dataset');
    $pdo->exec(
        "UPDATE marketing_associates ma
         LEFT JOIN employee_profiles ep ON ep.user_id = ma.user_id
         SET ma.employee_id = COALESCE(NULLIF(ma.employee_id, ''), NULLIF(ep.employee_code, ''),
                                       CONCAT('MA', LPAD(ma.id, 6, '0'))),
             ma.login_id = COALESCE(NULLIF(ma.login_id, ''), CONCAT('MA', LPAD(ma.id, 6, '0'))),
             ma.joined_at = COALESCE(ma.joined_at, ep.joined_at)
         WHERE ma.employee_id IS NULL OR ma.login_id IS NULL OR ma.joined_at IS NULL"
    );
    $identity = $pdo->prepare(
        'SELECT employee_id, login_id, joined_at FROM marketing_associates WHERE id = :id'
    );
    $identity->execute(['id' => $associateId]);
    $migratedIdentity = $identity->fetch();
    $expect(
        $migratedIdentity !== false
            && $migratedIdentity['employee_id'] === $legacyEmployeeId
            && $migratedIdentity['login_id'] === $loginId
            && $migratedIdentity['joined_at'] === $joinedAt,
        'The account migration did not preserve the legacy employee ID or joining date'
    );

    foreach ([
        $loginId,
        $phoneDigits,
        '+91 ' . substr($phoneDigits, 0, 5) . '-' . substr($phoneDigits, 5),
    ] as $loginIdentity) {
        $loginAccount = MarketingAssociateAccountService::findByLoginIdentity($pdo, $loginIdentity);
        $expect(
            $loginAccount !== null
                && (int) $loginAccount['id'] === $userId
                && password_verify($testPassword, $loginAccount['password_hash']),
            'Associate login did not resolve the account by Login ID or mobile number.'
        );
    }

    $expect(
        MarketingAssociateAccountService::conflictsWithAssociateIdentity($pdo, $loginId),
        'The existing Login ID was not detected as a conflict'
    );
    $expect(
        !MarketingAssociateAccountService::conflictsWithAssociateIdentity($pdo, $loginId, $userId),
        'The current account was not excluded from its own Login ID check'
    );
    $expect(
        MarketingAssociateAccountService::conflictsWithAssociateIdentity($pdo, $email),
        'The associate email was not detected as an identity conflict'
    );
    $expect(
        MarketingAssociateAccountService::conflictsWithAssociateIdentity($pdo, $phone),
        'The associate phone was not detected as an identity conflict'
    );

    $filters = MarketingAssociateAccountService::normalizeFilters([
        'search' => $loginId,
        'designation' => 'deputy_director',
        'status' => 'active',
    ]);
    $matches = MarketingAssociateAccountService::fetch($pdo, $filters);
    $match = null;
    foreach ($matches as $row) {
        if ((int) $row['associate_id'] === $associateId) {
            $match = $row;
            break;
        }
    }
    $expect($match !== null, 'Filtered associate search did not return the matching account');
    $expect(!empty($match['must_change_password']), 'The mandatory password-change state was not returned');

    $requestInsert = $pdo->prepare(
        "INSERT INTO marketing_associate_password_reset_requests (associate_id, request_status)
         VALUES (:associate_id, 'pending')"
    );
    $requestInsert->execute(['associate_id' => $associateId]);
    try {
        $requestInsert->execute(['associate_id' => $associateId]);
        throw new RuntimeException('A duplicate pending reset request was accepted');
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '23000') {
            throw $exception;
        }
    }
    $pendingCount = $pdo->prepare(
        "SELECT COUNT(*) FROM marketing_associate_password_reset_requests
         WHERE associate_id = :associate_id AND request_status = 'pending'"
    );
    $pendingCount->execute(['associate_id' => $associateId]);
    $expect((int) $pendingCount->fetchColumn() === 1, 'The pending-request constraint did not preserve one request');

    $_SESSION['user_id'] = $userId;
    $_SESSION['role_code'] = 'marketing_associate';
    $_SESSION['session_version'] = 0;
    $expect(Auth::currentUser() === null, 'A stale associate session was not invalidated');
    $expect(!isset($_SESSION['user_id']), 'The invalidated associate session remained authenticated');

    echo "Associate account database smoke test passed." . PHP_EOL;
} finally {
    $_SESSION = $savedSession;
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
