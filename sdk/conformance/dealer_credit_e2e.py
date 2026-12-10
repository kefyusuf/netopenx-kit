"""Verify the optional local risk preview without allowing writes."""
import json
from contextlib import ExitStack

from node_panel_e2e import free_port, get, listening


def main():
    ports = set()
    while len(ports) < 3:
        ports.add(free_port())
    upstream, gateway, panel = ports
    route = "/v1/dealer/credit-preview/DEMO-SKU"
    gateway_cmd = ["php", "-S", f"127.0.0.1:{gateway}", "-t",
                   "sdk/php/services/gateway/public", "sdk/php/services/gateway/router.php"]

    def read(path, token="demo-a", method="GET"):
        headers = {"Authorization": f"Bearer {token}"} if token else {}
        status, _, body = get(gateway, path, method=method, headers=headers)
        return status, json.loads(body)

    with listening(gateway_cmd, gateway, NETOPENX_PREVIEW_FIXTURE_URL=""):
        assert read("/v1/dealer/profile") == (503, {"code": "upstream_unavailable"})
        assert read("/v1/dealer/profile", "") == (401, {"code": "unauthenticated"})

    for unsafe in ("https://example.invalid:443", f"http://127.0.0.1:{gateway}"):
        with listening(gateway_cmd, gateway, NETOPENX_PREVIEW_FIXTURE_URL=unsafe):
            assert read("/v1/dealer/profile") == (503, {"code": "upstream_unavailable"})

    with ExitStack() as stack:
        stack.enter_context(listening(["php", "-S", f"127.0.0.1:{upstream}", "sdk/php/tests/mock-router.php"],
                                      upstream, NETOPENX_MOCK_ORDER_DB=""))
        stack.enter_context(listening(gateway_cmd, gateway,
                                      NETOPENX_PREVIEW_FIXTURE_URL=f"http://127.0.0.1:{upstream}"))
        stack.enter_context(listening(["node", "sdk/node/examples/dealer-panel/server.mjs"], panel,
                                      NETOPENX_PANEL_PORT=str(panel),
                                      NETOPENX_GATEWAY_URL=f"http://127.0.0.1:{gateway}"))
        assert read("/v1/dealer/profile")[1]["account_code"] == "CARI-A"
        assert read("/v1/dealer/profile", "demo-b")[1]["account_code"] == "CARI-B"
        for count, token, expected, gross in (
            (3, "demo-a", "eligible", "432000"),
            (5, "demo-a", "denied", "720000"),
            (3, "demo-b", "review_required", "486000"),
        ):
            status, body = read(f"{route}/{count}/W1", token)
            assert status == 200 and body["status"] == expected and body["gross_minor"] == gross
            assert body["write_authorized"] is False
        status, body = read(f"{route}/1/EMPTY")
        assert status == 200 and body["reason"] == "insufficient_stock" and "gross_minor" not in body
        status, body = read(f"{route}/1/STALE")
        assert status == 200 and body["status"] == "indeterminate" and body["write_authorized"] is False
        assert read(f"{route}/03/W1")[0] == 400
        assert read(f"{route}/3/W1?dealer=demo-b")[0] == 400
        assert read(f"{route}/3/W1", "", method="POST")[0] == 405
        status, _, body = get(panel, "/risk")
        assert status == 200
        assert all(text in body for text in ("CARI-A", "4.320,00 TL", "7.200,00 TL", "6.000,00 TL"))
        assert "CARI-B" not in body and "Sipariş yazma yetkisi vermez." in body
        print("PASS: dealer scope, exact eligible/denied/review totals, stale/empty stock, no writes, Node rendering")


if __name__ == "__main__":
    main()
