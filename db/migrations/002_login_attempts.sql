-- 002: failed logins for the login limit  (#10, NFR3). Run once on a database created before
-- Version.2; db/schema.sql already has this table.
--     USE community_issues;
--     SOURCE db/migrations/002_login_attempts.sql;
-- Back out (docs/maintenance-plan.md, section 5): DROP TABLE login_attempts;
CREATE TABLE login_attempts (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(190) NOT NULL,             -- trimmed and in lower case, as typed
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_attempts_email (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
