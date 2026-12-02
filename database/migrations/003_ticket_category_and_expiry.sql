-- Migration 003: ticket category and 24-hour expiry (US-04, US-06)
-- Run once, after 001 and 002.
-- category_id: which category the order was bought in (NULL for old orders and events without categories).
-- expires_at : unpaid (pending) orders are cancelled automatically after this time and their quota is released.
--              NULL means "never expires" (used for the old seed orders).

ALTER TABLE `tickets`
  ADD COLUMN `category_id` INT(11) NULL DEFAULT NULL AFTER `event_id`,
  ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL AFTER `purchase_date`,
  ADD KEY `idx_tickets_category` (`category_id`),
  ADD KEY `idx_tickets_expiry` (`status`, `expires_at`),
  ADD CONSTRAINT `fk_tickets_category` FOREIGN KEY (`category_id`) REFERENCES `ticket_categories` (`id`) ON DELETE SET NULL;
