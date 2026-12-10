USE `orbit_db`;

ALTER TABLE `users`
ADD COLUMN IF NOT EXISTS `timezone` VARCHAR(50) DEFAULT 'UTC' AFTER `dark_mode`;

ALTER TABLE `tasks`
ADD COLUMN IF NOT EXISTS `due_time` TIME NULL AFTER `due_date`,
ADD COLUMN IF NOT EXISTS `reminder_time` DATETIME NULL AFTER `due_time`,
ADD COLUMN IF NOT EXISTS `reminder_sent` TINYINT(1) DEFAULT 0 AFTER `reminder_time`,
ADD COLUMN IF NOT EXISTS `snoozed_until` DATETIME NULL AFTER `reminder_sent`;

CREATE INDEX IF NOT EXISTS `idx_tasks_reminder` ON `tasks` (`user_id`, `is_completed`, `reminder_sent`, `reminder_time`);

