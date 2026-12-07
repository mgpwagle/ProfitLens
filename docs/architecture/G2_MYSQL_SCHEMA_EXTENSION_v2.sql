-- ProfitLens G2 MySQL schema extension v2
-- DESIGN DRAFT ONLY. Apply only after merging with the base schema in dependency order.
-- Target: MySQL 8.0.16+ / InnoDB. Not executed or migration-tested.
-- All IDs are UUID strings. Tenant FKs deliberately use (workspace_id,id).

CREATE TABLE fulfilments (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  sales_document_id CHAR(36) NOT NULL,
  state VARCHAR(24) NOT NULL,
  confirmed_by CHAR(36) NULL,
  confirmed_at DATETIME(6) NULL,
  posted_at DATETIME(6) NULL,
  version BIGINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fulfilment_ws_id (workspace_id,id),
  CONSTRAINT fk_fulfilment_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_fulfilment_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_fulfilment_sale FOREIGN KEY (workspace_id,sales_document_id) REFERENCES sales_documents(workspace_id,id),
  CONSTRAINT fk_fulfilment_actor FOREIGN KEY (confirmed_by) REFERENCES users(id),
  CONSTRAINT chk_fulfilment_state CHECK (state IN ('DRAFT','CONFIRMED','POSTED','CANCELLED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fulfilment_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  fulfilment_id CHAR(36) NOT NULL,
  sales_line_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  quantity DECIMAL(20,6) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  unit_wac_minor BIGINT NULL,
  cogs_minor BIGINT NULL,
  currency CHAR(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_fulfilment_line_ws_id (workspace_id,id),
  UNIQUE KEY uq_fulfilment_sales_line_effect (workspace_id,fulfilment_id,sales_line_id),
  CONSTRAINT fk_fulfilment_line_parent FOREIGN KEY (workspace_id,fulfilment_id) REFERENCES fulfilments(workspace_id,id),
  CONSTRAINT fk_fulfilment_line_sale FOREIGN KEY (workspace_id,sales_line_id) REFERENCES sales_lines(workspace_id,id),
  CONSTRAINT fk_fulfilment_line_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_fulfilment_line_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_fulfilment_line_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inventory_balances (
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  base_unit_id CHAR(36) NOT NULL,
  quantity_on_hand DECIMAL(20,6) NOT NULL,
  inventory_value_minor BIGINT NULL,
  wac_minor BIGINT NULL,
  currency CHAR(3) NULL,
  version BIGINT UNSIGNED NOT NULL DEFAULT 1,
  updated_at DATETIME(6) NOT NULL,
  PRIMARY KEY (workspace_id,business_id,branch_id,product_id),
  CONSTRAINT fk_balance_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_balance_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_balance_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_balance_unit FOREIGN KEY (workspace_id,base_unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_balance_nonnegative CHECK (quantity_on_hand >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE branch_transfers (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  source_branch_id CHAR(36) NOT NULL,
  destination_branch_id CHAR(36) NOT NULL,
  state VARCHAR(24) NOT NULL,
  reason VARCHAR(240) NOT NULL,
  created_by CHAR(36) NOT NULL,
  dispatched_at DATETIME(6) NULL,
  received_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_transfer_ws_id (workspace_id,id),
  CONSTRAINT fk_transfer_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_transfer_source FOREIGN KEY (workspace_id,source_branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_transfer_destination FOREIGN KEY (workspace_id,destination_branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_transfer_actor FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT chk_transfer_branches CHECK (source_branch_id <> destination_branch_id),
  CONSTRAINT chk_transfer_state CHECK (state IN ('DRAFT','APPROVED','IN_TRANSIT','PARTIALLY_RECEIVED','RECEIVED','CANCELLED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE branch_transfer_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  transfer_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  quantity_sent DECIMAL(20,6) NOT NULL,
  quantity_received DECIMAL(20,6) NOT NULL DEFAULT 0,
  carrying_value_minor BIGINT NULL,
  currency CHAR(3) NULL,
  disposition VARCHAR(20) NOT NULL DEFAULT 'PENDING',
  PRIMARY KEY (id),
  UNIQUE KEY uq_transfer_line_ws_id (workspace_id,id),
  CONSTRAINT fk_transfer_line_parent FOREIGN KEY (workspace_id,transfer_id) REFERENCES branch_transfers(workspace_id,id),
  CONSTRAINT fk_transfer_line_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_transfer_line_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_transfer_line_qty CHECK (quantity_sent > 0 AND quantity_received >= 0 AND quantity_received <= quantity_sent),
  CONSTRAINT chk_transfer_line_disposition CHECK (disposition IN ('PENDING','RECEIVED','LOST','DAMAGED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_counts (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  state VARCHAR(20) NOT NULL,
  snapshot_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NOT NULL,
  approved_by CHAR(36) NULL,
  approved_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stock_count_ws_id (workspace_id,id),
  CONSTRAINT fk_stock_count_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_stock_count_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_stock_count_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_stock_count_approver FOREIGN KEY (approved_by) REFERENCES users(id),
  CONSTRAINT chk_stock_count_state CHECK (state IN ('DRAFT','COUNTING','SUBMITTED','APPROVED','POSTED','CANCELLED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_count_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  stock_count_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  snapshot_quantity DECIMAL(20,6) NOT NULL,
  counted_quantity DECIMAL(20,6) NULL,
  snapshot_version BIGINT UNSIGNED NOT NULL,
  evidence_reference VARCHAR(512) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stock_count_line_ws_id (workspace_id,id),
  UNIQUE KEY uq_stock_count_product (workspace_id,stock_count_id,product_id),
  CONSTRAINT fk_stock_count_line_parent FOREIGN KEY (workspace_id,stock_count_id) REFERENCES stock_counts(workspace_id,id),
  CONSTRAINT fk_stock_count_line_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_stock_count_line_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_stock_count_snapshot CHECK (snapshot_quantity >= 0),
  CONSTRAINT chk_stock_count_counted CHECK (counted_quantity IS NULL OR counted_quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inventory_adjustments (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  adjustment_type VARCHAR(24) NOT NULL,
  state VARCHAR(20) NOT NULL,
  reason VARCHAR(240) NOT NULL,
  created_by CHAR(36) NOT NULL,
  approved_by CHAR(36) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_adjustment_ws_id (workspace_id,id),
  CONSTRAINT fk_adjustment_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_adjustment_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_adjustment_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT fk_adjustment_approver FOREIGN KEY (approved_by) REFERENCES users(id),
  CONSTRAINT chk_adjustment_type CHECK (adjustment_type IN ('OPENING_STOCK','DAMAGE','WASTAGE','COUNT_VARIANCE','CORRECTION')),
  CONSTRAINT chk_adjustment_state CHECK (state IN ('DRAFT','SUBMITTED','APPROVED','POSTED','CANCELLED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inventory_adjustment_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  adjustment_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  quantity_delta DECIMAL(20,6) NOT NULL,
  unit_cost_minor BIGINT NULL,
  currency CHAR(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_adjustment_line_ws_id (workspace_id,id),
  CONSTRAINT fk_adjustment_line_parent FOREIGN KEY (workspace_id,adjustment_id) REFERENCES inventory_adjustments(workspace_id,id),
  CONSTRAINT fk_adjustment_line_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_adjustment_line_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_adjustment_line_qty CHECK (quantity_delta <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE suppliers (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  display_name VARCHAR(200) NOT NULL,
  normalized_name VARCHAR(200) NOT NULL,
  status VARCHAR(20) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_supplier_ws_id (workspace_id,id),
  KEY ix_supplier_name (workspace_id,business_id,normalized_name),
  CONSTRAINT fk_supplier_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE product_aliases (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  supplier_id CHAR(36) NULL,
  alias_text VARCHAR(200) NOT NULL,
  normalized_alias VARCHAR(200) NOT NULL,
  confirmed_by CHAR(36) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_product_alias_ws_id (workspace_id,id),
  KEY ix_product_alias_match (workspace_id,business_id,normalized_alias),
  CONSTRAINT fk_alias_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_alias_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_alias_supplier FOREIGN KEY (workspace_id,supplier_id) REFERENCES suppliers(workspace_id,id),
  CONSTRAINT fk_alias_confirmer FOREIGN KEY (confirmed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE document_extraction_runs (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  document_id CHAR(36) NOT NULL,
  run_number INT UNSIGNED NOT NULL,
  provider_key VARCHAR(80) NOT NULL,
  model_version VARCHAR(120) NOT NULL,
  prompt_version VARCHAR(80) NOT NULL,
  state VARCHAR(24) NOT NULL,
  started_at DATETIME(6) NOT NULL,
  completed_at DATETIME(6) NULL,
  output_hash BINARY(32) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_extraction_run_ws_id (workspace_id,id),
  UNIQUE KEY uq_extraction_document_run (workspace_id,document_id,run_number),
  CONSTRAINT fk_extraction_document FOREIGN KEY (workspace_id,document_id) REFERENCES documents(workspace_id,id),
  CONSTRAINT chk_extraction_state CHECK (state IN ('QUEUED','RUNNING','SUCCEEDED','FAILED','ABSTAINED','CANCELLED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE workspace_invitations (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  email_normalized VARCHAR(254) NOT NULL,
  role_key VARCHAR(40) NOT NULL,
  token_hash BINARY(32) NOT NULL,
  invited_by CHAR(36) NOT NULL,
  expires_at DATETIME(6) NOT NULL,
  accepted_by CHAR(36) NULL,
  accepted_at DATETIME(6) NULL,
  revoked_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invitation_ws_id (workspace_id,id),
  UNIQUE KEY uq_invitation_token_hash (token_hash),
  KEY ix_invitation_email (workspace_id,email_normalized,expires_at),
  CONSTRAINT fk_invitation_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_invitation_inviter FOREIGN KEY (invited_by) REFERENCES users(id),
  CONSTRAINT fk_invitation_acceptor FOREIGN KEY (accepted_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Required inventory_movements extension (merge as ALTER in the canonical DDL):
-- Add nullable typed source columns and composite FKs for fulfilment_line_id,
-- sales_return_line_id, supplier_return_line_id, stock_count_line_id,
-- inventory_adjustment_line_id, branch_transfer_line_id and opening_stock_line_id.
-- Add a CHECK/transactional invariant requiring exactly one typed source (or one
-- reverses_movement_id for a reversal), plus a unique key per source effect.
-- A polymorphic source_type/source_id pair is explicitly prohibited.
--
-- Required outbox_events extension: occurred_at_utc, recorded_at_utc,
-- aggregate_version, correlation_id, causation_id, producer_module,
-- classification, contains_personal_data, retention_class, heartbeat_at,
-- first_attempt_at, last_attempt_at, published_at, last_failure_class,
-- last_failure_code, sanitized_last_error, dead_lettered_at, replay_count,
-- replayed_by and replay_reason.
-- Required inbox_events extension: received_at, processing_state,
-- last_failure_class/code, retry_after, sequence_gap_since and effect_reference.
--
-- Not yet included in this extension: full supplier-return/expense/customer,
-- payment-credit allocation/chargeback, inventory projection rebuild audit,
-- auth session/refresh/MFA, plan/entitlement/usage and detailed document review
-- tables. These remain required in G2_REMEDIATION_CLOSURE_PACK_v4.md.


-- G2 closure fixes: same-business branch integrity and typed immutable movement sources.
-- Apply only after base + extension objects are consolidated in dependency order.
ALTER TABLE fulfilments ADD CONSTRAINT fk_fulfilments_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);

ALTER TABLE inventory_balances ADD CONSTRAINT fk_balances_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);

ALTER TABLE stock_counts ADD CONSTRAINT fk_stock_counts_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);

ALTER TABLE inventory_adjustments ADD CONSTRAINT fk_adjustments_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);

ALTER TABLE branch_transfers ADD CONSTRAINT fk_transfer_source_business_pair FOREIGN KEY (workspace_id,business_id,source_branch_id) REFERENCES branches(workspace_id,business_id,id), ADD CONSTRAINT fk_transfer_destination_business_pair FOREIGN KEY (workspace_id,business_id,destination_branch_id) REFERENCES branches(workspace_id,business_id,id);

ALTER TABLE inventory_movements
  ADD COLUMN fulfilment_line_id CHAR(36) NULL,
  ADD COLUMN sales_return_line_id CHAR(36) NULL,
  ADD COLUMN inventory_adjustment_line_id CHAR(36) NULL,
  ADD COLUMN branch_transfer_line_id CHAR(36) NULL,
  ADD UNIQUE KEY uq_movement_fulfilment_effect (workspace_id,fulfilment_line_id,movement_type),
  ADD UNIQUE KEY uq_movement_sales_return_effect (workspace_id,sales_return_line_id,movement_type),
  ADD UNIQUE KEY uq_movement_adjustment_effect (workspace_id,inventory_adjustment_line_id,movement_type),
  ADD UNIQUE KEY uq_movement_transfer_effect (workspace_id,branch_transfer_line_id,movement_type),
  ADD CONSTRAINT fk_movement_fulfilment_line FOREIGN KEY (workspace_id,fulfilment_line_id) REFERENCES fulfilment_lines(workspace_id,id),
  ADD CONSTRAINT fk_movement_sales_return_line FOREIGN KEY (workspace_id,sales_return_line_id) REFERENCES sales_return_lines(workspace_id,id),
  ADD CONSTRAINT fk_movement_adjustment_line FOREIGN KEY (workspace_id,inventory_adjustment_line_id) REFERENCES inventory_adjustment_lines(workspace_id,id),
  ADD CONSTRAINT fk_movement_transfer_line FOREIGN KEY (workspace_id,branch_transfer_line_id) REFERENCES branch_transfer_lines(workspace_id,id),
  ADD CONSTRAINT chk_movement_exact_source CHECK (
    (movement_type='REVERSAL' AND reverses_movement_id IS NOT NULL AND
      (goods_receipt_line_id IS NULL AND sales_line_id IS NULL AND fulfilment_line_id IS NULL AND sales_return_line_id IS NULL AND inventory_adjustment_line_id IS NULL AND branch_transfer_line_id IS NULL))
    OR
    (movement_type<>'REVERSAL' AND reverses_movement_id IS NULL AND
      ((goods_receipt_line_id IS NOT NULL) + (sales_line_id IS NOT NULL) + (fulfilment_line_id IS NOT NULL) + (sales_return_line_id IS NOT NULL) + (inventory_adjustment_line_id IS NOT NULL) + (branch_transfer_line_id IS NOT NULL) = 1))
  );
