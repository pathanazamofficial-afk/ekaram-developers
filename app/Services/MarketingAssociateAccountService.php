<?php
declare(strict_types=1);

final class MarketingAssociateAccountService
{
    public const ACCOUNT_STATUSES = ['active', 'inactive', 'pending', 'rejected', 'blocked'];

    public static function normalizeFilters(array $input): array
    {
        $search = trim((string) ($input['search'] ?? ''));
        if (mb_strlen($search) > 100) {
            $search = mb_substr($search, 0, 100);
        }

        $designation = trim((string) ($input['designation'] ?? ''));
        if (!array_key_exists($designation, MarketingAssociateHierarchy::DESIGNATIONS)) {
            $designation = '';
        }

        $status = trim((string) ($input['status'] ?? ''));
        if (!in_array($status, self::ACCOUNT_STATUSES, true)) {
            $status = '';
        }

        return ['search' => $search, 'designation' => $designation, 'status' => $status];
    }

    public static function fetch(PDO $pdo, array $filters): array
    {
        $conditions = [];
        $parameters = [];
        if ($filters['search'] !== '') {
            $conditions[] = '(u.full_name LIKE :search_name OR ma.employee_id LIKE :search_employee
                              OR ma.login_id LIKE :search_login OR u.phone LIKE :search_phone
                              OR u.email LIKE :search_email)';
            $searchValue = '%' . $filters['search'] . '%';
            $parameters = [
                'search_name' => $searchValue,
                'search_employee' => $searchValue,
                'search_login' => $searchValue,
                'search_phone' => $searchValue,
                'search_email' => $searchValue,
            ];
        }
        if ($filters['designation'] !== '') {
            $conditions[] = 'ma.designation_code = :designation';
            $parameters['designation'] = $filters['designation'];
        }
        if ($filters['status'] !== '') {
            switch ($filters['status']) {
                case 'active':
                    $conditions[] = "u.account_status = 'active' AND ma.approval_status = 'approved'";
                    break;
                case 'inactive':
                    $conditions[] = "u.account_status = 'inactive' AND ma.approval_status = 'approved'";
                    break;
                case 'pending':
                case 'rejected':
                    $conditions[] = 'ma.approval_status = :approval_status';
                    $parameters['approval_status'] = $filters['status'];
                    break;
                case 'blocked':
                    $conditions[] = "(u.account_status = 'blocked' OR ma.approval_status = 'blocked')";
                    break;
            }
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $statement = $pdo->prepare(
            "SELECT ma.id AS associate_id, ma.user_id, ma.employee_id, ma.login_id,
                    ma.must_change_password, ma.joined_at, ma.last_password_reset_at,
                    ma.approval_status, ma.designation_code, ma.created_at AS account_created_at,
                    u.full_name, u.phone, u.email, u.account_status, u.last_login_at,
                    profile.reporting_manager_id, manager.full_name AS manager_name,
                    resetter.full_name AS password_reset_by_name
             FROM marketing_associates ma
             JOIN users u ON u.id = ma.user_id
             LEFT JOIN marketing_associate_profiles profile ON profile.user_id = u.id
             LEFT JOIN users manager ON manager.id = profile.reporting_manager_id
             LEFT JOIN users resetter ON resetter.id = ma.last_password_reset_by
             $where
             ORDER BY ma.created_at DESC, ma.id DESC"
        );
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public static function validPassword(string $password): bool
    {
        return strlen($password) >= 8
            && strlen($password) <= 200
            && preg_match('/[A-Za-z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1;
    }

    public static function normalizeIndianMobileIdentity(string $identity): ?array
    {
        $digits = preg_replace('/\D+/', '', trim($identity));
        if (!is_string($digits)) {
            return null;
        }

        if (strlen($digits) === 14 && str_starts_with($digits, '0091')) {
            $digits = substr($digits, 4);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (!preg_match('/^[6-9][0-9]{9}$/', $digits)) {
            return null;
        }

        return [
            'e164' => '+91' . $digits,
            'national' => $digits,
        ];
    }

    public static function findByLoginIdentity(PDO $pdo, string $identity): ?array
    {
        $mobile = self::normalizeIndianMobileIdentity($identity);
        $statement = $pdo->prepare(
            "SELECT u.id, u.password_hash, u.account_status, u.full_name, u.session_version,
                    ma.approval_status, ma.designation_code, ma.must_change_password,
                    r.code AS role_code
             FROM users u
             JOIN roles r ON r.id = u.role_id
             JOIN marketing_associates ma ON ma.user_id = u.id
             WHERE (LOWER(ma.login_id) = LOWER(:identity_login)
                    OR LOWER(u.email) = LOWER(:identity_email)
                    OR u.phone = :identity_phone_e164
                    OR u.phone = :identity_phone_national)
               AND r.code = 'marketing_associate'
             LIMIT 1"
        );
        $statement->execute([
            'identity_login' => $identity,
            'identity_email' => $identity,
            'identity_phone_e164' => $mobile['e164'] ?? null,
            'identity_phone_national' => $mobile['national'] ?? null,
        ]);
        $associate = $statement->fetch();

        return $associate === false ? null : $associate;
    }

    public static function conflictsWithAssociateIdentity(PDO $pdo, string $loginId, ?int $excludeUserId = null): bool
    {
        $mobile = self::normalizeIndianMobileIdentity($loginId);
        $phoneIdentity = $mobile['e164'] ?? $loginId;
        $exclude = $excludeUserId === null ? '' : ' AND u.id <> :exclude_user_id';
        $statement = $pdo->prepare(
            "SELECT COUNT(*)
             FROM marketing_associates ma
             JOIN users u ON u.id = ma.user_id
             WHERE (LOWER(ma.login_id) = LOWER(:login_id)
                    OR LOWER(u.email) = LOWER(:email)
                    OR u.phone = :phone)
               $exclude"
        );
        $parameters = [
            'login_id' => $loginId,
            'email' => $loginId,
            'phone' => $phoneIdentity,
        ];
        if ($excludeUserId !== null) {
            $parameters['exclude_user_id'] = $excludeUserId;
        }
        $statement->execute($parameters);

        return (int) $statement->fetchColumn() > 0;
    }
}
