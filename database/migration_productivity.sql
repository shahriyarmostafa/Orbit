-- Migration: Add pin/star and recurring task columns
USE `orbit_db`;

ALTER TABLE `tasks`
    ADD COLUMN `is_pinned` TINYINT(1) DEFAULT 0 AFTER `priority`,
    ADD COLUMN `recurrence` ENUM('none', 'daily', 'weekly', 'monthly') DEFAULT 'none' AFTER `is_pinned`;
