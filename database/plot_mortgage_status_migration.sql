ALTER TABLE plots
  MODIFY status ENUM('available','reserved','booked','recent_agreement','sold','blocked','mortgage') NOT NULL DEFAULT 'available';
