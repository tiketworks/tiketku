-- Migration 005: Sprint 3 final features (US-16 event approval, US-12 QR check-in)
-- Run once, after 001-004.
-- approval_status: pending = waiting for admin | approved = visible in the catalog | rejected = declined
-- Existing events (Sprint 1-2) stay 'approved' through the column default, so nothing disappears.
-- The application itself sets 'pending' for every event created by an organizer.

ALTER TABLE `events`
  ADD COLUMN `approval_status` ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved' AFTER `organizer_id`,
  ADD COLUMN `approval_note` VARCHAR(255) NULL DEFAULT NULL AFTER `approval_status`,
  ADD COLUMN `decided_at` DATETIME NULL DEFAULT NULL AFTER `approval_note`,
  ADD KEY `idx_events_approval` (`approval_status`);

-- A ticket is marked used the first time it is scanned at the entrance.
ALTER TABLE `tickets`
  ADD COLUMN `checked_in_at` DATETIME NULL DEFAULT NULL;
