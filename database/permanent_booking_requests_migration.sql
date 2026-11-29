-- Preserve existing expiry timestamps and booking history. New booking requests
-- and bookings have no expiry; existing timestamps are retained as history.
ALTER TABLE bookings
  MODIFY reservation_expires_at DATETIME NULL,
  ADD COLUMN admin_remarks VARCHAR(2000) NULL;
