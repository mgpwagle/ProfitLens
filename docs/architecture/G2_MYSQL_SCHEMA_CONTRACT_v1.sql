-- ProfitLens G2 relational schema contract (MySQL 8.0.16+ / InnoDB)
-- DESIGN DRAFT ONLY: not a migration. Review, reconcile with full ERD and test on MySQL 8 before implementation.
-- IDs are UUID strings in this draft. Money uses BIGINT minor units; quantities use DECIMAL, never FLOAT/DOUBLE.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

CREATE TABLE workspaces (
  id CHAR(36) NOT NULL,
  name VARCHAR(160) NOT NULL,
  status VARCHAR(24) NOT NULL,
  base_currency CHAR(3) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_workspaces_id (id),
  CONSTRAINT chk_workspace_status CHECK (status IN ('PENDING_VERIFICATION','ACTIVE','SUSPENDED','CLOSING','CLOSED')),
  CONSTRAINT chk_workspace_currency CHECK (base_currency REGEXP '^[A-Z]{3}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE users (
  id CHAR(36) NOT NULL,
  email_normalized VARCHAR(254) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  email_verified_at DATETIME(6) NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email_normalized),
  CONSTRAINT chk_user_status CHECK (status IN ('PENDING','ACTIVE','LOCKED','CLOSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE workspace_memberships (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  user_id CHAR(36) NOT NULL,
  role_key VARCHAR(40) NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  revoked_at DATETIME(6) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_membership_workspace_user (workspace_id,user_id),
  UNIQUE KEY uq_membership_workspace_id (workspace_id,id),
  CONSTRAINT fk_membership_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_membership_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT chk_membership_role CHECK (role_key IN ('owner','admin','manager','accountant','inventory_operator','viewer')),
  CONSTRAINT chk_membership_status CHECK (status IN ('INVITED','ACTIVE','SUSPENDED','REVOKED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE businesses (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_code VARCHAR(40) NOT NULL,
  legal_name VARCHAR(200) NOT NULL,
  timezone_name VARCHAR(64) NOT NULL,
  status VARCHAR(20) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_business_workspace_id (workspace_id,id),
  UNIQUE KEY uq_business_code (workspace_id,business_code),
  CONSTRAINT fk_business_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id),
  CONSTRAINT chk_business_status CHECK (status IN ('DRAFT','ACTIVE','ARCHIVED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE branches (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_code VARCHAR(40) NOT NULL,
  name VARCHAR(160) NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_branch_workspace_id (workspace_id,id),
  UNIQUE KEY uq_branch_workspace_business_id (workspace_id,business_id,id),
  UNIQUE KEY uq_branch_business_code (business_id,branch_code),
  CONSTRAINT fk_branch_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT chk_branch_status CHECK (status IN ('DRAFT','ACTIVE','TRANSFER_PENDING','CLOSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE workspace_membership_branches (
  workspace_id CHAR(36) NOT NULL,
  membership_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (workspace_id,membership_id,branch_id),
  CONSTRAINT fk_member_branch_membership FOREIGN KEY (workspace_id,membership_id) REFERENCES workspace_memberships(workspace_id,id),
  CONSTRAINT fk_member_branch_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stored_blobs (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  sha256 BINARY(32) NOT NULL,
  byte_size BIGINT UNSIGNED NOT NULL,
  storage_key VARCHAR(512) NOT NULL,
  media_type VARCHAR(120) NOT NULL,
  quarantine_state VARCHAR(24) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_blob_workspace_hash_size (workspace_id,sha256,byte_size),
  UNIQUE KEY uq_blob_workspace_id (workspace_id,id),
  CONSTRAINT fk_blob_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id),
  CONSTRAINT chk_blob_state CHECK (quarantine_state IN ('QUARANTINED','VERIFIED','REJECTED','DELETED')),
  CONSTRAINT chk_blob_size CHECK (byte_size > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE documents (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NULL,
  document_type VARCHAR(40) NOT NULL,
  document_state VARCHAR(24) NOT NULL,
  source_reference VARCHAR(160) NULL,
  created_by CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_document_workspace_id (workspace_id,id),
  KEY ix_document_queue (workspace_id,document_state,created_at,id),
  CONSTRAINT fk_document_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_document_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_document_creator FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT chk_document_state CHECK (document_state IN ('UPLOADED','EXTRACTING','REVIEW_REQUIRED','APPROVED','POSTED','REJECTED','ARCHIVED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE document_blob_links (
  workspace_id CHAR(36) NOT NULL,
  document_id CHAR(36) NOT NULL,
  blob_id CHAR(36) NOT NULL,
  link_purpose VARCHAR(24) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (workspace_id,document_id,blob_id,link_purpose),
  CONSTRAINT fk_doc_blob_document FOREIGN KEY (workspace_id,document_id) REFERENCES documents(workspace_id,id),
  CONSTRAINT fk_doc_blob_blob FOREIGN KEY (workspace_id,blob_id) REFERENCES stored_blobs(workspace_id,id),
  CONSTRAINT chk_doc_blob_purpose CHECK (link_purpose IN ('SOURCE','SUPPORTING','REPLACEMENT','EXPORT'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE units (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  unit_code VARCHAR(32) NOT NULL,
  display_name VARCHAR(80) NOT NULL,
  dimension_key VARCHAR(32) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_unit_workspace_id (workspace_id,id),
  UNIQUE KEY uq_unit_code (workspace_id,unit_code),
  CONSTRAINT fk_unit_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE products (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  sku VARCHAR(80) NULL,
  normalized_name VARCHAR(200) NOT NULL,
  base_unit_id CHAR(36) NOT NULL,
  status VARCHAR(20) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_product_workspace_id (workspace_id,id),
  UNIQUE KEY uq_product_sku (workspace_id,business_id,sku),
  KEY ix_product_name (workspace_id,business_id,normalized_name),
  CONSTRAINT fk_product_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_product_unit FOREIGN KEY (workspace_id,base_unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_product_status CHECK (status IN ('ACTIVE','ARCHIVED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE purchase_documents (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  supplier_reference VARCHAR(160) NULL,
  document_date DATE NOT NULL,
  currency CHAR(3) NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_purchase_workspace_id (workspace_id,id),
  CONSTRAINT fk_purchase_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT chk_purchase_status CHECK (status IN ('DRAFT','APPROVED','PARTIALLY_RECEIVED','RECEIVED','CANCELLED')),
  CONSTRAINT chk_purchase_currency CHECK (currency REGEXP '^[A-Z]{3}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE purchase_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  purchase_document_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  quantity DECIMAL(20,6) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  unit_price_minor BIGINT NOT NULL,
  line_total_minor BIGINT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_purchase_line_workspace_id (workspace_id,id),
  CONSTRAINT fk_purchase_line_document FOREIGN KEY (workspace_id,purchase_document_id) REFERENCES purchase_documents(workspace_id,id),
  CONSTRAINT fk_purchase_line_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_purchase_line_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_purchase_line_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE goods_receipts (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  purchase_document_id CHAR(36) NULL,
  state VARCHAR(24) NOT NULL,
  version_no BIGINT UNSIGNED NOT NULL,
  received_at DATETIME(6) NOT NULL,
  posted_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_receipt_workspace_id (workspace_id,id),
  CONSTRAINT fk_receipt_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_receipt_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_receipt_purchase FOREIGN KEY (workspace_id,purchase_document_id) REFERENCES purchase_documents(workspace_id,id),
  CONSTRAINT chk_receipt_state CHECK (state IN ('DRAFT','APPROVED','POSTING','POSTED','CANCELLED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE goods_receipt_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  receipt_id CHAR(36) NOT NULL,
  purchase_line_id CHAR(36) NULL,
  product_id CHAR(36) NOT NULL,
  quantity DECIMAL(20,6) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  condition_state VARCHAR(16) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_receipt_line_workspace_id (workspace_id,id),
  CONSTRAINT fk_receipt_line_receipt FOREIGN KEY (workspace_id,receipt_id) REFERENCES goods_receipts(workspace_id,id),
  CONSTRAINT fk_receipt_line_purchase_line FOREIGN KEY (workspace_id,purchase_line_id) REFERENCES purchase_lines(workspace_id,id),
  CONSTRAINT fk_receipt_line_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_receipt_line_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_receipt_line_qty CHECK (quantity > 0),
  CONSTRAINT chk_receipt_line_condition CHECK (condition_state IN ('ACCEPTED','DAMAGED','REJECTED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sales_documents (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  customer_reference VARCHAR(160) NULL,
  document_date DATE NOT NULL,
  currency CHAR(3) NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sale_workspace_id (workspace_id,id),
  CONSTRAINT fk_sale_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_sale_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT chk_sale_status CHECK (status IN ('DRAFT','APPROVED','PARTIALLY_FULFILLED','FULFILLED','CANCELLED','CREDITED')),
  CONSTRAINT chk_sale_currency CHECK (currency REGEXP '^[A-Z]{3}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sales_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  sales_document_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  quantity DECIMAL(20,6) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  unit_price_minor BIGINT NOT NULL,
  line_total_minor BIGINT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sales_line_workspace_id (workspace_id,id),
  CONSTRAINT fk_sales_line_document FOREIGN KEY (workspace_id,sales_document_id) REFERENCES sales_documents(workspace_id,id),
  CONSTRAINT fk_sales_line_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_sales_line_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_sales_line_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE receivables (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  sales_document_id CHAR(36) NOT NULL,
  currency CHAR(3) NOT NULL,
  original_amount_minor BIGINT NOT NULL,
  outstanding_amount_minor BIGINT NOT NULL,
  state VARCHAR(20) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_receivable_workspace_id (workspace_id,id),
  UNIQUE KEY uq_receivable_sale (workspace_id,sales_document_id),
  CONSTRAINT fk_receivable_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_receivable_sale FOREIGN KEY (workspace_id,sales_document_id) REFERENCES sales_documents(workspace_id,id),
  CONSTRAINT chk_receivable_amount CHECK (original_amount_minor >= 0 AND outstanding_amount_minor >= 0 AND outstanding_amount_minor <= original_amount_minor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payables (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  purchase_document_id CHAR(36) NOT NULL,
  currency CHAR(3) NOT NULL,
  original_amount_minor BIGINT NOT NULL,
  outstanding_amount_minor BIGINT NOT NULL,
  state VARCHAR(20) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payable_workspace_id (workspace_id,id),
  UNIQUE KEY uq_payable_purchase (workspace_id,purchase_document_id),
  CONSTRAINT fk_payable_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_payable_purchase FOREIGN KEY (workspace_id,purchase_document_id) REFERENCES purchase_documents(workspace_id,id),
  CONSTRAINT chk_payable_amount CHECK (original_amount_minor >= 0 AND outstanding_amount_minor >= 0 AND outstanding_amount_minor <= original_amount_minor)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payments (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  direction VARCHAR(16) NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  amount_minor BIGINT NOT NULL,
  allocated_amount_minor BIGINT NOT NULL DEFAULT 0,
  currency CHAR(3) NOT NULL,
  method VARCHAR(24) NOT NULL,
  state VARCHAR(20) NOT NULL,
  external_reference VARCHAR(160) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payment_workspace_id (workspace_id,id),
  CONSTRAINT fk_payment_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT chk_payment_direction CHECK (direction IN ('RECEIPT','DISBURSEMENT')),
  CONSTRAINT chk_payment_amount CHECK (amount_minor > 0 AND allocated_amount_minor >= 0 AND allocated_amount_minor <= amount_minor),
  CONSTRAINT chk_payment_currency CHECK (currency REGEXP '^[A-Z]{3}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payment_allocations (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  payment_id CHAR(36) NOT NULL,
  receivable_id CHAR(36) NULL,
  payable_id CHAR(36) NULL,
  amount_minor BIGINT NOT NULL,
  created_at DATETIME(6) NOT NULL,
  reversed_at DATETIME(6) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payment_allocation_workspace_id (workspace_id,id),
  KEY ix_allocation_receivable (workspace_id,receivable_id),
  KEY ix_allocation_payable (workspace_id,payable_id),
  CONSTRAINT fk_allocation_payment FOREIGN KEY (workspace_id,payment_id) REFERENCES payments(workspace_id,id),
  CONSTRAINT fk_allocation_receivable FOREIGN KEY (workspace_id,receivable_id) REFERENCES receivables(workspace_id,id),
  CONSTRAINT fk_allocation_payable FOREIGN KEY (workspace_id,payable_id) REFERENCES payables(workspace_id,id),
  CONSTRAINT chk_allocation_exactly_one_target CHECK ((receivable_id IS NOT NULL AND payable_id IS NULL) OR (receivable_id IS NULL AND payable_id IS NOT NULL)),
  CONSTRAINT chk_allocation_amount CHECK (amount_minor > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inventory_movements (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  movement_type VARCHAR(32) NOT NULL,
  quantity_delta DECIMAL(20,6) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  unit_cost_minor BIGINT NULL,
  total_cost_minor BIGINT NULL,
  currency CHAR(3) NULL,
  goods_receipt_line_id CHAR(36) NULL,
  sales_line_id CHAR(36) NULL,
  reverses_movement_id CHAR(36) NULL,
  effective_at DATETIME(6) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_movement_workspace_id (workspace_id,id),
  UNIQUE KEY uq_receipt_effect (workspace_id,goods_receipt_line_id,movement_type),
  UNIQUE KEY uq_sale_effect (workspace_id,sales_line_id,movement_type),
  KEY ix_stock_ledger (workspace_id,branch_id,product_id,effective_at,id),
  CONSTRAINT fk_movement_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_movement_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_movement_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_movement_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT fk_movement_receipt_line FOREIGN KEY (workspace_id,goods_receipt_line_id) REFERENCES goods_receipt_lines(workspace_id,id),
  CONSTRAINT fk_movement_sales_line FOREIGN KEY (workspace_id,sales_line_id) REFERENCES sales_lines(workspace_id,id),
  CONSTRAINT fk_movement_reversal FOREIGN KEY (workspace_id,reverses_movement_id) REFERENCES inventory_movements(workspace_id,id),
  CONSTRAINT chk_movement_qty CHECK (quantity_delta <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE idempotency_records (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  actor_user_id CHAR(36) NOT NULL,
  operation_key VARCHAR(120) NOT NULL,
  idempotency_key VARCHAR(128) NOT NULL,
  request_sha256 BINARY(32) NOT NULL,
  response_status SMALLINT UNSIGNED NULL,
  response_body JSON NULL,
  created_at DATETIME(6) NOT NULL,
  expires_at DATETIME(6) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_idempotency_scope (workspace_id,actor_user_id,operation_key,idempotency_key),
  CONSTRAINT fk_idempotency_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_idempotency_actor FOREIGN KEY (actor_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE outbox_events (
  event_id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  aggregate_type VARCHAR(80) NOT NULL,
  aggregate_id CHAR(36) NOT NULL,
  aggregate_sequence BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(120) NOT NULL,
  schema_version SMALLINT UNSIGNED NOT NULL,
  payload JSON NOT NULL,
  payload_sha256 BINARY(32) NOT NULL,
  status VARCHAR(20) NOT NULL,
  available_at DATETIME(6) NOT NULL,
  lease_owner VARCHAR(120) NULL,
  lease_until DATETIME(6) NULL,
  attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (event_id),
  UNIQUE KEY uq_outbox_aggregate_sequence (workspace_id,aggregate_type,aggregate_id,aggregate_sequence),
  KEY ix_outbox_claim (status,available_at,lease_until),
  CONSTRAINT fk_outbox_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id),
  CONSTRAINT chk_outbox_status CHECK (status IN ('PENDING','LEASED','PUBLISHED','DEAD_LETTER'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inbox_events (
  consumer_key VARCHAR(120) NOT NULL,
  event_id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  aggregate_sequence BIGINT UNSIGNED NOT NULL,
  processed_at DATETIME(6) NOT NULL,
  result_hash BINARY(32) NULL,
  PRIMARY KEY (consumer_key,event_id),
  CONSTRAINT fk_inbox_event FOREIGN KEY (event_id) REFERENCES outbox_events(event_id),
  CONSTRAINT fk_inbox_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sales_returns (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  branch_id CHAR(36) NOT NULL,
  source_sales_document_id CHAR(36) NULL,
  state VARCHAR(24) NOT NULL,
  reason VARCHAR(240) NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sales_return_workspace_id (workspace_id,id),
  CONSTRAINT fk_sales_return_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_sales_return_branch FOREIGN KEY (workspace_id,branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_sales_return_sale FOREIGN KEY (workspace_id,source_sales_document_id) REFERENCES sales_documents(workspace_id,id),
  CONSTRAINT chk_sales_return_state CHECK (state IN ('DRAFT','APPROVED','POSTED','CANCELLED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sales_return_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  sales_return_id CHAR(36) NOT NULL,
  source_sales_line_id CHAR(36) NULL,
  product_id CHAR(36) NOT NULL,
  quantity DECIMAL(20,6) NOT NULL,
  unit_id CHAR(36) NOT NULL,
  condition_state VARCHAR(16) NOT NULL,
  restored_cogs_minor BIGINT NULL,
  currency CHAR(3) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sales_return_line_workspace_id (workspace_id,id),
  CONSTRAINT fk_sales_return_line_return FOREIGN KEY (workspace_id,sales_return_id) REFERENCES sales_returns(workspace_id,id),
  CONSTRAINT fk_sales_return_line_source FOREIGN KEY (workspace_id,source_sales_line_id) REFERENCES sales_lines(workspace_id,id),
  CONSTRAINT fk_sales_return_line_product FOREIGN KEY (workspace_id,product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_sales_return_line_unit FOREIGN KEY (workspace_id,unit_id) REFERENCES units(workspace_id,id),
  CONSTRAINT chk_sales_return_line_qty CHECK (quantity > 0),
  CONSTRAINT chk_sales_return_condition CHECK (condition_state IN ('RESELLABLE','DAMAGED','REJECTED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE credit_notes (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  sales_document_id CHAR(36) NULL,
  purchase_document_id CHAR(36) NULL,
  direction VARCHAR(16) NOT NULL,
  currency CHAR(3) NOT NULL,
  amount_minor BIGINT NOT NULL,
  state VARCHAR(20) NOT NULL,
  issued_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_credit_note_workspace_id (workspace_id,id),
  CONSTRAINT fk_credit_note_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_credit_note_sale FOREIGN KEY (workspace_id,sales_document_id) REFERENCES sales_documents(workspace_id,id),
  CONSTRAINT fk_credit_note_purchase FOREIGN KEY (workspace_id,purchase_document_id) REFERENCES purchase_documents(workspace_id,id),
  CONSTRAINT chk_credit_note_target CHECK ((sales_document_id IS NOT NULL AND purchase_document_id IS NULL AND direction='CUSTOMER') OR (sales_document_id IS NULL AND purchase_document_id IS NOT NULL AND direction='SUPPLIER')),
  CONSTRAINT chk_credit_note_amount CHECK (amount_minor > 0),
  CONSTRAINT chk_credit_note_state CHECK (state IN ('DRAFT','APPROVED','POSTED','CANCELLED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payment_refunds (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  original_payment_id CHAR(36) NOT NULL,
  refund_payment_id CHAR(36) NOT NULL,
  amount_minor BIGINT NOT NULL,
  state VARCHAR(20) NOT NULL,
  reason VARCHAR(240) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payment_refund_workspace_id (workspace_id,id),
  UNIQUE KEY uq_refund_payment (workspace_id,refund_payment_id),
  CONSTRAINT fk_refund_original_payment FOREIGN KEY (workspace_id,original_payment_id) REFERENCES payments(workspace_id,id),
  CONSTRAINT fk_refund_payment FOREIGN KEY (workspace_id,refund_payment_id) REFERENCES payments(workspace_id,id),
  CONSTRAINT chk_refund_amount CHECK (amount_minor > 0),
  CONSTRAINT chk_refund_state CHECK (state IN ('REQUESTED','APPROVED','SETTLED','FAILED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bank_statement_lines (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  account_fingerprint CHAR(64) NOT NULL,
  provider_line_reference VARCHAR(180) NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  amount_minor BIGINT NOT NULL,
  currency CHAR(3) NOT NULL,
  description_redacted VARCHAR(500) NULL,
  import_batch_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bank_line_external (workspace_id,account_fingerprint,provider_line_reference),
  UNIQUE KEY uq_bank_line_workspace_id (workspace_id,id),
  CONSTRAINT fk_bank_line_business FOREIGN KEY (workspace_id,business_id) REFERENCES businesses(workspace_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bank_payment_matches (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  bank_statement_line_id CHAR(36) NOT NULL,
  payment_id CHAR(36) NOT NULL,
  matched_amount_minor BIGINT NOT NULL,
  match_state VARCHAR(16) NOT NULL,
  confirmed_by CHAR(36) NULL,
  confirmed_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bank_match_workspace_id (workspace_id,id),
  UNIQUE KEY uq_bank_line_payment (workspace_id,bank_statement_line_id,payment_id),
  CONSTRAINT fk_bank_match_line FOREIGN KEY (workspace_id,bank_statement_line_id) REFERENCES bank_statement_lines(workspace_id,id),
  CONSTRAINT fk_bank_match_payment FOREIGN KEY (workspace_id,payment_id) REFERENCES payments(workspace_id,id),
  CONSTRAINT fk_bank_match_confirmer FOREIGN KEY (confirmed_by) REFERENCES users(id),
  CONSTRAINT chk_bank_match_amount CHECK (matched_amount_minor > 0),
  CONSTRAINT chk_bank_match_state CHECK (match_state IN ('PROPOSED','CONFIRMED','REJECTED','REVERSED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_events (
  id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NOT NULL,
  actor_user_id CHAR(36) NULL,
  action_key VARCHAR(120) NOT NULL,
  subject_workspace_id CHAR(36) NULL,
  subject_business_id CHAR(36) NULL,
  subject_branch_id CHAR(36) NULL,
  subject_document_id CHAR(36) NULL,
  subject_sale_id CHAR(36) NULL,
  subject_purchase_id CHAR(36) NULL,
  subject_payment_id CHAR(36) NULL,
  subject_product_id CHAR(36) NULL,
  subject_receipt_id CHAR(36) NULL,
  subject_user_id CHAR(36) NULL,
  correlation_id CHAR(36) NULL,
  safe_diff JSON NULL,
  occurred_at DATETIME(6) NOT NULL,
  PRIMARY KEY (id),
  KEY ix_audit_workspace_time (workspace_id,occurred_at,id),
  CONSTRAINT fk_audit_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_audit_actor FOREIGN KEY (actor_user_id) REFERENCES users(id),
  CONSTRAINT fk_audit_subject_workspace FOREIGN KEY (subject_workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_audit_subject_business FOREIGN KEY (workspace_id,subject_business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_audit_subject_branch FOREIGN KEY (workspace_id,subject_branch_id) REFERENCES branches(workspace_id,id),
  CONSTRAINT fk_audit_subject_document FOREIGN KEY (workspace_id,subject_document_id) REFERENCES documents(workspace_id,id),
  CONSTRAINT fk_audit_subject_sale FOREIGN KEY (workspace_id,subject_sale_id) REFERENCES sales_documents(workspace_id,id),
  CONSTRAINT fk_audit_subject_purchase FOREIGN KEY (workspace_id,subject_purchase_id) REFERENCES purchase_documents(workspace_id,id),
  CONSTRAINT fk_audit_subject_payment FOREIGN KEY (workspace_id,subject_payment_id) REFERENCES payments(workspace_id,id),
  CONSTRAINT fk_audit_subject_product FOREIGN KEY (workspace_id,subject_product_id) REFERENCES products(workspace_id,id),
  CONSTRAINT fk_audit_subject_receipt FOREIGN KEY (workspace_id,subject_receipt_id) REFERENCES goods_receipts(workspace_id,id),
  CONSTRAINT fk_audit_subject_user FOREIGN KEY (subject_user_id) REFERENCES users(id),
  CONSTRAINT chk_audit_exactly_one_subject CHECK (
    (subject_workspace_id IS NOT NULL) +
    (subject_business_id IS NOT NULL) +
    (subject_branch_id IS NOT NULL) +
    (subject_document_id IS NOT NULL) +
    (subject_sale_id IS NOT NULL) +
    (subject_purchase_id IS NOT NULL) +
    (subject_payment_id IS NOT NULL) +
    (subject_product_id IS NOT NULL) +
    (subject_receipt_id IS NOT NULL) +
    (subject_user_id IS NOT NULL) = 1
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Invariants requiring transactional service logic (not expressible as simple CHECK):
-- 1) payment allocated_amount_minor equals active allocation sum; allocation <= payment amount.
-- 2) each receivable/payable outstanding equals original less active allocations and linked credits.
-- 3) inventory quantity/value projections equal immutable movement sums and approved valuation events.
-- 4) no negative stock in MVP: lock business/branch/product balance before fulfilment; reject insufficient quantity.
-- 5) movement source effect unique and command idempotency prevents duplicate posting.
-- 6) all composite FKs must be accompanied by server-side membership and branch authorization.
-- 7) payment refunds must not exceed settled original payment net of prior refunds; enforce under row lock.
-- 8) bank match group totals must reconcile to bank line and payment amounts; proposed matches do not post cash.
-- 9) credit notes affect receivable/payable only after approval and posting; they are not cash movements.
-- 7) branch transfer is paired source/destination movements with an in-transit aggregate; do not mutate branch_id.


-- Same-business branch integrity constraints.
ALTER TABLE documents ADD CONSTRAINT fk_documents_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);
ALTER TABLE goods_receipts ADD CONSTRAINT fk_receipts_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);
ALTER TABLE sales_documents ADD CONSTRAINT fk_sales_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);
ALTER TABLE inventory_movements ADD CONSTRAINT fk_movements_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);
ALTER TABLE sales_returns ADD CONSTRAINT fk_sales_returns_branch_business_pair FOREIGN KEY (workspace_id,business_id,branch_id) REFERENCES branches(workspace_id,business_id,id);


-- Persist the event envelope and worker lifecycle required by G2_OUTBOX_INBOX_CONTRACT_v1.md.
ALTER TABLE outbox_events
  ADD COLUMN aggregate_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
  ADD COLUMN occurred_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  ADD COLUMN recorded_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  ADD COLUMN correlation_id CHAR(36) NULL,
  ADD COLUMN causation_id CHAR(36) NULL,
  ADD COLUMN producer_module VARCHAR(80) NOT NULL DEFAULT 'unknown',
  ADD COLUMN classification VARCHAR(24) NOT NULL DEFAULT 'INTERNAL',
  ADD COLUMN contains_personal_data BOOLEAN NOT NULL DEFAULT FALSE,
  ADD COLUMN retention_class VARCHAR(40) NOT NULL DEFAULT 'STANDARD',
  ADD COLUMN heartbeat_at DATETIME(6) NULL,
  ADD COLUMN first_attempt_at DATETIME(6) NULL,
  ADD COLUMN last_attempt_at DATETIME(6) NULL,
  ADD COLUMN published_at DATETIME(6) NULL,
  ADD COLUMN last_failure_class VARCHAR(40) NULL,
  ADD COLUMN last_failure_code VARCHAR(100) NULL,
  ADD COLUMN sanitized_last_error VARCHAR(500) NULL,
  ADD COLUMN dead_lettered_at DATETIME(6) NULL,
  ADD COLUMN replay_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN replayed_by CHAR(36) NULL,
  ADD COLUMN replay_reason VARCHAR(240) NULL,
  ADD COLUMN replayed_from_event_id CHAR(36) NULL,
  ADD CONSTRAINT fk_outbox_replayed_from FOREIGN KEY (replayed_from_event_id) REFERENCES outbox_events(event_id),
  ADD CONSTRAINT fk_outbox_replayed_by FOREIGN KEY (replayed_by) REFERENCES users(id);

ALTER TABLE inbox_events
  MODIFY processed_at DATETIME(6) NULL,
  ADD COLUMN aggregate_type VARCHAR(80) NOT NULL DEFAULT 'unknown',
  ADD COLUMN aggregate_id CHAR(36) NOT NULL DEFAULT '00000000-0000-0000-0000-000000000000',
  ADD COLUMN aggregate_version BIGINT UNSIGNED NOT NULL DEFAULT 1,
  ADD COLUMN received_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  ADD COLUMN processing_state VARCHAR(20) NOT NULL DEFAULT 'PENDING',
  ADD COLUMN attempt_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN lease_owner VARCHAR(120) NULL,
  ADD COLUMN lease_until DATETIME(6) NULL,
  ADD COLUMN heartbeat_at DATETIME(6) NULL,
  ADD COLUMN retry_after DATETIME(6) NULL,
  ADD COLUMN last_failure_class VARCHAR(40) NULL,
  ADD COLUMN last_failure_code VARCHAR(100) NULL,
  ADD COLUMN sequence_gap_since DATETIME(6) NULL,
  ADD COLUMN effect_reference VARCHAR(200) NULL,
  ADD UNIQUE KEY uq_inbox_consumer_aggregate_sequence (consumer_key,workspace_id,aggregate_type,aggregate_id,aggregate_sequence),
  ADD CONSTRAINT chk_inbox_processing_state CHECK (processing_state IN ('PENDING','LEASED','PROCESSED','RETRY','SEQUENCE_GAP','DEAD_LETTER'));
