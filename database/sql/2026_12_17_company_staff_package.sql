-- Merge the four staff course packages (3, 4, 5, 6) into one: id 8 "Company Staff".
-- SANDBOX. Run after 2026_12_17_simplify_roles.sql, one step at a time in phpMyAdmin.
-- Packages 3-6 are kept. user_access of existing users is not touched; they get the accesses
-- of the new package the next time their user form is saved.

-- 1. BACKUP
CREATE TABLE wp_usermeta_package_backup_20261217 AS
SELECT * FROM wp_usermeta WHERE meta_key = 'course_package';

-- 2. Create package 8: accesses = union of packages 3-6, tag_starter = the one all four share.
INSERT INTO wp_user_roles (id, title, accesses, tag_starter)
SELECT 8, 'Company Staff',
  (SELECT JSON_ARRAYAGG(d.v)
   FROM (SELECT DISTINCT jt.v
         FROM wp_user_roles p,
              JSON_TABLE(p.accesses, '$[*]' COLUMNS (v VARCHAR(191) PATH '$')) jt
         WHERE p.id IN (3, 4, 5, 6)) d),
  s.tag_starter
FROM wp_user_roles s
WHERE s.id = 3;

-- 3. LOOK before moving anyone: accesses of row 8 must be a filled list, not NULL.
SELECT id, title, accesses, tag_starter FROM wp_user_roles WHERE id = 8;

-- 4. Move the users of packages 3-6 to Company Staff (expected: 27 rows).
UPDATE wp_usermeta SET meta_value = 'Company Staff'
WHERE meta_key = 'course_package'
  AND meta_value IN (
    'Company Individual Contributor Hybrid',
    'Company Individual Contributor Software Only',
    'Company Manager / Leader Hybrid',
    'Company Manager / Leader Software Only');

-- 5. CHECK
SELECT meta_value AS paket, COUNT(*) AS jumlah FROM wp_usermeta WHERE meta_key = 'course_package' GROUP BY meta_value;

-- ROLLBACK:
-- UPDATE wp_usermeta m JOIN wp_usermeta_package_backup_20261217 b ON b.umeta_id = m.umeta_id SET m.meta_value = b.meta_value;
-- DELETE FROM wp_user_roles WHERE id = 8;
