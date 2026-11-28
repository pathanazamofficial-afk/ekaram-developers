-- Add account identifiers, password-change enforcement, session invalidation,
-- and administrator-reviewed password reset requests.
-- Requires the Marketing Associate, wallet, commission/team, recruitment-invite,
-- unified Marketing Associate, and approval-audit migrations in their documented order.
-- Apply once after unified_marketing_associate_migration.sql and
-- marketing_associate_approval_audit_migration.sql. Back up the target database first.
-- Before applying, verify this query returns no rows; resolve any ID collisions:
-- SELECT assigned_id, COUNT(*) FROM (
--   SELECT COALESCE(NULLIF(ep.employee_code, ''),
--                   CONCAT('MA', LPAD(ma.id, 6, '0'))) AS assigned_id
--   FROM marketing_associates ma
--   LEFT JOIN employee_profiles ep ON ep.user_id = ma.user_id
-- ) AS identifiers
-- GROUP BY assigned_id HAVING COUNT(*) > 1;
SET NAMES utf8mb4;
SET time_zone = '+00:00';

ALTER TABLE users
  ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER last_login_at;

ALTER TABLE marketing_associates
  ADD COLUMN employee_id VARCHAR(40) NULL AFTER user_id,
  ADD COLUMN login_id VARCHAR(64) NULL AFTER employee_id,
  ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0 AFTER login_id,
  ADD COLUMN joined_at DATE NULL AFTER must_change_password,
  ADD COLUMN last_password_reset_at DATETIME NULL AFTER joined_at,
  ADD COLUMN last_password_reset_by BIGINT UNSIGNED NULL AFTER last_password_reset_at,
  ADD UNIQUE KEY uq_marketing_associates_employee_id (employee_id),
  ADD UNIQUE KEY uq_marketing_associates_login_id (login_id),
  ADD KEY idx_marketing_associates_password_reset_by (last_password_reset_by),
  ADD CONSTRAINT fk_marketing_associates_password_reset_by
    FOREIGN KEY (last_password_reset_by) REFERENCES users(id) ON DELETE SET NULL;

UPDATE marketing_associates ma
LEFT JOIN employee_profiles ep ON ep.user_id = ma.user_id
SET ma.employee_id = COALESCE(NULLIF(ma.employee_id, ''), NULLIF(ep.employee_code, ''),
                               CONCAT('MA', LPAD(ma.id, 6, '0'))),
    ma.login_id = COALESCE(NULLIF(ma.login_id, ''), CONCAT('MA', LPAD(ma.id, 6, '0'))),
    ma.joined_at = COALESCE(ma.joined_at, ep.joined_at)
WHERE ma.employee_id IS NULL OR ma.login_id IS NULL OR ma.joined_at IS NULL;

CREATE TABLE marketing_associate_password_reset_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  associate_id BIGINT UNSIGNED NOT NULL,
  request_status ENUM('pending','approved','rejected','completed') NOT NULL DEFAULT 'pending',
  pending_associate_id BIGINT UNSIGNED
    GENERATED ALWAYS AS (CASE WHEN request_status = 'pending' THEN associate_id ELSE NULL END) STORED,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  completed_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_marketing_associate_pending_reset (pending_associate_id),
  KEY idx_marketing_associate_reset_status_requested (request_status, requested_at),
  KEY idx_marketing_associate_reset_associate_requested (associate_id, requested_at),
  KEY idx_marketing_associate_reset_reviewer (reviewed_by),
  CONSTRAINT fk_marketing_associate_reset_associate
    FOREIGN KEY (associate_id) REFERENCES marketing_associates(id) ON DELETE RESTRICT,
  CONSTRAINT fk_marketing_associate_reset_reviewer
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
