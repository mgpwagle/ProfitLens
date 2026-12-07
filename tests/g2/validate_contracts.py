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


# Small executable reference evaluator used by policy regression tests.
# Production Laravel middleware/policies must implement the same fail-closed rules.
def authorize(binding, actor=None, resource=None):
    if binding is None:
        return False
    resource = resource or {}
    roles = binding.get("roles", [])
    scope = binding.get("scope")
    if binding.get("default_effect") != "DENY":
        return False
    if scope == "PUBLIC":
        return True
    if actor is None or not actor.get("authenticated"):
        return False
    if scope == "USER_SELF":
        return actor.get("user_id") == resource.get("owner_user_id")
    if scope == "AUTHENTICATED_USER":
        return True
    if not actor.get("active_membership"):
        return False
    if actor.get("role") not in roles:
        return False
    if scope in {"BUSINESS_BRANCH", "BUSINESS_FINANCIAL"}:
        if resource.get("workspace_id") != actor.get("workspace_id"):
            return False
        if resource.get("business_id") not in actor.get("business_ids", []):
            return False
        branch = resource.get("branch_id")
        if branch is not None and branch not in actor.get("branch_ids", []):
            return False
    elif scope == "WORKSPACE" and resource.get("workspace_id") not in (None, actor.get("workspace_id")):
        return False
    return True

def binding_for(op_id):
    return by_id.get(op_id)

owner = {"authenticated": True, "active_membership": True, "role": "owner",
         "user_id": "u1", "workspace_id": "w1", "business_ids": ["b1"], "branch_ids": ["br1"]}
viewer = {**owner, "role": "viewer"}
operator = {**owner, "role": "inventory_operator"}
accountant = {**owner, "role": "accountant"}
resource = {"workspace_id": "w1", "business_id": "b1", "branch_id": "br1"}

assert authorize(binding_for("register"), None), "public registration must be available"
assert authorize(binding_for("getInsight"), viewer, resource), "viewer insight read should be allowed"
assert not authorize(binding_for("createUploadIntent"), viewer, resource), "viewer upload must be denied"
assert authorize(binding_for("createFulfilment"), operator, resource), "inventory operator fulfilment should be allowed"
assert not authorize(binding_for("createFulfilment"), {**operator, "branch_ids": []}, resource), "unassigned branch must be denied"
assert authorize(binding_for("createPayment"), accountant, resource), "accountant payment action should be allowed"
assert not authorize(binding_for("createPayment"), viewer, resource), "viewer payment action must be denied"
assert not authorize(binding_for("createPayment"), {**accountant, "workspace_id": "w2"}, resource), "cross-workspace access must be denied"
assert authorize(binding_for("listSessions"), owner, {"owner_user_id": "u1"}), "self session access should be allowed"
assert not authorize(binding_for("listSessions"), owner, {"owner_user_id": "u2"}), "other user's session must be denied"
assert not authorize(None, owner, resource), "unknown operation must be denied"

print("PASS: deny-by-default role, membership, self and tenant-scope reference policy cases.")
