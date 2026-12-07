-- MySQL 8 G2 schema smoke fixture. Isolated CI database only.
INSERT INTO workspaces(id,name,status,base_currency,created_at,updated_at)
VALUES ('ws-g2-000000000000000000000000000001','G2 test','ACTIVE','INR',NOW(6),NOW(6));
INSERT INTO users(id,email_normalized,display_name,password_hash,status,created_at,updated_at)
VALUES ('usr-g2-000000000000000000000000000001','g2-owner@example.invalid','G2 owner','not-a-real-password-hash','ACTIVE',NOW(6),NOW(6));
INSERT INTO businesses(id,workspace_id,business_code,legal_name,timezone_name,status,created_at)
VALUES
('biz-g2-000000000000000000000000000001','ws-g2-000000000000000000000000000001','A','Business A','Asia/Kolkata','ACTIVE',NOW(6)),
('biz-g2-000000000000000000000000000002','ws-g2-000000000000000000000000000001','B','Business B','Asia/Kolkata','ACTIVE',NOW(6));
INSERT INTO branches(id,workspace_id,business_id,branch_code,name,status,created_at)
VALUES
('br-g2-000000000000000000000000000001','ws-g2-000000000000000000000000000001','biz-g2-000000000000000000000000000001','A1','A branch','ACTIVE',NOW(6)),
('br-g2-000000000000000000000000000002','ws-g2-000000000000000000000000000001','biz-g2-000000000000000000000000000002','B1','B branch','ACTIVE',NOW(6));
SELECT CASE WHEN COUNT(*) >= 65 THEN 'PASS' ELSE (SELECT 'FAIL') END AS schema_table_count_check
FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE';
SELECT CASE WHEN COUNT(*)=1 THEN 'PASS' ELSE 'FAIL' END AS composite_branch_fk_present
FROM information_schema.referential_constraints
WHERE constraint_schema=DATABASE() AND constraint_name='fk_documents_branch_business_pair';
SELECT CASE WHEN COUNT(*)=1 THEN 'PASS' ELSE 'FAIL' END AS movement_source_check_present
FROM information_schema.table_constraints
WHERE constraint_schema=DATABASE() AND table_name='inventory_movements'
AND constraint_name='chk_movement_exact_source' AND constraint_type='CHECK';
