-- Add associate vehicle selection, admin remarks, and rejection workflow
-- to the existing site_visits table without changing existing visit records.
ALTER TABLE site_visits
  MODIFY COLUMN status ENUM('requested','confirmed','rejected','completed','cancelled','no_show')
    NOT NULL DEFAULT 'requested',
  ADD COLUMN vehicle_type ENUM('own','company') NULL AFTER plot_id,
  ADD COLUMN admin_remarks VARCHAR(1000) NULL AFTER notes,
  ADD KEY idx_site_visits_project_date_status (project_id, preferred_start, status);
