from pathlib import Path
import sys
import yaml
from openapi_spec_validator import validate_spec

ROOT = Path(__file__).resolve().parents[2]
api_path = ROOT / "docs/architecture/openapi-v1.yaml"
rbac_path = ROOT / "docs/architecture/G2_RBAC_PERMISSION_MATRIX_v1.yaml"

api = yaml.safe_load(api_path.read_text(encoding="utf-8"))
rbac = yaml.safe_load(rbac_path.read_text(encoding="utf-8"))
validate_spec(api)

operations = {}
for path, path_item in api.get("paths", {}).items():
    if not isinstance(path_item, dict):
        continue
    for method in ("get", "post", "put", "patch", "delete", "options", "head"):
        operation = path_item.get(method)
        if not isinstance(operation, dict) or "operationId" not in operation:
            continue
        op_id = operation["operationId"]
        if op_id in operations:
            raise AssertionError(f"duplicate OpenAPI operationId: {op_id}")
        operations[op_id] = (method.upper(), path)

bindings = rbac.get("operation_bindings", [])
by_id = {}
for binding in bindings:
    op_id = binding.get("operation_id")
    if not op_id or op_id in by_id:
        raise AssertionError(f"missing or duplicate RBAC operation_id: {op_id}")
    by_id[op_id] = binding

missing = sorted(set(operations) - set(by_id))
extra = sorted(set(by_id) - set(operations))
if missing or extra:
    raise AssertionError(f"RBAC/OpenAPI mismatch missing={missing} extra={extra}")

allowed_roles = {"owner", "admin", "manager", "accountant", "inventory_operator", "viewer", "SELF", "AUTHENTICATED_USER"}
for op_id, (method, path) in operations.items():
    binding = by_id[op_id]
    if (binding.get("method"), binding.get("path")) != (method, path):
        raise AssertionError(f"route mismatch for {op_id}")
    if not binding.get("action") or binding.get("default_effect") != "DENY":
        raise AssertionError(f"binding must have explicit action and DENY default: {op_id}")
    if not binding.get("scope") or not isinstance(binding.get("roles"), list):
        raise AssertionError(f"binding missing scope/roles list: {op_id}")
    unknown = set(binding["roles"]) - allowed_roles
    if unknown:
        raise AssertionError(f"unknown roles for {op_id}: {sorted(unknown)}")
    if any("*" in str(route) for action in rbac.get("actions", []) for route in action.get("endpoints", [])):
        raise AssertionError("wildcard endpoint remains in legacy action map")

public_paths = {"/auth/register", "/auth/verify-email", "/auth/login",
                "/auth/password-reset/request", "/auth/password-reset/complete",
                "/auth/mobile/refresh", "/auth/mfa/challenge", "/auth/email-change/confirm"}
for op_id, (method, path) in operations.items():
    binding = by_id[op_id]
    if path in public_paths and binding["scope"] != "PUBLIC":
        raise AssertionError(f"public auth route incorrectly scoped: {op_id}")
    if path.startswith("/workspaces/") and binding["scope"] == "PUBLIC":
        raise AssertionError(f"workspace route cannot be public: {op_id}")

print(f"PASS: OpenAPI valid; {len(operations)} unique operations have exact fail-closed RBAC bindings.")
