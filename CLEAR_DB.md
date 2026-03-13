SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS activity_log;
DROP TABLE IF EXISTS announcement_dismissals;
DROP TABLE IF EXISTS category_role_access;
DROP TABLE IF EXISTS category_user_access;
DROP TABLE IF EXISTS custom_roles;
DROP TABLE IF EXISTS feedback;
DROP TABLE IF EXISTS jwt_blacklist;
DROP TABLE IF EXISTS links;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS password_reset_tokens;
DROP TABLE IF EXISTS platform_announcements;
DROP TABLE IF EXISTS user_roles;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS organizations;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS platform_audit_log;
DROP TABLE IF EXISTS platform_admins;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS email_verifications;

SET FOREIGN_KEY_CHECKS = 1;
