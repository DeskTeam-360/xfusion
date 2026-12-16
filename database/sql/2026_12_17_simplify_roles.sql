-- Role simplification: Super Admin / Company Admin (= company owner) / Staff Company.
-- SANDBOX. Run it AFTER pulling the Laravel code and the plugin (the old code reads the course
-- package from user_role and would break on the new labels).
-- Run the steps one at a time in phpMyAdmin.

-- 0. LOOK FIRST (read-only): who is labelled Super Admin today, and who is a WordPress
--    administrator already. Nobody becomes an administrator from the label alone; only step 4
--    grants it, and only to 193 and 198.
SELECT u.ID, u.display_name, u.user_email, r.meta_value AS user_role, c.meta_value AS wp_capabilities
FROM wp_users u
LEFT JOIN wp_usermeta r ON r.user_id = u.ID AND r.meta_key = 'user_role'
LEFT JOIN wp_usermeta c ON c.user_id = u.ID AND c.meta_key = 'wp_capabilities'
WHERE r.meta_value = 'Super Admin' OR c.meta_value LIKE '%"administrator"%' OR u.ID IN (193, 198);

-- 1. BACKUP
CREATE TABLE wp_usermeta_roles_backup_20261217 AS
SELECT * FROM wp_usermeta
WHERE meta_key IN ('user_role', 'course_package', 'wp_capabilities', 'wp_user_level');

-- 2. Keep each person's course package. Read from the backup of step 1, so this is still correct
--    if step 5 has already overwritten user_role. COLLATE: the two tables use different collations.
INSERT INTO wp_usermeta (user_id, meta_key, meta_value)
SELECT r.user_id, 'course_package', r.meta_value
FROM wp_usermeta_roles_backup_20261217 r
JOIN wp_user_roles p
  ON CONVERT(p.title USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(r.meta_value USING utf8mb4) COLLATE utf8mb4_unicode_ci
WHERE r.meta_key = 'user_role'
  AND NOT EXISTS (SELECT 1 FROM wp_usermeta x WHERE x.user_id = r.user_id AND x.meta_key = 'course_package');

-- 3. masif (193) and dhea (198) must not own a company. Expected result: no rows.
SELECT id, title, user_id FROM wp_companies WHERE user_id IN (193, 198);

-- 4. masif and dhea become Super Admin (WordPress administrator).
UPDATE wp_usermeta SET meta_value = 'a:1:{s:13:"administrator";b:1;}'
WHERE meta_key = 'wp_capabilities' AND user_id IN (193, 198);
UPDATE wp_usermeta SET meta_value = '10'
WHERE meta_key = 'wp_user_level' AND user_id IN (193, 198);

-- 5. Set the label of everyone: administrator = Super Admin, company owner = Company Admin, rest = Staff.
UPDATE wp_usermeta r
LEFT JOIN wp_usermeta c ON c.user_id = r.user_id AND c.meta_key = 'wp_capabilities'
SET r.meta_value = CASE
  WHEN c.meta_value LIKE '%"administrator"%' THEN 'Super Admin'
  WHEN EXISTS (SELECT 1 FROM wp_companies co WHERE co.user_id = r.user_id) THEN 'Company Admin'
  ELSE 'Staff Company'
END
WHERE r.meta_key = 'user_role';

-- 6. CHECK (read-only). Expect Company Admin = 89, 90, 166, 182, 205.
SELECT r.meta_value AS role, COUNT(*) AS jumlah, GROUP_CONCAT(r.user_id ORDER BY r.user_id) AS user_ids
FROM wp_usermeta r WHERE r.meta_key = 'user_role' GROUP BY r.meta_value;

-- ROLLBACK (only if you want to undo everything above):
-- DELETE FROM wp_usermeta WHERE meta_key IN ('user_role', 'course_package', 'wp_capabilities', 'wp_user_level');
-- INSERT INTO wp_usermeta SELECT * FROM wp_usermeta_roles_backup_20261217;
-- Note: the rollback also undoes role changes and drops accounts' role rows created after the backup.
