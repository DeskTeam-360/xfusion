-- Diagnostic: why canEdit is false for a user who IS a leader.
-- Mirrors QbrController::leadableGroupIds() / assertEdit() exactly.
-- Replace USER_ID and QBR_ID below.

-- 1. This QBR's company_group_id.
SELECT id AS qbr_id, company_group_id, status
FROM wp_fusion_qbrs
WHERE id = QBR_ID;

-- 2. Every group this user is a "leader" of (this is exactly what
--    leadableGroupIds() computes) — the group from #1 must appear here.
SELECT cgd.id, cgd.company_group_id, cgd.user_id, cgd.status
FROM wp_company_group_details cgd
WHERE cgd.user_id = USER_ID
  AND cgd.status = 'leader';

-- 3. Does that group row actually still have a matching wp_company_groups
--    record? leadableGroupIds() uses whereHas('companyGroup') — if the
--    group was deleted/orphaned, this row gets silently excluded even
--    though the CompanyGroupDetail row itself says "leader".
SELECT cgd.company_group_id, cg.id AS group_exists, cg.company_id, cg.title
FROM wp_company_group_details cgd
LEFT JOIN wp_company_groups cg ON cg.id = cgd.company_group_id
WHERE cgd.user_id = USER_ID
  AND cgd.status = 'leader';
