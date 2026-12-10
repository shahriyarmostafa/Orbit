USE `orbit_db`;

ALTER TABLE `users`
    ADD COLUMN `google_id` VARCHAR(100) NULL UNIQUE AFTER `email`,
    MODIFY COLUMN `password_hash` VARCHAR(255) NULL;
