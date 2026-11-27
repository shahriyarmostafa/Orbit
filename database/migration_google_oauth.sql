-- Migration: Add Google OAuth support to users table
-- Database: orbit_db

USE `orbit_db`;

-- Add google_id column if it doesn't already exist
ALTER TABLE `users` 
    ADD COLUMN `google_id` VARCHAR(100) NULL UNIQUE AFTER `email`,
    MODIFY COLUMN `password_hash` VARCHAR(255) NULL;
