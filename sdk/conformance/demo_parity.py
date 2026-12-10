"""Run the same synthetic business scenarios through each native example."""
import argparse
from contextlib import ExitStack
import json
import os
from pathlib import Path
import sqlite3
import subprocess
from tempfile import TemporaryDirectory

from node_panel_e2e import ROOT, free_port, listening

CLIENTS = {
    "php": ["php", "sdk/php/examples/standalone/bin/gateway"],
    "laravel": ["php", "sdk/laravel/test-app/artisan", "netsis:demo"],
    "node-js": ["node", "sdk/node/examples/node-js/demo.mjs"],
    "node-ts": ["node", "sdk/node/examples/node-ts/demo.mts"],
    "ruby": ["ruby", "sdk/ruby/examples/demo.rb"],
    "go": [],
    "rust": [],
}

FROM, TO = "2026-12-01", "2026-12-10"
SKU = "DEMO-SKU"


def php_server(port, router):
    public = ROOT / router / "public"
    host = f"127.0.0.1:{port}"
    return ["php", "-S", host, "-t", str(public), f"{router}/router.php"]


def run_case(runtime, cli, scratch, show_results):
    ports = set()
    while len(ports) < 3:
        ports.add(free_port())
    fixture, gateway, lab = ports
    fixture_url = f"http://127.0.0.1:{fixture}"
    erp = scratch / "erp.sqlite"
    state = scratch / "state"
    state.mkdir()
    env = {**os.environ, "NETOPENX_GATEWAY_URL": f"http://127.0.0.1:{gateway}",
           "NETOPENX_GATEWAY_TOKEN": "demo-a", "NETOPENX_ORDER_LAB_URL": f"http://127.0.0.1:{lab}",
           "NETOPENX_ORDER_LAB_TOKEN": "demo-a"}

    def call(*args, dealer="demo-a"):
        child_env = {**env, "NETOPENX_GATEWAY_TOKEN": dealer, "NETOPENX_ORDER_LAB_TOKEN": dealer}
        result = subprocess.run([*cli, *args], check=False, cwd=ROOT, capture_output=True,
                                text=True, timeout=12, env=child_env)
        assert result.returncode == 0, (runtime, args, result.returncode, result.stdout, result.stderr)
        value = json.loads(result.stdout)
        if show_results:
            print(json.dumps({"runtime": runtime, "command": args, "result": value}, ensure_ascii=False), flush=True)
        return value

    with ExitStack() as stack:
        stack.enter_context(listening(["php", "-S", f"127.0.0.1:{fixture}", "sdk/php/tests/mock-router.php"],
                                      fixture, NETOPENX_MOCK_ORDER_DB=str(erp),
                                      NETOPENX_MOCK_TEST_LOST_REFERENCE="PARITY-LOST"))
        stack.enter_context(listening(php_server(gateway, "sdk/php/services/gateway"), gateway,
                                      NETOPENX_PREVIEW_FIXTURE_URL=fixture_url))
        stack.enter_context(listening(php_server(lab, "sdk/php/services/order-lab"), lab,
                                      NETOPENX_ORDER_LAB_ENABLED="1",
                                      NETOPENX_ORDER_LAB_FIXTURE_URL=fixture_url,
                                      NETOPENX_ORDER_LAB_STATE_DIR=str(state)))

        assert call("health") == {"status": "ok", "component": "gateway"}
        item = call("catalog", SKU)
        assert item["sku"] == SKU and item["active"] and item["attributes"], item
        assert call("stock", SKU, "EXACT")["available_quantity"] == "9007199254740993.001"
        assert call("stock", SKU, "W1")["available_quantity"] == "0.000"
        assert call("price", SKU, "1")["unit_price_minor"] == "120000"
        assert call("price", SKU, "10")["unit_price_minor"] == "110000"
        orders = call("orders", FROM, TO, "all")
        assert [row["reference"] for row in orders["orders"]] == ["B2B-A-002", "B2B-A-001"]
        pending = call("orders", FROM, TO, "pending")
        assert [(r["reference"], r["erp_approval"]) for r in pending["orders"]] == [
            ("B2B-A-002", "not_submitted"),
        ]
        assert call("orders", FROM, TO, "pending", dealer="demo-b") == {"orders": []}
        ledger = call("insights", FROM, TO, "TRY")
        assert ledger["closing_minor"] == "950000" and len(ledger["movements"]) == 6
        assert ledger["open_documents"] == [
            {"document": "INV-A-FUTURE", "due_date": "2026-12-20", "open_minor": "600000"},
        ]
        assert [(p["sku"], p["net_base_milli"]) for p in ledger["top_products"]] == [
            (SKU, "9500"), ("DEMO-BOLT", "5000"), ("DEMO-NUT", "5000"),
        ]
        assert call("profile")["account_code"] == "CARI-A"
        assert call("profile", dealer="demo-b")["account_code"] == "CARI-B"
        for qty, expected in (("3", "eligible"), ("5", "denied")):
            preview = call("credit-preview", SKU, qty, "W1")
            assert preview["status"] == expected and preview["write_authorized"] is False
        review = call("credit-preview", SKU, "3", "W1", dealer="demo-b")
        assert review["status"] == "review_required" and review["write_authorized"] is False
        stale = call("credit-preview", SKU, "1", "STALE")
        assert stale["status"] == "indeterminate" and stale["write_authorized"] is False
        # A preview never opens the write fixture. A denied submission leaves no document.
        assert not erp.exists()
        denied = call("submit", "PARITY-DENIED", SKU, "5", "W1")
        assert denied == {"status": "denied", "reason": "credit_limit_exceeded"}, denied
        normal = call("submit", "PARITY-FIRST", SKU, "1", "W1")
        assert normal["status"] == "accepted" and normal["document"].startswith("SIM-"), normal
        assert call("submit", "PARITY-FIRST", SKU, "1", "W1") == normal
        assert call("submit", "PARITY-FIRST", SKU, "2", "W1")["status"] == "conflict"
        assert call("reconcile", "PARITY-FIRST", dealer="demo-b") == {"status": "no_local_record"}
        lost = call("submit", "PARITY-LOST", SKU, "1", "W1")
        assert lost == {"status": "unknown", "reason": "reconcile_required"}, lost
        recovered = call("reconcile", "PARITY-LOST")
        assert recovered["status"] == "accepted" and recovered["document"] != normal["document"]
        with sqlite3.connect(erp) as db:
            dispatches = db.execute(
                "SELECT reference, count(*) FROM writes GROUP BY reference ORDER BY reference"
            ).fetchall()
            documents = db.execute(
                "SELECT reference, outcome, document FROM orders ORDER BY reference"
            ).fetchall()
        assert dispatches == [("PARITY-DENIED", 1), ("PARITY-FIRST", 1), ("PARITY-LOST", 1)], dispatches
        assert documents == [
            ("PARITY-DENIED", "denied", None),
            ("PARITY-FIRST", "accepted", normal["document"]),
            ("PARITY-LOST", "accepted", recovered["document"]),
        ], documents
    print(f"PASS {runtime}: catalog, stock, price, five dealer reads, profile, credit, order and reconciliation", flush=True)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("runtime", nargs="+", choices=[*CLIENTS, "all"])
    parser.add_argument("--show-results", action="store_true", help="print each synthetic response as JSON")
    options = parser.parse_args()
    names = options.runtime
    if "all" in names and names != ["all"]:
        parser.error("choose all or specific runtimes")
    names = list(CLIENTS) if names == ["all"] else names
    with TemporaryDirectory(prefix="netopenx-demo-") as temp:
        root = Path(temp)
        suffix = ".exe" if os.name == "nt" else ""
        for name in dict.fromkeys(names):
            cli = CLIENTS[name]
            if name == "go":
                binary = root / ("go-demo" + suffix)
                subprocess.run(["go", "build", "-buildvcs=false", "-o", str(binary), "./examples/synthetic"],
                               cwd=ROOT / "sdk/go", check=True, timeout=180)
                cli = [str(binary)]
            elif name == "rust":
                target = root / "rust-build"
                subprocess.run(["cargo", "build", "--locked", "--example", "parity",
                                "--manifest-path", "sdk/rust/Cargo.toml", "--target-dir", str(target)],
                               cwd=ROOT, check=True, timeout=180)
                cli = [str(target / "debug/examples" / ("parity" + suffix))]
            scratch = root / name
            scratch.mkdir()
            run_case(name, cli, scratch, options.show_results)


if __name__ == "__main__":
    main()
