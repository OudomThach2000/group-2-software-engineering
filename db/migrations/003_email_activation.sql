-- 003: email activation for new accounts  (#8, NFR3). Run once on a database created before
-- Version.2; db/schema.sql already has these columns. Existing accounts stay active.
--     USE community_issues;
--     SOURCE db/migrations/003_email_activation.sql;
-- Back out (docs/maintenance-plan.md, section 5); accounts that were never activated then log
-- in as in Version 1:
--     ALTER TABLE users DROP COLUMN activation_expires, DROP COLUMN activation_token_hash,
--                       DROP COLUMN active;
ALTER TABLE users
  ADD COLUMN active                TINYINT(1) NOT NULL DEFAULT 1 AFTER role,
  ADD COLUMN activation_token_hash CHAR(64)   NULL UNIQUE      AFTER active,
  ADD COLUMN activation_expires    DATETIME   NULL             AFTER activation_token_hash;
