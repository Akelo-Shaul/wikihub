-- WikiHub Drive Integration Migration
-- Updates users, categories, links, and organizations tables

-- Users table: Google Auth & Refresh Token
ALTER TABLE users
  ADD COLUMN google_id             VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN google_refresh_token  TEXT         NULL DEFAULT NULL,
  ADD COLUMN drive_connected_email VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE users ADD UNIQUE INDEX idx_google_id (google_id);

-- Categories: Description & Drive Mapping
ALTER TABLE categories
  ADD COLUMN description     TEXT         NULL DEFAULT NULL,
  ADD COLUMN drive_folder_id VARCHAR(255) NULL DEFAULT NULL;

-- Links: Description & Drive Mapping
ALTER TABLE links
  ADD COLUMN description   TEXT         NULL DEFAULT NULL,
  ADD COLUMN drive_item_id VARCHAR(255) NULL DEFAULT NULL;

-- Organizations: Root Drive Mapping
ALTER TABLE organizations
  ADD COLUMN drive_folder_id    VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN drive_folder_url   VARCHAR(512) NULL DEFAULT NULL,
  ADD COLUMN apps_script_url    VARCHAR(512) NULL DEFAULT NULL,
  ADD COLUMN apps_script_secret VARCHAR(255) NULL DEFAULT NULL;
