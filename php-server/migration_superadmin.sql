-- Migration to add Super Admin role and Organization verification
-- Run this in your MySQL database

-- 1. Add verified column to organizations (Standard MySQL does not support IF NOT EXISTS in ALTER TABLE)
-- If this fails because the column exists, it's fine.
ALTER TABLE organizations ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0;

-- 2. Ensure Super Admin role is recognized (handled by application logic requireSuperAdmin)

-- 3. Query to promote a user to Super Admin (replace 'admin_user')
-- UPDATE user_roles SET role = 'ROLE_SUPER_ADMIN' WHERE user_id = (SELECT id FROM users WHERE username = 'admin_user');
-- OR even better, INSERT if not exists:
-- INSERT INTO user_roles (user_id, role) SELECT id, 'ROLE_SUPER_ADMIN' FROM users WHERE username = 'admin_user' 
-- ON DUPLICATE KEY UPDATE role = 'ROLE_SUPER_ADMIN';
