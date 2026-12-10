"""Exercise synthetic dealer statements, future documents and product ranking."""
import argparse
import json
import os
import subprocess

from node_panel_e2e import free_port, get, listening


def main(go_cli=None):
    upstream = free_port()
    panel = free_port()
    while upstream == panel:
        panel = free_port()
    endpoint = f"http://127.0.0.1:{upstream}"
    path = "/v1/dealer/insights/2026-12-01/2026-12-10"
    with listening(["php", "-S", f"127.0.0.1:{upstream}", "-t",
                    "sdk/php/services/gateway/public", "sdk/php/services/gateway/router.php"], upstream):
        def read(currency="TRY", token="demo-a", method="GET", prefix=path):
            headers = {"Authorization": f"Bearer {token}"} if token else {}
            status, _, body = get(upstream, prefix + "/" + currency, method=method, headers=headers)
            return status, json.loads(body)

        status, a = read()
        assert status == 200, (status, a)
        assert a["currency"] == "TRY" and a["closing_minor"] == "950000"
        assert a["opening_minor"] == "0" and len(a["movements"]) == 6
        assert a["movements"][1]["balance_minor"] == "600000"
        assert a["total_open_minor"] == "600000"
        assert a["open_documents"] == [
            {"document": "INV-A-FUTURE", "due_date": "2026-12-20", "open_minor": "600000"},
        ]
        assert [(x["sku"], x["net_base_milli"]) for x in a["top_products"]] == [
            ("DEMO-SKU", "9500"), ("DEMO-BOLT", "5000"), ("DEMO-NUT", "5000"),
        ]
        assert read("USD")[1]["closing_minor"] == "12345"
        b = read(token="demo-b")[1]
        assert b["open_documents"] == [] and b["total_open_minor"] == "0"
        assert b["top_products"][0]["sku"] == "DEMO-B-ONLY"
        assert "INV-A-" not in json.dumps(b) and "CARI-" not in json.dumps(a)
        assert read("GBP")[0] == 400
        assert read(token="")[0] == 401 and read(method="POST")[0] == 405
        assert read(prefix="/v1/dealer/insights/2026-12-11/2026-12-10")[0] == 400
        if go_cli:
            def go(*args):
                result = subprocess.run([go_cli, *args], check=True, capture_output=True, text=True, timeout=5,
                                        env={**os.environ, "NETOPENX_GATEWAY_URL": endpoint,
                                             "NETOPENX_GATEWAY_TOKEN": "demo-a"})
                return json.loads(result.stdout)

            for currency in ("TRY", "USD"):
                assert go("insights", "2026-12-01", "2026-12-10", currency) == read(currency)[1]
            status, _, body = get(upstream, "/v1/dealer/orders/2026-12-01/2026-12-10/pending",
                                  headers={"Authorization": "Bearer demo-a"})
            assert status == 200 and go("orders", "2026-12-01", "2026-12-10", "pending") == json.loads(body)
            print("PASS: Go CLI matches the order and insights gateway responses")
        print("PASS: exact scoped ledger, settlements, currencies, net quantities and stable ties")

        with listening(["node", "sdk/node/examples/dealer-panel/server.mjs"], panel,
                       NETOPENX_PANEL_PORT=str(panel), NETOPENX_GATEWAY_URL=endpoint):
            status, _, body = get(panel)
            assert status == 200
            for text in ("Cari hareketler", "Vadesi gelmemiş evrak", "En çok satın alınan ürünler",
                         "9.500,00 TL", "6.000,00 TL", "9,500", "B2B-A-002"):
                assert text in body, text
            assert "INV-A-TODAY" not in body.split('id="future-documents"', 1)[1].split("</section>", 1)[0]
            assert "DEMO-B-ONLY" not in body
            print("PASS: all five dealer read sections render in the existing panel")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--go-cli", help="path to the compiled Go example")
    main(parser.parse_args().go_cli)
