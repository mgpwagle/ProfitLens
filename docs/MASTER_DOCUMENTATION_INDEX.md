# ProfitLens Documentation Index

This is the single entry point for maintained project documentation. Keep canonical requirements, product specifications, architecture/design references, operational runbooks and setup guides. Do not create new status logs or duplicate planning documents; update the master pending-work register instead.

## Product requirements and specifications
- [Business Requirements Document](BRD_v1.1.md)
- [Account, business, feature and prompt requirements](requirements/ACCOUNT_BUSINESS_FEATURE_PROMPT_REQUIREMENTS_v1.md)
- [Implementation Plan](IMPLEMENTATION_PLAN_v1.1.md)
- [F6 Product Profitability](F6_PRODUCT_PROFITABILITY_SPEC.md)
- [F7 Expense Leak Detector](F7_EXPENSE_LEAK_DETECTOR.md)
- [F8 Customer Complaint Analysis](F8_CUSTOMER_COMPLAINT_ANALYSIS.md)
- [F9 Smart Purchasing Assistant](F9_SMART_PURCHASING_ASSISTANT.md)
- [F10 AI Business Decision Assistant](F10_AI_BUSINESS_DECISION_ASSISTANT.md)

## Architecture and design
- [Architecture index](architecture/README.md)
- [Architecture blueprint](architecture/G2_ARCHITECTURE_BLUEPRINT_v1.md)
- [Database physical design](architecture/G2_DATABASE_PHYSICAL_DESIGN_v1.md)
- [Data model / ERD](architecture/G2_DATA_MODEL_ERD_v1.md)
- [API contracts](architecture/G2_API_CONTRACTS_v1.md)
- [API schemas](architecture/G2_API_SCHEMAS_v1.md)
- [Catalogue and supplier-price API contract](architecture/API_CATALOGUE_AND_SUPPLIER_PRICE_CONTRACT_v1.md)
- [Ledger invariants](architecture/G2_LEDGER_INVARIANTS_v1.md)
- [Transactional invariants and tests](architecture/G2_TRANSACTIONAL_INVARIANTS_AND_TESTS_v2.md)
- [Security and tenancy](architecture/G2_SECURITY_TENANCY_v1.md)
- [Threat model and test matrix](architecture/G2_THREAT_MODEL_AND_TEST_MATRIX_v1.md)
- [Privacy data inventory](architecture/G2_PRIVACY_DATA_INVENTORY_v1.md)
- [Provider abstraction contract](architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md)
- [Document extraction provider contract](DOCUMENT_EXTRACTION_PROVIDER_CONTRACT.md)
- [Outbox/inbox contract](architecture/G2_OUTBOX_INBOX_CONTRACT_v1.md)
- [State machines and sequences](architecture/G2_STATE_MACHINES_AND_SEQUENCES_v1.md)
- [Workspace lifecycle](architecture/G2_WORKSPACE_LIFECYCLE_v1.md)
- [OCR evaluation protocol](architecture/G2_OCR_EVALUATION_PROTOCOL_v1.md)
- [Metric registry and traceability](architecture/G2_METRIC_REGISTRY_AND_TRACEABILITY_v1.md)
- [Capacity and operations design](architecture/G2_CAPACITY_AND_OPERATIONS_v1.md)
- [Workload/SLO model](architecture/G2_WORKLOAD_SLO_MODEL_v1.md)
- [Architecture decision records](decisions/README.md)

## Engineering and operations
- [API conventions](api/API_CONVENTIONS_v1.md)
- [Authorization matrix](security/G3_B03_AUTHORIZATION_MATRIX.md)
- [BO/repository layer rules](../services/api/docs/architecture/BO_REPOSITORY_LAYER.md)
- [Table/BO/feature BO architecture](../services/api/docs/architecture/TABLE_BO_FEATURE_BO_ARCHITECTURE.md)
- [File storage operations](operations/FILE_STORAGE_OPERATIONS.md)
- [Private file storage](operations/PRIVATE_FILE_STORAGE.md)
- [MySQL backup and restore](operations/MYSQL_BACKUP_RESTORE.md)
- [Observability](operations/OBSERVABILITY.md)
- [Queue operations](operations/QUEUE_OPERATIONS.md)
- [Master pending-work register](MASTER_PENDING_WORK_REGISTER_v1.0.md)

## Setup and entry points
- [Repository README](../README.md)
- [Developer setup](../SETUP.md)
- [API README](../services/api/README.md)
- [Mobile app README](../apps/mobile/README.md)
- [Clickable prototype README](mockui/README.md)

## Documentation rules
1. Update an existing canonical document instead of creating another version or progress log.
2. Record open work in the master pending-work register.
3. Keep requirements, design contracts and runbooks; remove superseded reviews, duplicate plans and historical execution logs.
4. A task is complete only with code, test and CI evidence.
