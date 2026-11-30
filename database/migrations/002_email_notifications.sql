-- Run once on an existing installation after backing up the database.
-- Adds a nullable email address so existing users remain valid until updated by a Superuser.
ALTER TABLE users ADD COLUMN email VARCHAR(254) NULL AFTER username;
