-- Diagnostic: trace exactly which ARP feeds "ARP Objectives" and
-- "Organizational KPIs" for a given QBR, mirroring
-- QbrEvidenceService::arpForQbr() / qbrObjectivesProgress() / arpOrganizationalKpis().
--
-- Replace 123 below with the actual qbr_id you're testing, in ALL queries.

-- 1. This QBR's company group + year.
SELECT id AS qbr_id, company_group_id, quarter, year
FROM wp_fusion_qbrs
WHERE id = 123;

-- 2. That group's company_id (this is the company_id arpForQbr() uses).
SELECT cg.id AS company_group_id, cg.company_id, c.title AS company_title
FROM wp_company_groups cg
LEFT JOIN wp_companies c ON c.id = cg.company_id
WHERE cg.id = (SELECT company_group_id FROM wp_fusion_qbrs WHERE id = 123);

-- 3. Every ARP that company has, newest first — the one arpForQbr() picks
--    is the first ACTIVE row here; if there are none, it's the first row
--    overall (regardless of status).
SELECT id AS arp_id, year, status, created_at
FROM wp_fusion_arps
WHERE company_id = (
    SELECT cg.company_id FROM wp_company_groups cg
    WHERE cg.id = (SELECT company_group_id FROM wp_fusion_qbrs WHERE id = 123)
)
ORDER BY (status = 'active') DESC, year DESC, id DESC;

-- 4. Strategic Priorities (ARP Step 4) for the ARP that #3's TOP ROW
--    points to — replace 456 with that arp_id. title/status feed "ARP
--    Objectives"; org_kpi feeds "Organizational KPIs" (empty/NULL here
--    means that field was never filled in on that specific ARP's Step 4).
SELECT id, title, status, org_kpi
FROM wp_fusion_arp_strategic_priorities
WHERE arp_id = 456;
