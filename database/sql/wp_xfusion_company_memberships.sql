-- Company membership history: when a person joined and left each company.
--
-- Why: Gravity Forms entries carry no company. Company reports used to take "everyone in the company now,
-- and all their entries", so a person who moved from company A to B took their whole history to B.
-- With this table an entry counts for the company the person belonged to when they submitted it
-- (entries submitted from now on are also stamped with their company: entry meta `xfusion_company_id`).
-- Nothing is deleted when someone moves: the old company keeps their past entries, the new one starts fresh.
--
-- Safe to run more than once.

CREATE TABLE IF NOT EXISTS `wp_xfusion_company_memberships` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     BIGINT UNSIGNED NOT NULL,
    `company_id`  BIGINT UNSIGNED NOT NULL,
    `joined_at`   DATETIME        NOT NULL COMMENT 'UTC, like wp_gf_entry.date_created',
    `left_at`     DATETIME        NULL     COMMENT 'UTC; NULL = still a member',
    `created_at`  TIMESTAMP       NULL,
    `updated_at`  TIMESTAMP       NULL,
    PRIMARY KEY (`id`),
    KEY `xfusion_company_memberships_user` (`user_id`, `left_at`),
    KEY `xfusion_company_memberships_company` (`company_id`, `joined_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starting point: everyone in a company today is treated as a member "since always" (2000-01-01), so
-- every report shows exactly what it showed before this change. Moves are recorded from now on.
-- (Not the registration date: on the sandbox, accounts were re-created after their entries were made,
-- so a start at user_registered left all older entries outside every company.)
INSERT INTO `wp_xfusion_company_memberships` (`user_id`, `company_id`, `joined_at`, `left_at`, `created_at`, `updated_at`)
SELECT ce.`user_id`, ce.`company_id`, '2000-01-01 00:00:00', NULL, UTC_TIMESTAMP(), UTC_TIMESTAMP()
FROM `wp_company_employees` ce
WHERE NOT EXISTS (
    SELECT 1 FROM `wp_xfusion_company_memberships` m
    WHERE m.`user_id` = ce.`user_id` AND m.`company_id` = ce.`company_id` AND m.`left_at` IS NULL
);

-- Repair for a table filled by the first version of this file, which started each stay at the
-- registration date: move those starting points back to 2000-01-01. Those rows are recognised by a start
-- long before the row was written; a stay recorded when someone really joined starts when it was written,
-- so it is left alone.
UPDATE `wp_xfusion_company_memberships`
SET `joined_at` = '2000-01-01 00:00:00'
WHERE `joined_at` > '2000-01-01 00:00:00'
  AND `created_at` IS NOT NULL
  AND `joined_at` < `created_at` - INTERVAL 1 DAY;
