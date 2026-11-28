<?php
declare(strict_types=1);

require_once __DIR__ . '/../../../app/bootstrap.php';
Security::startSession();
$admin = Auth::requireAdminApi();
header('Cache-Control: no-store, private');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    Response::json(['success' => false, 'message' => 'Method not allowed'], 405);
}
if (!Security::verifyCsrf($_POST['csrf_token'] ?? null)) {
    Response::json(['success' => false, 'message' => 'Invalid request token'], 403);
}

$action = trim((string) ($_POST['action'] ?? ''));
$pdo = Database::connection();
$adminId = (int) $admin['id'];
$ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null;

$savePassword = static function (
    PDO $pdo,
    int $userId,
    int $associateId,
    int $adminId,
    string $password,
    ?int $requestId,
    ?string $ip
): void {
    if (!MarketingAssociateAccountService::validPassword($password)) {
        Response::json(['success' => false, 'message' => 'Use at least 8 characters with a letter and a number.'], 422);
    }

    $account = $pdo->prepare(
        'SELECT session_version FROM users WHERE id = :user_id FOR UPDATE'
    );
    $account->execute(['user_id' => $userId]);
    $sessionVersion = $account->fetchColumn();
    if ($sessionVersion === false) {
        throw new RuntimeException('The associate account could not be found.');
    }

    $pdo->prepare(
        'UPDATE users SET password_hash = :password_hash, session_version = :session_version WHERE id = :user_id'
    )->execute([
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'session_version' => (int) $sessionVersion + 1,
        'user_id' => $userId,
    ]);
    $pdo->prepare(
        'UPDATE marketing_associates
         SET must_change_password = 1, last_password_reset_at = UTC_TIMESTAMP(),
             last_password_reset_by = :admin_id
         WHERE id = :associate_id'
    )->execute(['admin_id' => $adminId, 'associate_id' => $associateId]);
    $pdo->prepare(
        "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, after_data, ip_address)
         VALUES (:actor, 'marketing_associate_admin_password_reset', 'marketing_associate', :entity_id,
                 :after_data, :ip)"
    )->execute([
        'actor' => $adminId,
        'entity_id' => $associateId,
        'after_data' => json_encode([
            'must_change_password' => true,
            'password_reset_request_id' => $requestId,
        ], JSON_THROW_ON_ERROR),
        'ip' => $ip,
    ]);
};

if ($action === 'create_account') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $employeeId = strtoupper(trim((string) ($_POST['employee_id'] ?? '')));
    $loginId = trim((string) ($_POST['login_id'] ?? ''));
    $mobile = preg_replace('/\D+/', '', (string) ($_POST['mobile'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $designation = trim((string) ($_POST['designation_code'] ?? ''));
    $managerInput = trim((string) ($_POST['reporting_manager_id'] ?? ''));
    $status = trim((string) ($_POST['account_status'] ?? 'active'));
    $password = (string) ($_POST['password'] ?? '');
    $managerId = $managerInput === '' ? null : filter_var($managerInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($fullName === '' || mb_strlen($fullName) > 150
        || !preg_match('/^[A-Za-z0-9._-]{2,40}$/', $employeeId)
        || !preg_match('/^[A-Za-z0-9._-]{3,64}$/', $loginId)
        || !preg_match('/^[6-9][0-9]{9}$/', $mobile)
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || !array_key_exists($designation, MarketingAssociateHierarchy::DESIGNATIONS)
        || ($managerInput !== '' && $managerId === false)
        || !in_array($status, ['active', 'inactive'], true)
        || !MarketingAssociateAccountService::validPassword($password)
    ) {
        Response::json(['success' => false, 'message' => 'Check the associate details, hierarchy assignment, and password requirements.'], 422);
    }

    $managerId = $managerId === false ? null : $managerId;
    if (!MarketingAssociateHierarchy::assignmentIsValid($pdo, $designation, $managerId)) {
        Response::json(['success' => false, 'message' => 'Choose an active approved reporting manager at the required hierarchy level. Deputy Director has no reporting manager.'], 422);
    }
    if (MarketingAssociateAccountService::conflictsWithAssociateIdentity($pdo, $loginId)) {
        Response::json(['success' => false, 'message' => 'The Login ID conflicts with another associate Login ID, email, or mobile number.'], 409);
    }

    $pdo->beginTransaction();
    try {
        $roleId = $pdo->query("SELECT id FROM roles WHERE code = 'marketing_associate'")->fetchColumn();
        if ($roleId === false) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Marketing Associate role is not configured.'], 409);
        }
        $pdo->prepare(
            "INSERT INTO users (role_id, full_name, email, phone, password_hash, account_status, approved_by, approved_at)
             VALUES (:role_id, :full_name, :email, :phone, :password_hash, :account_status, :admin_id, UTC_TIMESTAMP())"
        )->execute([
            'role_id' => (int) $roleId,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => '+91' . $mobile,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'account_status' => $status,
            'admin_id' => $adminId,
        ]);
        $userId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            "INSERT INTO marketing_associates
             (user_id, employee_id, login_id, must_change_password, joined_at, designation_code,
              approval_status, approved_by, approved_at)
             VALUES (:user_id, :employee_id, :login_id, 1, CURDATE(), :designation,
                     'approved', :admin_id, UTC_TIMESTAMP())"
        )->execute([
            'user_id' => $userId,
            'employee_id' => $employeeId,
            'login_id' => $loginId,
            'designation' => $designation,
            'admin_id' => $adminId,
        ]);
        $associateId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            'INSERT INTO marketing_associate_profiles (user_id, reporting_manager_id) VALUES (:user_id, :manager_id)'
        )->execute(['user_id' => $userId, 'manager_id' => $managerId]);
        $pdo->prepare('INSERT INTO wallets (user_id) VALUES (:user_id) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id)')
            ->execute(['user_id' => $userId]);
        $pdo->prepare(
            "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, after_data, ip_address)
             VALUES (:actor, 'marketing_associate_created_by_admin', 'marketing_associate', :entity_id,
                     :after_data, :ip)"
        )->execute([
            'actor' => $adminId,
            'entity_id' => $associateId,
            'after_data' => json_encode([
                'employee_id' => $employeeId,
                'login_id' => $loginId,
                'designation_code' => $designation,
                'reporting_manager_id' => $managerId,
                'account_status' => $status,
                'must_change_password' => true,
            ], JSON_THROW_ON_ERROR),
            'ip' => $ip,
        ]);
        $pdo->commit();
        Response::json(['success' => true, 'message' => 'Associate account created. The temporary password is shown only in this page.']);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === '23000') {
            Response::json(['success' => false, 'message' => 'Employee ID, Login ID, email, or mobile number is already in use.'], 409);
        }
        error_log('Marketing Associate account creation failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'The associate account could not be created.'], 500);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Marketing Associate account creation failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'The associate account could not be created.'], 500);
    }
}

if ($action === 'update_account') {
    $associateId = filter_var($_POST['associate_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $loginId = trim((string) ($_POST['login_id'] ?? ''));
    $status = trim((string) ($_POST['account_status'] ?? ''));
    if ($associateId === false || !preg_match('/^[A-Za-z0-9._-]{3,64}$/', $loginId)
        || !in_array($status, array_merge(['active', 'inactive'], MarketingAssociateAccountService::ACCOUNT_STATUSES), true)
    ) {
        Response::json(['success' => false, 'message' => 'Enter a valid Login ID and account status.'], 422);
    }

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            'SELECT ma.user_id, ma.login_id, ma.approval_status, ma.designation_code, u.account_status
             FROM marketing_associates ma JOIN users u ON u.id = ma.user_id
             WHERE ma.id = :id FOR UPDATE'
        );
        $statement->execute(['id' => $associateId]);
        $before = $statement->fetch();
        if ($before === false) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Associate account not found.'], 404);
        }
        if (MarketingAssociateAccountService::conflictsWithAssociateIdentity($pdo, $loginId, (int) $before['user_id'])) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'The Login ID conflicts with another associate Login ID, email, or mobile number.'], 409);
        }
        $approved = $before['approval_status'] === 'approved';
        if ((!$approved && $status !== $before['account_status'])
            || ($approved && !in_array($status, ['active', 'inactive'], true))
            || ($status === 'active' && !array_key_exists((string) $before['designation_code'], MarketingAssociateHierarchy::DESIGNATIONS))
        ) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Only approved associates with a valid designation can be activated or deactivated here.'], 409);
        }
        $pdo->prepare('UPDATE marketing_associates SET login_id = :login_id WHERE id = :id')
            ->execute(['login_id' => $loginId, 'id' => $associateId]);
        $pdo->prepare('UPDATE users SET account_status = :account_status WHERE id = :user_id')
            ->execute(['account_status' => $status, 'user_id' => (int) $before['user_id']]);
        $pdo->prepare(
            "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, before_data, after_data, ip_address)
             VALUES (:actor, 'marketing_associate_account_updated', 'marketing_associate', :entity_id,
                     :before_data, :after_data, :ip)"
        )->execute([
            'actor' => $adminId,
            'entity_id' => (int) $associateId,
            'before_data' => json_encode([
                'login_id' => $before['login_id'],
                'account_status' => $before['account_status'],
            ], JSON_THROW_ON_ERROR),
            'after_data' => json_encode([
                'login_id' => $loginId,
                'account_status' => $status,
            ], JSON_THROW_ON_ERROR),
            'ip' => $ip,
        ]);
        $pdo->commit();
        Response::json(['success' => true, 'message' => 'Associate account updated.']);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception->getCode() === '23000') {
            Response::json(['success' => false, 'message' => 'That Login ID is already in use.'], 409);
        }
        error_log('Marketing Associate account update failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'The associate account could not be updated.'], 500);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Marketing Associate account update failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'The associate account could not be updated.'], 500);
    }
}

if ($action === 'reset_password' || $action === 'complete_reset_request') {
    $associateId = filter_var($_POST['associate_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $requestId = $action === 'complete_reset_request'
        ? filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : null;
    $password = (string) ($_POST['password'] ?? '');
    if ($associateId === false || ($action === 'complete_reset_request' && $requestId === false)
        || !MarketingAssociateAccountService::validPassword($password)
    ) {
        Response::json(['success' => false, 'message' => 'Choose a valid associate and a password with at least 8 characters, one letter, and one number.'], 422);
    }

    $pdo->beginTransaction();
    try {
        if ($requestId !== null) {
            $request = $pdo->prepare(
                'SELECT id, associate_id, request_status FROM marketing_associate_password_reset_requests
                 WHERE id = :id FOR UPDATE'
            );
            $request->execute(['id' => $requestId]);
            $resetRequest = $request->fetch();
            if ($resetRequest === false || (int) $resetRequest['associate_id'] !== (int) $associateId
                || $resetRequest['request_status'] !== 'approved'
            ) {
                $pdo->rollBack();
                Response::json(['success' => false, 'message' => 'Only an approved password reset request can be completed.'], 409);
            }
        }
        $account = $pdo->prepare('SELECT user_id FROM marketing_associates WHERE id = :id FOR UPDATE');
        $account->execute(['id' => $associateId]);
        $userId = $account->fetchColumn();
        if ($userId === false) {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Associate account not found.'], 404);
        }
        $savePassword($pdo, (int) $userId, (int) $associateId, $adminId, $password, $requestId, $ip);
        if ($requestId !== null) {
            $pdo->prepare(
                "UPDATE marketing_associate_password_reset_requests
                 SET request_status = 'completed', completed_at = UTC_TIMESTAMP()
                 WHERE id = :id"
            )->execute(['id' => $requestId]);
        }
        $pdo->commit();
        Response::json(['success' => true, 'message' => 'Temporary password applied. It is not stored for later retrieval; the associate must change it at next login.']);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Marketing Associate password reset failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'Password reset could not be completed.'], 500);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Marketing Associate password reset failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'Password reset could not be completed.'], 500);
    }
}

if ($action === 'review_reset_request') {
    $requestId = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $decision = trim((string) ($_POST['decision'] ?? ''));
    if ($requestId === false || !in_array($decision, ['approve', 'reject'], true)) {
        Response::json(['success' => false, 'message' => 'Choose a valid password reset request and action.'], 422);
    }

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            'SELECT id, associate_id, request_status FROM marketing_associate_password_reset_requests
             WHERE id = :id FOR UPDATE'
        );
        $statement->execute(['id' => $requestId]);
        $request = $statement->fetch();
        if ($request === false || $request['request_status'] !== 'pending') {
            $pdo->rollBack();
            Response::json(['success' => false, 'message' => 'Only pending password reset requests can be reviewed.'], 409);
        }
        $newStatus = $decision === 'approve' ? 'approved' : 'rejected';
        $pdo->prepare(
            'UPDATE marketing_associate_password_reset_requests
             SET request_status = :status, reviewed_by = :admin_id, reviewed_at = UTC_TIMESTAMP()
             WHERE id = :id'
        )->execute(['status' => $newStatus, 'admin_id' => $adminId, 'id' => $requestId]);
        $pdo->prepare(
            "INSERT INTO audit_logs (actor_user_id, action, entity_type, entity_id, after_data, ip_address)
             VALUES (:actor, :action, 'marketing_associate_password_reset_request', :entity_id, :after_data, :ip)"
        )->execute([
            'actor' => $adminId,
            'action' => 'marketing_associate_password_reset_request_' . $newStatus,
            'entity_id' => (int) $requestId,
            'after_data' => json_encode(['status' => $newStatus, 'associate_id' => (int) $request['associate_id']], JSON_THROW_ON_ERROR),
            'ip' => $ip,
        ]);
        $pdo->commit();
        Response::json(['success' => true, 'message' => 'Password reset request ' . $newStatus . '.']);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Marketing Associate reset request review failed: ' . $exception->getMessage());
        Response::json(['success' => false, 'message' => 'The reset request could not be reviewed.'], 500);
    }
}

Response::json(['success' => false, 'message' => 'Invalid account management action.'], 422);
