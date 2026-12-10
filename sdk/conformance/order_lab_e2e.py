"""Verify synthetic writes and reconciliation against disposable SQLite files."""
import json
import os
import sqlite3
import subprocess
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.error import HTTPError
from urllib.request import Request, urlopen

from node_panel_e2e import ROOT, free_port, listening


def main():
    fixture, lab = free_port(), free_port()
    while lab == fixture:
        lab = free_port()
    url = f"http://127.0.0.1:{lab}"
    path = "/v1/simulation/orders"
    lab_cmd = ["php", "-S", f"127.0.0.1:{lab}", "-t",
               "sdk/php/services/order-lab/public", "sdk/php/services/order-lab/router.php"]

    def read(route=path, method="POST", order=None, token="demo-a", content_type="application/json"):
        headers = {"Content-Type": content_type}
        if token:
            headers["Authorization"] = f"Bearer {token}"
        req = Request(url + route, data=None if order is None else json.dumps(order).encode(),
                      headers=headers, method=method)
        try:
            with urlopen(req, timeout=7) as response:
                return response.status, json.load(response)
        except HTTPError as response:
            with response:
                return response.code, json.load(response)

    order = {"reference": "ORDER-NORMAL", "sku": "DEMO-SKU", "warehouse": "W1", "quantity": 1}
    with listening(["php", "-S", f"127.0.0.1:{lab}", "-t",
                    "sdk/php/services/gateway/public", "sdk/php/services/gateway/router.php"], lab):
        assert read(order=order)[0] == 405

    with listening(lab_cmd, lab, NETOPENX_ORDER_LAB_ENABLED=""):
        assert read(order=order) == (503, {"code": "upstream_unavailable"})

    with TemporaryDirectory() as tmp:
        tmp = Path(tmp)
        erp = tmp / "erp.sqlite"
        local = tmp / "local"
        local.mkdir()
        with listening(["php", "-S", f"127.0.0.1:{fixture}", "sdk/php/tests/mock-router.php"],
                       fixture, NETOPENX_MOCK_ORDER_DB=str(erp), NETOPENX_MOCK_TEST_LOST_REFERENCE="ORDER-LOST"):
            with listening(lab_cmd, lab, NETOPENX_ORDER_LAB_ENABLED="1",
                           NETOPENX_ORDER_LAB_FIXTURE_URL=f"http://127.0.0.1:{fixture}",
                           NETOPENX_ORDER_LAB_STATE_DIR=str(local)):
                assert read(order=order, token="")[0] == 401
                assert read(order=order, content_type="text/plain")[0] == 415
                assert read(order={**order, "dealer": "B"})[0] == 400
                assert read(order={**order, "quantity": "1"})[0] == 400
                assert read(order={**order, "warehouse": "A" * 4100})[0] == 413
                assert read(route=path + "?dealer=demo-b", order=order)[0] == 404
                assert not erp.exists() and not (local / "attempts.sqlite").exists()
                assert read(path + "/NO-ORDER", method="GET") == (200, {"status": "no_local_record"})

                def cli(*args):
                    r = subprocess.run(["node", "sdk/node/examples/order-lab/cli.mjs", *args],
                                       cwd=ROOT, check=True, capture_output=True, text=True, timeout=7,
                                       env={**os.environ, "NETOPENX_ORDER_LAB_URL": url,
                                            "NETOPENX_ORDER_LAB_TOKEN": "demo-a"})
                    return json.loads(r.stdout)

                first = cli("submit", "ORDER-NORMAL", "DEMO-SKU", "1", "W1")
                assert first["status"] == "accepted" and first["document"].startswith("SIM-")
                assert read(order=order) == (200, first)
                assert read(order={**order, "quantity": 2})[1]["status"] == "conflict"
                assert read(path + "/ORDER-NORMAL", method="GET", token="demo-b")[1] == {"status": "no_local_record"}
                assert cli("reconcile", "ORDER-NORMAL") == first

                lost = cli("submit", "ORDER-LOST", "DEMO-SKU", "1", "W1")
                assert lost == {"status": "unknown", "reason": "reconcile_required"}
                assert read(order={**order, "reference": "ORDER-LOST"}) == (200, lost)
                resolved = cli("reconcile", "ORDER-LOST")
                assert resolved["status"] == "accepted" and resolved["document"] != first["document"]

                db = sqlite3.connect(erp)
                try:
                    actual = db.execute("SELECT reference, COUNT(*) FROM writes GROUP BY reference ORDER BY reference").fetchall()
                    assert actual == [("ORDER-LOST", 1), ("ORDER-NORMAL", 1)], actual
                finally:
                    db.close()
                print("PASS: disabled by default, bounded JSON, dealer scopes, one lost write and read-only reconciliation")


if __name__ == "__main__":
    main()
