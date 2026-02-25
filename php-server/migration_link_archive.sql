-- Link Archive Migration
-- Run this in your MySQL database to add link archiving support

ALTER TABLE links
  ADD COLUMN is_archived TINYINT(1) NOT NULL DEFAULT 0;

CREATE INDEX idx_links_archived ON links (is_archived);
