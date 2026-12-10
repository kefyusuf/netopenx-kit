"""Validate M0 examples against the repository's OpenAPI response schemas."""
import copy
import json
import re
from pathlib import Path

from jsonschema import Draft202012Validator, FormatChecker

ROOT = Path(__file__).resolve().parents[2]
CONTRACT = ROOT / "contracts" / "v1"


def load(path):
    return json.loads(path.read_text(encoding="utf-8"))


def check(condition, label):
    if not condition:
        raise AssertionError(label)


def run():
    spec = load(CONTRACT / "openapi.json")
    schemas = spec["components"]["schemas"]
    names = {"health", "stock", "scopeDenied", "unknownStock", "exactQuantity"}
    cases = load(CONTRACT / "examples.json")
    check({case["id"] for case in cases} == names and len(cases) == len(names), "exact M0 case set")
    expected_status = {"health": 200, "stock": 200, "scopeDenied": 404, "unknownStock": 503, "exactQuantity": 200}
    failures = {"scopeDenied": "not_found", "unknownStock": "upstream_unavailable"}

    def resolve(ref):
        prefix = "#/components/schemas/"
        check(ref.startswith(prefix), "only internal schema references are supported")
        return schemas[ref.removeprefix(prefix)]

    for schema in schemas.values():
        Draft202012Validator.check_schema(schema)
    for template, methods in spec["paths"].items():
        for method, operation in methods.items():
            check(method == "get", "M0 must remain read-only")
            declared = {p["name"] for p in operation.get("parameters", [])}
            check(declared == set(re.findall(r"\{([^}]+)\}", template)), "path parameters must match")
            if template.startswith(("/v1/catalog", "/v1/dealer")):
                check(operation["security"] == [{"bearerAuth": []}], "private reads require authentication")
            for response in operation["responses"].values():
                resolve(response["content"]["application/json"]["schema"]["$ref"])
    orders = schemas["DealerOrders"]
    validator = Draft202012Validator(orders, format_checker=FormatChecker())
    pending = {"reference": "B2B-A-002", "date": "2026-12-10", "portal_approval": "pending",
               "erp_approval": "not_submitted", "fulfillment": "not_started"}
    validator.validate({"orders": [pending]})
    validator.validate({"orders": []})
    check(not validator.is_valid({"orders": [{**pending, "portal_approval": "not_submitted"}]}),
          "portal and ERP approval must remain independent")
    check(not validator.is_valid({"orders": [{**pending, "account_code": "CARI-A"}]}),
          "order summaries must not include internal scope metadata")
    finances = Draft202012Validator(schemas["DealerInsights"], format_checker=FormatChecker())
    sample = {"from": "2026-12-01", "to": "2026-12-10", "currency": "TRY",
              "opening_minor": "-1", "closing_minor": "9007199254740993", "movements": [],
              "total_open_minor": "0", "open_documents": [], "top_products": []}
    finances.validate(sample)
    check(not finances.is_valid({**sample, "closing_minor": 9007199254740993}),
          "money values must be exact strings")
    preview = Draft202012Validator(schemas["CreditPreview"])
    eligible = {"status": "eligible", "reason": "within_limit", "write_authorized": False,
                "policy_version": "demo-risk-v1", "currency": "TRY",
                "gross_minor": "432000", "available_credit_minor": "600000"}
    preview.validate(eligible)
    check(not preview.is_valid({**eligible, "write_authorized": True}),
          "an advisory result can never authorize writes")
    check(not preview.is_valid({**eligible, "reason": "insufficient_stock"}),
          "stock refusal cannot masquerade as eligible")
    for case in cases:
        ident = case["id"]
        op = spec["paths"][case["template"]]["get"]
        check(case["status"] == expected_status[ident], ident + " status")
        response = op["responses"][str(case["status"])]
        validator = Draft202012Validator(resolve(response["content"]["application/json"]["schema"]["$ref"]),
                                         format_checker=FormatChecker())
        validator.validate(case["response"])
        args = case.get("path", {})
        check(set(args) == {p["name"] for p in op.get("parameters", [])}, ident + " request shape")
        for p in op.get("parameters", []):
            Draft202012Validator(p["schema"]).validate(args[p["name"]])
        body = case["response"]
        if ident in failures:
            check(body["code"] == failures[ident], ident + " error code")
            bad = {**body, "available_quantity": "0.000"}
            check(not validator.is_valid(bad), ident + " error must not expose stock")
        if ident in {"stock", "exactQuantity"}:
            check(body["sku"] == args["sku"] and body["warehouse"] == args["warehouse"], ident + " identity")
            for value in [0, "-1.000", "1e3", "1.0000", "0.000\n", "00.001"]:
                bad = copy.deepcopy(body)
                bad["available_quantity"] = value
                check(not validator.is_valid(bad), ident + " invalid quantity " + repr(value))
            if ident == "exactQuantity":
                check(body["available_quantity"] == "9007199254740993.001", "preserve all digits")
        print("PASS", ident)


if __name__ == "__main__":
    run()
