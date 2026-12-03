-- Migration 004: payment proof upload and organizer review (US-15, US-09)
-- Run once, after 001, 002 and 003.
-- status: unpaid = no proof yet | submitted = proof uploaded, waiting for organizer
--         paid = confirmed | rejected = proof rejected (student may re-upload) | failed = cancelled/expired

ALTER TABLE `payments`
  MODIFY `status` ENUM('unpaid','submitted','paid','rejected','failed') NOT NULL DEFAULT 'unpaid',
  ADD COLUMN `proof_path` VARCHAR(255) NULL DEFAULT NULL AFTER `ticket_id`,
  ADD COLUMN `proof_uploaded_at` DATETIME NULL DEFAULT NULL AFTER `proof_path`,
  ADD COLUMN `reject_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `proof_uploaded_at`;
