-- ProfitLens G2 account, business profile, plans, feature access, telemetry and prompt registry
-- Additive extension v4. MySQL 8.0.16+ / InnoDB. Run AFTER the approved 69-table v3 canonical schema.
-- DESIGN DRAFT; this is not a production migration. Verify FK names/targets against the exact canonical schema before migration generation.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- Identity: users.password_hash already exists in v1 base schema. It must contain Argon2id/bcrypt output only.
-- Existing email_normalized is retained for compatibility. New encrypted PII + keyed lookup hashes support a later
-- zero-downtime migration; never encrypt passwords reversibly.
ALTER TABLE users
  ADD COLUMN phone_ciphertext VARBINARY(512) NULL,
  ADD COLUMN phone_lookup_hash BINARY(32) NULL,
  ADD COLUMN email_ciphertext VARBINARY(512) NULL,
  ADD COLUMN email_lookup_hash BINARY(32) NULL,
  ADD COLUMN phone_verified_at DATETIME(6) NULL,
  ADD COLUMN last_login_at DATETIME(6) NULL,
  ADD UNIQUE KEY uq_users_phone_lookup(phone_lookup_hash),
  ADD UNIQUE KEY uq_users_email_lookup(email_lookup_hash);

-- A workspace may contain multiple businesses. Each business gets a detailed, editable profile.
CREATE TABLE business_profiles (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  profile_version INT UNSIGNED NOT NULL DEFAULT 1,
  business_display_name VARCHAR(200) NULL,
  registered_legal_name VARCHAR(240) NULL,
  brand_name VARCHAR(200) NULL,
  business_type VARCHAR(80) NULL,
  industry_category VARCHAR(100) NULL,
  industry_subcategory VARCHAR(120) NULL,
  description TEXT NULL,
  year_established SMALLINT UNSIGNED NULL,
  registration_type VARCHAR(80) NULL,
  registration_number_ciphertext VARBINARY(512) NULL,
  tax_registration_type VARCHAR(80) NULL,
  tax_registration_number_ciphertext VARBINARY(512) NULL,
  country_code CHAR(2) NULL, state_region VARCHAR(100) NULL, city VARCHAR(100) NULL,
  postal_code VARCHAR(24) NULL,
  base_currency CHAR(3) NOT NULL DEFAULT 'INR',
  timezone_name VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata',
  financial_year_start_month TINYINT UNSIGNED NOT NULL DEFAULT 4,
  employee_count_band VARCHAR(40) NULL,
  annual_revenue_band VARCHAR(40) NULL,
  number_of_locations SMALLINT UNSIGNED NULL,
  primary_customer_segment VARCHAR(120) NULL,
  sales_channels JSON NULL,
  operating_days JSON NULL,
  operating_hours JSON NULL,
  inventory_model VARCHAR(80) NULL,
  accounting_method VARCHAR(80) NULL,
  pos_or_accounting_software VARCHAR(160) NULL,
  preferred_language VARCHAR(16) NULL,
  onboarding_status VARCHAR(24) NOT NULL DEFAULT 'INCOMPLETE',
  created_by CHAR(36) NOT NULL, updated_by CHAR(36) NULL,
  created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_business_profile_business(workspace_id,business_id),
  UNIQUE KEY uq_business_profile_ws_id(workspace_id,id),
  CONSTRAINT fk_business_profile_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_business_profile_creator FOREIGN KEY(created_by) REFERENCES users(id),
  CONSTRAINT fk_business_profile_updater FOREIGN KEY(updated_by) REFERENCES users(id),
  CONSTRAINT chk_business_profile_fy_month CHECK(financial_year_start_month BETWEEN 1 AND 12),
  CONSTRAINT chk_business_profile_onboarding CHECK(onboarding_status IN ('INCOMPLETE','IN_PROGRESS','COMPLETE','VERIFIED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_addresses (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  address_type VARCHAR(24) NOT NULL, label VARCHAR(80) NULL,
  address_line_1 VARCHAR(200) NOT NULL, address_line_2 VARCHAR(200) NULL,
  landmark VARCHAR(160) NULL, locality VARCHAR(120) NULL, city VARCHAR(100) NOT NULL,
  district VARCHAR(100) NULL, state_region VARCHAR(100) NOT NULL, postal_code VARCHAR(24) NOT NULL,
  country_code CHAR(2) NOT NULL, latitude DECIMAL(10,7) NULL, longitude DECIMAL(10,7) NULL,
  is_primary BOOLEAN NOT NULL DEFAULT FALSE, created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_business_address_ws_id(workspace_id,id),
  KEY ix_business_address_type(workspace_id,business_id,address_type,is_primary),
  CONSTRAINT fk_business_address_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT chk_business_address_type CHECK(address_type IN ('REGISTERED','OFFICE','STORE','WAREHOUSE','BILLING','SHIPPING','OTHER'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_contacts (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  contact_type VARCHAR(24) NOT NULL, label VARCHAR(80) NULL,
  value_ciphertext VARBINARY(1024) NOT NULL, value_lookup_hash BINARY(32) NULL,
  is_primary BOOLEAN NOT NULL DEFAULT FALSE, is_public BOOLEAN NOT NULL DEFAULT FALSE,
  verified_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_business_contact_ws_id(workspace_id,id),
  KEY ix_business_contact_type(workspace_id,business_id,contact_type),
  CONSTRAINT fk_business_contact_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT chk_business_contact_type CHECK(contact_type IN ('PHONE','WHATSAPP','EMAIL','WEBSITE','YOUTUBE','FACEBOOK','INSTAGRAM','LINKEDIN','X','OTHER'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Subscription catalogue: one active subscription per workspace; features are granted to a workspace,
-- then inherited by its businesses subject to business-specific overrides and scope.
CREATE TABLE feature_catalog (
  id CHAR(36) NOT NULL, feature_key VARCHAR(80) NOT NULL, feature_name VARCHAR(160) NOT NULL,
  description VARCHAR(500) NULL, feature_group VARCHAR(80) NOT NULL,
  is_core BOOLEAN NOT NULL DEFAULT FALSE, is_active BOOLEAN NOT NULL DEFAULT TRUE,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_feature_catalog_key(feature_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ui_feature_mappings (
  id CHAR(36) NOT NULL, feature_key VARCHAR(80) NOT NULL,
  platform VARCHAR(16) NOT NULL, route_key VARCHAR(160) NOT NULL,
  menu_group VARCHAR(100) NULL, menu_label VARCHAR(120) NOT NULL,
  icon_key VARCHAR(80) NULL, component_key VARCHAR(160) NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  visibility_rule JSON NULL, is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_ui_feature_platform_route(feature_key,platform,route_key),
  CONSTRAINT fk_ui_feature_catalog FOREIGN KEY(feature_key) REFERENCES feature_catalog(feature_key),
  CONSTRAINT chk_ui_feature_platform CHECK(platform IN ('WEB','ANDROID','BOTH'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE plans (
  id CHAR(36) NOT NULL, plan_key VARCHAR(48) NOT NULL, plan_name VARCHAR(120) NOT NULL,
  description VARCHAR(500) NULL, billing_interval VARCHAR(16) NOT NULL,
  currency CHAR(3) NOT NULL, price_minor BIGINT UNSIGNED NOT NULL DEFAULT 0,
  trial_days SMALLINT UNSIGNED NOT NULL DEFAULT 0, max_businesses SMALLINT UNSIGNED NULL,
  max_branches SMALLINT UNSIGNED NULL, max_members SMALLINT UNSIGNED NULL,
  is_public BOOLEAN NOT NULL DEFAULT TRUE, is_active BOOLEAN NOT NULL DEFAULT TRUE,
  effective_from DATETIME(6) NOT NULL, effective_until DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL, updated_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_plans_key(plan_key),
  CONSTRAINT chk_plan_interval CHECK(billing_interval IN ('MONTHLY','QUARTERLY','YEARLY','LIFETIME','NONE')),
  CONSTRAINT chk_plan_currency CHECK(currency REGEXP '^[A-Z]{3}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE plan_features (
  id CHAR(36) NOT NULL, plan_id CHAR(36) NOT NULL, feature_key VARCHAR(80) NOT NULL,
  enabled BOOLEAN NOT NULL DEFAULT TRUE, quota_limit BIGINT UNSIGNED NULL,
  quota_period VARCHAR(16) NULL, configuration JSON NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_plan_feature(plan_id,feature_key),
  CONSTRAINT fk_plan_feature_plan FOREIGN KEY(plan_id) REFERENCES plans(id),
  CONSTRAINT fk_plan_feature_catalog FOREIGN KEY(feature_key) REFERENCES feature_catalog(feature_key),
  CONSTRAINT chk_plan_feature_period CHECK(quota_period IS NULL OR quota_period IN ('DAY','MONTH','YEAR','LIFETIME'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE workspace_plan_assignments (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, plan_id CHAR(36) NOT NULL,
  assigned_by CHAR(36) NULL, assignment_source VARCHAR(24) NOT NULL,
  status VARCHAR(20) NOT NULL, starts_at DATETIME(6) NOT NULL, ends_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_workspace_plan_ws_id(workspace_id,id),
  KEY ix_workspace_plan_active(workspace_id,status,starts_at,ends_at),
  CONSTRAINT fk_workspace_plan_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_workspace_plan_plan FOREIGN KEY(plan_id) REFERENCES plans(id),
  CONSTRAINT fk_workspace_plan_actor FOREIGN KEY(assigned_by) REFERENCES users(id),
  CONSTRAINT chk_workspace_plan_source CHECK(assignment_source IN ('SELF_SERVE','ADMIN_GRANT','TRIAL','MIGRATION')),
  CONSTRAINT chk_workspace_plan_status CHECK(status IN ('SCHEDULED','ACTIVE','CANCELLED','EXPIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_feature_overrides (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  feature_key VARCHAR(80) NOT NULL, enabled BOOLEAN NOT NULL,
  quota_limit BIGINT UNSIGNED NULL, reason VARCHAR(240) NOT NULL,
  valid_from DATETIME(6) NOT NULL, valid_until DATETIME(6) NULL,
  granted_by CHAR(36) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_business_feature_override(workspace_id,business_id,feature_key,valid_from),
  CONSTRAINT fk_business_feature_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_business_feature_catalog FOREIGN KEY(feature_key) REFERENCES feature_catalog(feature_key),
  CONSTRAINT fk_business_feature_actor FOREIGN KEY(granted_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_feature_access (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL, feature_key VARCHAR(80) NOT NULL,
  access_state VARCHAR(20) NOT NULL, source_type VARCHAR(24) NOT NULL,
  source_id CHAR(36) NULL, valid_from DATETIME(6) NOT NULL, valid_until DATETIME(6) NULL,
  evaluated_at DATETIME(6) NOT NULL, policy_version VARCHAR(40) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_user_feature_access(workspace_id,user_id,business_id,feature_key),
  CONSTRAINT fk_user_feature_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_user_feature_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_user_feature_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_user_feature_catalog FOREIGN KEY(feature_key) REFERENCES feature_catalog(feature_key),
  CONSTRAINT chk_user_feature_state CHECK(access_state IN ('ENABLED','LOCKED','SUSPENDED','EXPIRED')),
  CONSTRAINT chk_user_feature_source CHECK(source_type IN ('PLAN','ROLE','OVERRIDE','TRIAL','ADMIN_GRANT'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE auth_otp_challenges (
  id CHAR(36) NOT NULL, user_id CHAR(36) NULL, email_lookup_hash BINARY(32) NOT NULL,
  purpose VARCHAR(24) NOT NULL, otp_hash BINARY(32) NOT NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0, max_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 5,
  expires_at DATETIME(6) NOT NULL, consumed_at DATETIME(6) NULL,
  request_ip_hash BINARY(32) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), KEY ix_otp_lookup(email_lookup_hash,purpose,expires_at),
  CONSTRAINT fk_otp_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT chk_otp_purpose CHECK(purpose IN ('SIGNUP_VERIFY','LOGIN','PASSWORD_RESET','EMAIL_CHANGE','STEP_UP'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE auth_events (
  id CHAR(36) NOT NULL, user_id CHAR(36) NULL, session_id CHAR(36) NULL,
  event_type VARCHAR(32) NOT NULL, occurred_at DATETIME(6) NOT NULL,
  outcome VARCHAR(16) NOT NULL, reason_code VARCHAR(64) NULL,
  ip_prefix_hash BINARY(32) NULL, user_agent_hash BINARY(32) NULL,
  request_id VARCHAR(100) NULL, metadata_safe JSON NULL,
  PRIMARY KEY(id), KEY ix_auth_event_user_time(user_id,occurred_at),
  KEY ix_auth_event_session(session_id,occurred_at),
  CONSTRAINT fk_auth_event_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_auth_event_session FOREIGN KEY(session_id) REFERENCES user_sessions(id),
  CONSTRAINT chk_auth_event_type CHECK(event_type IN ('LOGIN','LOGOUT','LOGIN_FAILED','SESSION_REVOKED','PASSWORD_CHANGED','OTP_SENT','OTP_VERIFIED','MFA_CHALLENGE','MFA_FAILED')),
  CONSTRAINT chk_auth_event_outcome CHECK(outcome IN ('SUCCESS','FAILURE','DENIED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_activity_events (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NULL, business_id CHAR(36) NULL,
  user_id CHAR(36) NOT NULL, session_id CHAR(36) NULL,
  event_key VARCHAR(120) NOT NULL, event_category VARCHAR(48) NOT NULL,
  entity_type VARCHAR(80) NULL, entity_id CHAR(36) NULL,
  occurred_at DATETIME(6) NOT NULL, request_id VARCHAR(100) NULL,
  metadata_safe JSON NULL,
  PRIMARY KEY(id), KEY ix_activity_user_time(user_id,occurred_at),
  KEY ix_activity_tenant_time(workspace_id,business_id,occurred_at),
  CONSTRAINT fk_activity_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_activity_session FOREIGN KEY(session_id) REFERENCES user_sessions(id),
  CONSTRAINT fk_activity_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_activity_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE application_error_logs (
  id CHAR(36) NOT NULL, occurred_at DATETIME(6) NOT NULL,
  environment_key VARCHAR(24) NOT NULL, severity VARCHAR(16) NOT NULL,
  error_code VARCHAR(100) NOT NULL, exception_class VARCHAR(240) NULL,
  message_redacted VARCHAR(1000) NOT NULL, stack_fingerprint BINARY(32) NULL,
  request_id VARCHAR(100) NULL, user_id CHAR(36) NULL,
  workspace_id CHAR(36) NULL, business_id CHAR(36) NULL,
  route_key VARCHAR(160) NULL, release_version VARCHAR(80) NULL,
  resolved_at DATETIME(6) NULL, resolution_note VARCHAR(500) NULL,
  PRIMARY KEY(id), KEY ix_error_time_severity(occurred_at,severity),
  KEY ix_error_fingerprint(stack_fingerprint,occurred_at),
  CONSTRAINT fk_error_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_error_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_error_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT chk_error_severity CHECK(severity IN ('DEBUG','INFO','WARNING','ERROR','CRITICAL'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE email_messages (
  id CHAR(36) NOT NULL, user_id CHAR(36) NULL, workspace_id CHAR(36) NULL,
  template_key VARCHAR(120) NOT NULL, recipient_ciphertext VARBINARY(512) NOT NULL,
  recipient_lookup_hash BINARY(32) NULL, subject VARCHAR(240) NOT NULL,
  payload_safe JSON NULL, provider_key VARCHAR(48) NULL, provider_message_ref VARCHAR(200) NULL,
  status VARCHAR(20) NOT NULL, attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  scheduled_at DATETIME(6) NOT NULL, sent_at DATETIME(6) NULL,
  last_error_code VARCHAR(100) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), KEY ix_email_queue(status,scheduled_at),
  CONSTRAINT fk_email_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_email_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT chk_email_status CHECK(status IN ('QUEUED','SENDING','SENT','FAILED','BOUNCED','CANCELLED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE in_app_notifications (
  id CHAR(36) NOT NULL, user_id CHAR(36) NOT NULL,
  workspace_id CHAR(36) NULL, business_id CHAR(36) NULL,
  notification_key VARCHAR(120) NOT NULL, title VARCHAR(200) NOT NULL,
  body_safe VARCHAR(1000) NOT NULL, action_route VARCHAR(160) NULL,
  read_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), KEY ix_notification_inbox(user_id,read_at,created_at),
  CONSTRAINT fk_notification_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_notification_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_notification_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Versioned system prompts and user-authored prompts. Store secrets/PII out of prompt bodies; version and audit every change.
CREATE TABLE prompt_templates (
  id CHAR(36) NOT NULL, prompt_key VARCHAR(120) NOT NULL,
  prompt_name VARCHAR(180) NOT NULL, prompt_scope VARCHAR(16) NOT NULL,
  owner_user_id CHAR(36) NULL, workspace_id CHAR(36) NULL,
  version_no INT UNSIGNED NOT NULL, prompt_body MEDIUMTEXT NOT NULL,
  input_schema JSON NULL, output_schema JSON NULL,
  model_policy_key VARCHAR(80) NULL, safety_policy_version VARCHAR(40) NOT NULL,
  status VARCHAR(16) NOT NULL, created_at DATETIME(6) NOT NULL,
  created_by CHAR(36) NULL, approved_by CHAR(36) NULL, approved_at DATETIME(6) NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_prompt_version(prompt_key,version_no,workspace_id,owner_user_id),
  KEY ix_prompt_scope_status(prompt_scope,status),
  CONSTRAINT fk_prompt_owner FOREIGN KEY(owner_user_id) REFERENCES users(id),
  CONSTRAINT fk_prompt_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_prompt_creator FOREIGN KEY(created_by) REFERENCES users(id),
  CONSTRAINT fk_prompt_approver FOREIGN KEY(approved_by) REFERENCES users(id),
  CONSTRAINT chk_prompt_scope CHECK(prompt_scope IN ('SYSTEM','WORKSPACE','USER')),
  CONSTRAINT chk_prompt_status CHECK(status IN ('DRAFT','REVIEW','APPROVED','ACTIVE','RETIRED','REJECTED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE feature_prompt_mappings (
  id CHAR(36) NOT NULL, feature_key VARCHAR(80) NOT NULL,
  prompt_template_id CHAR(36) NOT NULL, prompt_version_no INT UNSIGNED NOT NULL,
  task_key VARCHAR(100) NOT NULL, priority SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  required_data_schema JSON NULL, model_policy_override VARCHAR(80) NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE, effective_from DATETIME(6) NOT NULL,
  effective_until DATETIME(6) NULL, created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_feature_prompt_task(feature_key,task_key,prompt_template_id,prompt_version_no),
  CONSTRAINT fk_feature_prompt_feature FOREIGN KEY(feature_key) REFERENCES feature_catalog(feature_key),
  CONSTRAINT fk_feature_prompt_template FOREIGN KEY(prompt_template_id) REFERENCES prompt_templates(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE prompt_execution_logs (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NULL, business_id CHAR(36) NULL,
  user_id CHAR(36) NULL, feature_key VARCHAR(80) NOT NULL,
  prompt_template_id CHAR(36) NOT NULL, prompt_version_no INT UNSIGNED NOT NULL,
  model_key VARCHAR(80) NULL, input_hash BINARY(32) NOT NULL,
  output_hash BINARY(32) NULL, status VARCHAR(20) NOT NULL,
  latency_ms INT UNSIGNED NULL, token_input INT UNSIGNED NULL, token_output INT UNSIGNED NULL,
  occurred_at DATETIME(6) NOT NULL, error_code VARCHAR(100) NULL,
  PRIMARY KEY(id), KEY ix_prompt_execution_feature(workspace_id,feature_key,occurred_at),
  CONSTRAINT fk_prompt_exec_workspace FOREIGN KEY(workspace_id) REFERENCES workspaces(id),
  CONSTRAINT fk_prompt_exec_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_prompt_exec_user FOREIGN KEY(user_id) REFERENCES users(id),
  CONSTRAINT fk_prompt_exec_feature FOREIGN KEY(feature_key) REFERENCES feature_catalog(feature_key),
  CONSTRAINT fk_prompt_exec_template FOREIGN KEY(prompt_template_id) REFERENCES prompt_templates(id),
  CONSTRAINT chk_prompt_exec_status CHECK(status IN ('SUCCESS','FAILED','ABSTAINED','BLOCKED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- No raw OTPs, passwords, access/refresh tokens, full IPs, full user-agent strings, prompts containing PII,
-- invoice contents, stack traces with secrets or provider credentials may be stored in event/error tables.

-- Optional business-specific plan assignment. If absent, the workspace plan is inherited.
-- A business assignment overrides the workspace default for that business only.
CREATE TABLE business_plan_assignments (
  id CHAR(36) NOT NULL, workspace_id CHAR(36) NOT NULL, business_id CHAR(36) NOT NULL,
  plan_id CHAR(36) NOT NULL, assigned_by CHAR(36) NULL,
  assignment_source VARCHAR(24) NOT NULL, status VARCHAR(20) NOT NULL,
  starts_at DATETIME(6) NOT NULL, ends_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  PRIMARY KEY(id), UNIQUE KEY uq_business_plan_ws_id(workspace_id,id),
  KEY ix_business_plan_active(workspace_id,business_id,status,starts_at,ends_at),
  CONSTRAINT fk_business_plan_business FOREIGN KEY(workspace_id,business_id) REFERENCES businesses(workspace_id,id),
  CONSTRAINT fk_business_plan_plan FOREIGN KEY(plan_id) REFERENCES plans(id),
  CONSTRAINT fk_business_plan_actor FOREIGN KEY(assigned_by) REFERENCES users(id),
  CONSTRAINT chk_business_plan_source CHECK(assignment_source IN ('SELF_SERVE','ADMIN_GRANT','TRIAL','MIGRATION')),
  CONSTRAINT chk_business_plan_status CHECK(status IN ('SCHEDULED','ACTIVE','CANCELLED','EXPIRED'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
