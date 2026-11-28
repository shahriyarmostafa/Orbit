-- Migration: Add subtasks table for task checklists
-- Database: orbit_db

USE `orbit_db`;

CREATE TABLE IF NOT EXISTS `subtasks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `task_id` INT UNSIGNED NOT NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(255) NOT NULL,
    `is_completed` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_subtasks_task` FOREIGN KEY (`task_id`)
        REFERENCES `tasks`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_subtasks_user` FOREIGN KEY (`user_id`)
        REFERENCES `users`(`id`) ON DELETE CASCADE,
    INDEX `idx_subtasks_task` (`task_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
