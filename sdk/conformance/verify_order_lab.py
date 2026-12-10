"""Validate the separate synthetic write contract and its result states."""
from jsonschema import Draft202012Validator
from verify import ROOT, load


def main():
    lab = load(ROOT / "contracts" / "simulation" / "v1" / "openapi.json")
    live_like = load(ROOT / "contracts" / "v1" / "openapi.json")
    assert set(lab["paths"]).isdisjoint(live_like["paths"])
    assert all(set(methods) == {"get"} for methods in live_like["paths"].values())
    schemas = lab["components"]["schemas"]
    for schema in schemas.values():
        Draft202012Validator.check_schema(schema)
    pending = {"status": "unknown", "reason": "reconcile_required"}
    empty = {"status": "no_local_record"}
    submit = Draft202012Validator(schemas["SubmissionResult"])
    reconcile = Draft202012Validator(schemas["ReconciliationResult"])
    for validator in (submit, reconcile):
        validator.validate(pending)
        validator.validate({"status": "accepted", "document": "SIM-" + "a" * 16})
        assert not validator.is_valid({"status": "accepted", "document": "ERP-1"})
        assert not validator.is_valid({**pending, "document": "SIM-" + "a" * 16})
    assert reconcile.is_valid(empty) and not submit.is_valid(empty)
    request = Draft202012Validator(schemas["SyntheticOrder"])
    order = {"reference": "REF-1", "sku": "DEMO-SKU", "quantity": 1, "warehouse": "W1"}
    request.validate(order)
    assert not request.is_valid({**order, "dealer": "demo-b"})
    assert not request.is_valid({**order, "scenario": "lost-response"})
    print("PASS isolated synthetic write contract, request scope and uncertain outcomes")


if __name__ == "__main__":
    main()
