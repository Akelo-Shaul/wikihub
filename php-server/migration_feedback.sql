-- ─────────────────────────────────────────────────────────────
-- Feedback table migration
-- Run once against the application database.
-- ─────────────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS feedback (
    id         BIGINT       NOT NULL AUTO_INCREMENT,
    user_id    BIGINT       NOT NULL,
    category   VARCHAR(50)  NOT NULL DEFAULT 'general' COMMENT 'bug_report | feature_request | general',
    message    TEXT         NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_feedback_user_id (user_id),
    KEY idx_feedback_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
