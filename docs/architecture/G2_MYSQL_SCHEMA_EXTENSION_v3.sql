-- ProfitLens G2 schema extension v3
-- Adds the remaining operational, lifecycle, privacy and commercial entities.
-- Target MySQL 8.0.16+ / InnoDB. Draft until CI MySQL execution and owner/legal approvals pass.

CREATE TABLE customers (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  customer_code VARCHAR(64) NULL, display_name VARCHAR(200) NOT NULL,
  email_normalized VARCHAR(254) NULL, phone_e164 VARCHAR(24) NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'ACTIVE', created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_customer_ws_id(workspace_id,id),
  UNIQUE KEY uq_customer_code(workspace_id,business_id,customer_code),
  CONSTRAINT fk_customer_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT chk_customer_status CHECK(status IN ('ACTIVE','ARCHIVED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_aliases (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, customer_id CHAR(36) NOT NULL,
  source_key VARCHAR(80) NOT NULL, normalized_alias VARCHAR(200) NOT NULL,
  created_at DATETIME(6) NOT NULL, PRIMARY KEY(id),
  UNIQUE KEY uq_customer_alias_ws_id(workspace_id,id),
  UNIQUE KEY uq_customer_alias_source(workspace_id,source_key,normalized_alias),
  CONSTRAINT fk_customer_alias_customer FOREIGN KEY(workspace_id,customer_id) REFERENCES customers(workspace_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE expense_categories (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  category_code VARCHAR(48) NOT NULL, display_name VARCHAR(120) NOT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE, PRIMARY KEY(id),
  UNIQUE KEY uq_expense_category_ws_id(workspace_id,id),
  UNIQUE KEY uq_expense_category_code(workspace_id,business_id,category_code),
  CONSTRAINT fk_expense_category_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE expenses (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NULL, category_id CHAR(36) NOT NULL, document_id CHAR(36) NULL,
  expense_date DATE NOT NULL, description VARCHAR(240) NOT NULL,
  amount_minor BIGINT NOT NULL, tax_minor BIGINT NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL, payment_state VARCHAR(20) NOT NULL DEFAULT 'UNPAID',
  state VARCHAR(20) NOT NULL DEFAULT 'DRAFT', created_by CHAR(36) NOT NULL,
  posted_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_expense_ws_id(workspace_id,id),
  KEY ix_expense_period(workspace_id,business_id,expense_date,state),
  CONSTRAINT fk_expense_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_expense_branch FOREIGN KEY(workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id),
  CONSTRAINT fk_expense_category FOREIGN KEY(workspace_id,category_id) REFERENCES expense_categories(workspace_id,id),
  CONSTRAINT fk_expense_document FOREIGN KEY(workspace_id,document_id) REFERENCES documents(workspace_id,id),
  CONSTRAINT fk_expense_creator FOREIGN KEY(created_by) REFERENCES users(id),
  CONSTRAINT chk_expense_amount CHECK(amount_minor >= 0 AND tax_minor >= 0),
  CONSTRAINT chk_expense_state CHECK(state IN ('DRAFT','APPROVED','POSTED','VOIDED')),
  CONSTRAINT chk_expense_payment CHECK(payment_state IN ('UNPAID','PARTIAL','PAID','UNKNOWN')),
  CONSTRAINT chk_expense_currency CHECK(currency REGEXP '^[A-Z]{3}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE supplier_returns (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL, supplier_id CHAR(36) NOT NULL,
  source_receipt_id CHAR(36) NULL, state VARCHAR(20) NOT NULL,
  reason VARCHAR(240) NOT NULL, created_by CHAR(36) NOT NULL,
  posted_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_supplier_return_ws_id(workspace_id,id),
  CONSTRAINT fk_supplier_return_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_supplier_return_branch FOREIGN KEY(workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id),
  CONSTRAINT fk_supplier_return_supplier FOREIGN KEY(workspace_id,supplier_id) REFERENCES suppliers(workspace_id,id),
  CONSTRAINT fk_supplier_return_receipt FOREIGN KEY(workspace_id,source_receipt_id) REFERENCES goods_receipts(workspace_id,id),
  CONSTRAINT fk_supplier_return_creator FOREIGN KEY(created_by) REFERENCES users(id),
  CONSTRAINT chk_supplier_return_state CHECK(state IN ('DRAFT','APPROVED','POSTED','CANCELLED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE supplier_return_lines (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, supplier_return_id CHAR(36) NOT NULL,
  source_receipt_line_id CHAR(36) NULL, product_id CHAR(36) NOT NULL,
  quantity DECIMAL(20,6) NOT NULL, unit_id CHAR(36) NOT NULL,
  unit_cost_minor BIGINT NULL, total_cost_minor BIGINT NULL, currency CHAR(3) NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_supplier_return_line_ws_id(workspace_id,id),
  CONSTRAINT fk_supplier_return_line_parent FOREIGN KEY(workspace_id,supplier_return_id) REFERENCES supplier_returns(workspace_id,id),
  CONSTRAINT fk_supplier_return_line_receipt FOREIGN KEY(workspace_id,source_receipt_line_id) REFERENCES goods_receipt_lines(workspace_id,id),
  CONSTRAINT fk_supplier_return_line_product FOREIGN KEY(workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_supplier_return_line_unit FOREIGN KEY(workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_supplier_return_qty CHECK(quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE subscriptions (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, plan_key VARCHAR(40) NOT NULL,
  status VARCHAR(20) NOT NULL, provider_key VARCHAR(40) NULL, provider_subscription_ref VARCHAR(160) NULL,
  starts_at DATETIME(6) NOT NULL, current_period_start DATETIME(6) NOT NULL,
  current_period_end DATETIME(6) NOT NULL, cancel_at_period_end BOOLEAN NOT NULL DEFAULT FALSE,
  ended_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_subscription_ws_id(workspace_id,id),
  KEY ix_subscription_status(workspace_id,status,current_period_end),
  CONSTRAINT fk_subscription_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT chk_subscription_status CHECK(status IN ('TRIALING','ACTIVE','PAST_DUE','PAUSED','CANCELLED','EXPIRED')),
  CONSTRAINT chk_subscription_period CHECK(current_period_end > current_period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE subscription_items (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, subscription_id CHAR(36) NOT NULL,
  feature_key VARCHAR(80) NOT NULL, quantity_limit BIGINT UNSIGNED NULL,
  active_from DATETIME(6) NOT NULL, active_until DATETIME(6) NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_subscription_item_ws_id(workspace_id,id),
  UNIQUE KEY uq_subscription_feature(workspace_id,subscription_id,feature_key),
  CONSTRAINT fk_subscription_item_parent FOREIGN KEY(workspace_id,subscription_id) REFERENCES subscriptions(workspace_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE entitlements (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, feature_key VARCHAR(80) NOT NULL,
  source_type VARCHAR(20) NOT NULL, source_id CHAR(36) NOT NULL,
  enabled BOOLEAN NOT NULL, quota_limit BIGINT UNSIGNED NULL,
  valid_from DATETIME(6) NOT NULL, valid_until DATETIME(6) NULL,
  policy_version VARCHAR(40) NOT NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_entitlement_ws_id(workspace_id,id),
  KEY ix_entitlement_lookup(workspace_id,feature_key,valid_from,valid_until),
  CONSTRAINT fk_entitlement_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT chk_entitlement_source CHECK(source_type IN ('PLAN','ADDON','GRANT','TRIAL'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE usage_events (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, feature_key VARCHAR(80) NOT NULL,
  actor_user_id CHAR(36) NULL, idempotency_key VARCHAR(120) NOT NULL,
  quantity BIGINT UNSIGNED NOT NULL DEFAULT 1, occurred_at DATETIME(6) NOT NULL,
  metadata_safe JSON NULL, PRIMARY KEY(id),
  UNIQUE KEY uq_usage_ws_idem(workspace_id,idempotency_key),
  KEY ix_usage_period(workspace_id,feature_key,occurred_at),
  CONSTRAINT fk_usage_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_usage_actor FOREIGN KEY(actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_sessions (
  id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, workspace_id CHAR(36) NULL,
  session_hash BINARY(32) NOT NULL, client_type VARCHAR(12) NOT NULL,
  device_label VARCHAR(120) NULL, ip_prefix_hash BINARY(32) NULL,
  created_at DATETIME(6) NOT NULL, last_seen_at DATETIME(6) NOT NULL,
  expires_at DATETIME(6) NOT NULL, revoked_at DATETIME(6) NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_user_session_hash(session_hash),
  KEY ix_user_sessions_user(user_id,revoked_at,expires_at),
  CONSTRAINT fk_user_session_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_user_session_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT chk_user_session_client CHECK(client_type IN ('WEB','MOBILE','API'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE refresh_token_families (
  id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, session_id CHAR(36) NOT NULL,
  family_hash BINARY(32) NOT NULL, current_token_hash BINARY(32) NOT NULL,
  created_at DATETIME(6) NOT NULL, expires_at DATETIME(6) NOT NULL,
  last_used_at DATETIME(6) NULL, revoked_at DATETIME(6) NULL,
  reuse_detected_at DATETIME(6) NULL, PRIMARY KEY(id),
  UNIQUE KEY uq_refresh_family_hash(family_hash),
  CONSTRAINT fk_refresh_family_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_refresh_family_session FOREIGN KEY(session_id) REFERENCES user_sessions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE mfa_secrets (
  user_id CHAR(36) NOT NULL, secret_ciphertext VARBINARY(512) NOT NULL,
  encryption_key_version VARCHAR(40) NOT NULL, enabled_at DATETIME(6) NULL,
  last_challenge_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(user_id), CONSTRAINT fk_mfa_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE document_review_revisions (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, document_id CHAR(36) NOT NULL,
  revision_no INT UNSIGNED NOT NULL, source_extraction_run_id CHAR(36) NULL,
  version_hash BINARY(32) NOT NULL, corrections_json JSON NOT NULL,
  reason VARCHAR(240) NOT NULL, changed_by CHAR(36) NOT NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_review_revision_ws_id(workspace_id,id),
  UNIQUE KEY uq_review_revision_number(workspace_id,document_id,revision_no),
  CONSTRAINT fk_review_revision_document FOREIGN KEY(workspace_id,document_id) REFERENCES documents(workspace_id,id),
  CONSTRAINT fk_review_revision_extraction FOREIGN KEY(workspace_id,source_extraction_run_id) REFERENCES document_extraction_runs(workspace_id,id),
  CONSTRAINT fk_review_revision_actor FOREIGN KEY(changed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE document_extraction_fields (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, extraction_run_id CHAR(36) NOT NULL,
  field_key VARCHAR(100) NOT NULL, field_path VARCHAR(240) NOT NULL,
  proposed_value JSON NULL, confidence DECIMAL(6,5) NULL, source_page INT UNSIGNED NULL,
  source_bbox JSON NULL, validation_state VARCHAR(20) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_extraction_field_ws_id(workspace_id,id),
  UNIQUE KEY uq_extraction_field_path(workspace_id,extraction_run_id,field_path),
  CONSTRAINT fk_extraction_field_run FOREIGN KEY(workspace_id,extraction_run_id) REFERENCES document_extraction_runs(workspace_id,id),
  CONSTRAINT chk_extraction_confidence CHECK(confidence IS NULL OR (confidence >= 0 AND confidence <= 1)),
  CONSTRAINT chk_extraction_field_state CHECK(validation_state IN ('PROPOSED','VALID','REVIEW_REQUIRED','REJECTED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE credit_note_allocations (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, credit_note_id CHAR(36) NOT NULL,
  receivable_id CHAR(36) NULL, payable_id CHAR(36) NULL,
  amount_minor BIGINT NOT NULL, created_at DATETIME(6) NOT NULL, reversed_at DATETIME(6) NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_credit_note_allocation_ws_id(workspace_id,id),
  CONSTRAINT fk_credit_alloc_note FOREIGN KEY(workspace_id,credit_note_id) REFERENCES credit_notes(workspace_id,id),
  CONSTRAINT fk_credit_alloc_receivable FOREIGN KEY(workspace_id,receivable_id) REFERENCES receivables(workspace_id,id),
  CONSTRAINT fk_credit_alloc_payable FOREIGN KEY(workspace_id,payable_id) REFERENCES payables(workspace_id,id),
  CONSTRAINT chk_credit_alloc_target CHECK((receivable_id IS NOT NULL) + (payable_id IS NOT NULL) = 1),
  CONSTRAINT chk_credit_alloc_amount CHECK(amount_minor > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE chargebacks (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, payment_id CHAR(36) NOT NULL,
  provider_case_ref VARCHAR(160) NULL, amount_minor BIGINT NOT NULL, currency CHAR(3) NOT NULL,
  state VARCHAR(20) NOT NULL, reason_code VARCHAR(80) NULL,
  opened_at DATETIME(6) NOT NULL, resolved_at DATETIME(6) NULL,
  evidence_reference VARCHAR(512) NULL, PRIMARY KEY(id),
  UNIQUE KEY uq_chargeback_ws_id(workspace_id,id),
  CONSTRAINT fk_chargeback_payment FOREIGN KEY(workspace_id,payment_id) REFERENCES payments(workspace_id,id),
  CONSTRAINT chk_chargeback_amount CHECK(amount_minor > 0),
  CONSTRAINT chk_chargeback_state CHECK(state IN ('OPEN','EVIDENCE_REQUIRED','SUBMITTED','WON','LOST','CLOSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Inventory projection reconciliation metadata: immutable movements remain authoritative.
CREATE TABLE inventory_projection_state (
  workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL, branch_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL, last_movement_id CHAR(36) NULL,
  last_movement_created_at DATETIME(6) NULL, projection_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
  rebuilt_at DATETIME(6) NULL, reconciled_at DATETIME(6) NULL,
  reconciliation_difference DECIMAL(20,6) NULL, rebuild_status VARCHAR(20) NOT NULL DEFAULT 'CURRENT',
  PRIMARY KEY(workspace_id,business_id,branch_id,product_id),
  CONSTRAINT fk_projection_balance FOREIGN KEY(workspace_id,business_id,branch_id,product_id)
    REFERENCES inventory_balances(workspace_id,business_id,branch_id,product_id),
  CONSTRAINT chk_projection_status CHECK(rebuild_status IN ('CURRENT','REBUILDING','STALE','FAILED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inventory_in_transit (
  workspace_id CHAR(36) NOT NULL, transfer_line_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL, product_id CHAR(36) NOT NULL,
  quantity_sent DECIMAL(20,6) NOT NULL, quantity_received DECIMAL(20,6) NOT NULL DEFAULT 0,
  quantity_lost DECIMAL(20,6) NOT NULL DEFAULT 0, quantity_damaged DECIMAL(20,6) NOT NULL DEFAULT 0,
  carrying_value_minor BIGINT NULL, currency CHAR(3) NULL, state VARCHAR(20) NOT NULL,
  dispatched_at DATETIME(6) NOT NULL, closed_at DATETIME(6) NULL,
  PRIMARY KEY(workspace_id,transfer_line_id),
  CONSTRAINT fk_transit_line FOREIGN KEY(workspace_id,transfer_line_id) REFERENCES branch_transfer_lines(workspace_id,id),
  CONSTRAINT fk_transit_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_transit_product FOREIGN KEY(workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT chk_transit_quantities CHECK(quantity_sent > 0 AND quantity_received >= 0 AND quantity_lost >= 0 AND quantity_damaged >= 0 AND quantity_received + quantity_lost + quantity_damaged <= quantity_sent),
  CONSTRAINT chk_transit_state CHECK(state IN ('IN_TRANSIT','PARTIALLY_RECEIVED','CLOSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE branch_transfer_dispositions (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, transfer_line_id CHAR(36) NOT NULL,
  disposition VARCHAR(16) NOT NULL, quantity DECIMAL(20,6) NOT NULL,
  reason VARCHAR(240) NULL, approved_by CHAR(36) NULL, occurred_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_transfer_disposition_ws_id(workspace_id,id),
  CONSTRAINT fk_transfer_disposition_line FOREIGN KEY(workspace_id,transfer_line_id) REFERENCES branch_transfer_lines(workspace_id,id),
  CONSTRAINT fk_transfer_disposition_approver FOREIGN KEY(approved_by) REFERENCES users(id),
  CONSTRAINT chk_transfer_disposition CHECK(disposition IN ('RECEIVED','LOST','DAMAGED') AND quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Add source types omitted by the previous draft. Exactly one non-null source
-- (or a reversal link) is enforced by the movement check in the base extension.
ALTER TABLE inventory_movements
  ADD COLUMN supplier_return_line_id CHAR(36) NULL,
  ADD COLUMN stock_count_line_id CHAR(36) NULL,
  ADD COLUMN opening_stock_line_id CHAR(36) NULL,
  ADD UNIQUE KEY uq_movement_supplier_return_effect(workspace_id,supplier_return_line_id,movement_type),
  ADD UNIQUE KEY uq_movement_stock_count_effect(workspace_id,stock_count_line_id,movement_type),
  ADD UNIQUE KEY uq_movement_opening_stock_effect(workspace_id,opening_stock_line_id,movement_type),
  ADD CONSTRAINT fk_movement_supplier_return_line FOREIGN KEY(workspace_id,supplier_return_line_id) REFERENCES supplier_return_lines(workspace_id,id),
  ADD CONSTRAINT fk_movement_stock_count_line FOREIGN KEY(workspace_id,stock_count_line_id) REFERENCES stock_count_lines(workspace_id,id),
  ADD CONSTRAINT fk_movement_opening_adjustment_line FOREIGN KEY(workspace_id,opening_stock_line_id) REFERENCES inventory_adjustment_lines(workspace_id,id);

-- Projection is explicitly rebuildable and never the source of truth.
ALTER TABLE inventory_balances
  ADD COLUMN last_reconciled_at DATETIME(6) NULL,
  ADD COLUMN source_movement_count BIGINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE branch_transfer_lines
  ADD COLUMN quantity_lost DECIMAL(20,6) NOT NULL DEFAULT 0,
  ADD COLUMN quantity_damaged DECIMAL(20,6) NOT NULL DEFAULT 0,
  ADD COLUMN dispatched_unit_wac_minor BIGINT NULL,
  ADD CONSTRAINT chk_transfer_line_dispositions CHECK(quantity_received + quantity_lost + quantity_damaged <= quantity_sent);


-- Replace the earlier exactly-one-source CHECK with the complete source set.
ALTER TABLE inventory_movements DROP CHECK chk_movement_exact_source;
ALTER TABLE inventory_movements
  ADD CONSTRAINT chk_movement_exact_source CHECK (
    (movement_type='REVERSAL' AND reverses_movement_id IS NOT NULL AND
      goods_receipt_line_id IS NULL AND sales_line_id IS NULL AND fulfilment_line_id IS NULL AND
      sales_return_line_id IS NULL AND inventory_adjustment_line_id IS NULL AND branch_transfer_line_id IS NULL AND
      supplier_return_line_id IS NULL AND stock_count_line_id IS NULL AND opening_stock_line_id IS NULL)
    OR
    (movement_type<>'REVERSAL' AND reverses_movement_id IS NULL AND
      ((goods_receipt_line_id IS NOT NULL) + (sales_line_id IS NOT NULL) + (fulfilment_line_id IS NOT NULL) +
       (sales_return_line_id IS NOT NULL) + (inventory_adjustment_line_id IS NOT NULL) +
       (branch_transfer_line_id IS NOT NULL) + (supplier_return_line_id IS NOT NULL) +
       (stock_count_line_id IS NOT NULL) + (opening_stock_line_id IS NOT NULL) = 1))
  );


CREATE TABLE opening_stock_lines (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, adjustment_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL, unit_id CHAR(36) NOT NULL,
  quantity DECIMAL(20,6) NOT NULL, unit_cost_minor BIGINT NULL, currency CHAR(3) NULL,
  evidence_reference VARCHAR(512) NOT NULL, counted_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_opening_stock_line_ws_id(workspace_id,id),
  CONSTRAINT fk_opening_stock_adjustment FOREIGN KEY(workspace_id,adjustment_id) REFERENCES inventory_adjustments(workspace_id,id),
  CONSTRAINT fk_opening_stock_product FOREIGN KEY(workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_opening_stock_unit FOREIGN KEY(workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_opening_stock_qty CHECK(quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE inventory_movements
  DROP FOREIGN KEY fk_movement_opening_adjustment_line,
  ADD CONSTRAINT fk_movement_opening_stock_line FOREIGN KEY(workspace_id,opening_stock_line_id) REFERENCES opening_stock_lines(workspace_id,id);

CREATE TABLE mfa_recovery_codes (
  id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, code_hash BINARY(32) NOT NULL,
  created_at DATETIME(6) NOT NULL, used_at DATETIME(6) NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_mfa_recovery_hash(code_hash),
  CONSTRAINT fk_mfa_recovery_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE password_reset_tokens (
  id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, token_hash BINARY(32) NOT NULL,
  requested_at DATETIME(6) NOT NULL, expires_at DATETIME(6) NOT NULL,
  consumed_at DATETIME(6) NULL, request_ip_hash BINARY(32) NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_password_reset_token_hash(token_hash),
  KEY ix_password_reset_user(user_id,expires_at,consumed_at),
  CONSTRAINT fk_password_reset_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE email_change_requests (
  id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL, new_email_normalized VARCHAR(254) NOT NULL,
  confirmation_token_hash BINARY(32) NOT NULL, requested_at DATETIME(6) NOT NULL,
  expires_at DATETIME(6) NOT NULL, confirmed_at DATETIME(6) NULL, cancelled_at DATETIME(6) NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_email_change_token(confirmation_token_hash),
  KEY ix_email_change_user(user_id,expires_at),
  CONSTRAINT fk_email_change_user FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
