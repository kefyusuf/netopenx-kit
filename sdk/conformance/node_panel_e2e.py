"""Check the example from its public loopback HTTP entry point."""
from contextlib import contextmanager
from pathlib import Path
import json
import os
import socket
import subprocess
from tempfile import TemporaryDirectory
import time
from urllib.error import HTTPError
from urllib.request import Request, urlopen

ROOT = Path(__file__).resolve().parents[2]


def free_port():
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        return sock.getsockname()[1]


@contextmanager
def listening(cmd, port, **env):
    with subprocess.Popen(
        cmd, cwd=ROOT, env={**os.environ, **env}, stdout=subprocess.DEVNULL,
        stderr=subprocess.PIPE, text=True,
    ) as proc:
        try:
            for _ in range(150):
                if proc.poll() is not None:
                    raise AssertionError(f"{cmd[0]} listener exited: {proc.stderr.read()}")
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                        break
                except OSError:
                    time.sleep(0.025)
            else:
                raise AssertionError(f"{cmd[0]} did not start")
            yield
        finally:
            if proc.poll() is None:
                proc.terminate()
                proc.wait(timeout=5)


def get(port, path="/", method="GET", headers=None):
    req = Request(f"http://127.0.0.1:{port}" + path, method=method, headers=headers or {})
    try:
        with urlopen(req, timeout=5) as response:
            return response.status, response.headers, response.read().decode()
    except HTTPError as response:
        with response:
            return response.code, response.headers, response.read().decode()


def main():
    upstream = free_port()
    panel = free_port()
    while panel == upstream:
        panel = free_port()
    endpoint = f"http://127.0.0.1:{upstream}"
    with listening(["node", "sdk/node/examples/dealer-panel/server.mjs"], panel,
                   NETOPENX_PANEL_PORT=str(panel), NETOPENX_GATEWAY_URL=endpoint):
        with listening(["php", "-S", f"127.0.0.1:{upstream}", "-t",
                        "sdk/php/services/gateway/public", "sdk/php/services/gateway/router.php"], upstream):
            orders = "/v1/dealer/orders/2026-12-01/2026-12-10"

            def order_http(suffix, token="demo-a", method="GET"):
                headers = {"Authorization": f"Bearer {token}"} if token else {}
                status, _, body = get(upstream, orders + suffix, method=method, headers=headers)
                return status, json.loads(body)

            pending = {"reference": "B2B-A-002", "date": "2026-12-10",
                       "portal_approval": "pending", "erp_approval": "not_submitted",
                       "fulfillment": "not_started"}
            partial = {"reference": "B2B-A-001", "date": "2026-12-01",
                       "portal_approval": "approved", "erp_approval": "approved",
                       "fulfillment": "partial"}
            delivered = {"reference": "B2B-B-001", "date": "2026-12-05",
                         "portal_approval": "approved", "erp_approval": "approved",
                         "fulfillment": "delivered"}
            assert order_http("/all") == (200, {"orders": [pending, partial]})
            assert order_http("/pending") == (200, {"orders": [pending]})
            assert order_http("/all", "demo-b") == (200, {"orders": [delivered]})
            assert order_http("/pending", "demo-b") == (200, {"orders": []})
            assert order_http("/all", "") == (401, {"code": "unauthenticated"})
            assert order_http("/unsupported") == (400, {"code": "invalid_input"})
            assert order_http("/all?dealer=demo-b") == (400, {"code": "invalid_input"})
            assert order_http("/all", method="POST") == (405, {"code": "method_not_allowed"})
            for bad in ("/v1/dealer/orders/2026-02-30/2026-12-10/all",
                        "/v1/dealer/orders/2026-12-10/2026-12-01/all"):
                status, _, body = get(upstream, bad, headers={"Authorization": "Bearer demo-a"})
                assert (status, json.loads(body)) == (400, {"code": "invalid_input"})
            print("PASS: inclusive dates, pending portal filter, distinct dealer scopes, read-only order route")

            status, headers, body = get(panel)
            assert status == 200
            assert headers["Content-Type"] == "text/html; charset=utf-8"
            assert headers["Cache-Control"] == "no-store"
            assert "default-src 'none'" in headers["Content-Security-Policy"]
            assert '<html lang="tr">' in body and "Örnek ürün" in body
            for fragment in ("0123456789012", "0.000", "9 adet", "10 adet",
                             "1.200,00 TL", "1.100,00 TL", "KDV hariç"):
                assert fragment in body, fragment
            assert body.index("9 adet") < body.index("1.200,00 TL") < body.index("10 adet") < body.index("1.100,00 TL")
            all_orders = body.split('id="orders"', 1)[1].split('</section>', 1)[0]
            pending_orders = body.split('id="pending-orders"', 1)[1].split('</section>', 1)[0]
            assert all_orders.index("B2B-A-002") < all_orders.index("B2B-A-001")
            assert "B2B-A-002" in pending_orders and "B2B-A-001" not in pending_orders
            assert "ERP’ye gönderilmedi" in pending_orders and "Kısmi teslim" in all_orders
            assert "B2B-B-001" not in body
            assert "demo-a" not in body and "demo-b" not in body
            print("PASS: real fixture GET; exact prices, barcode and known zero stock")

            status, headers, css = get(panel, "/panel.css")
            assert status == 200 and headers["Content-Type"] == "text/css; charset=utf-8"
            assert "@media" in css
            assert get(panel, method="HEAD")[2] == ""
            assert get(panel, "/missing")[0] == 404
            assert get(panel, "/?dealer=demo-b")[0] == 404
            status, headers, _ = get(panel, method="POST")
            assert status == 405 and headers["Allow"] == "GET, HEAD"
            assert get(panel, headers={"Host": "unrelated.invalid"})[0] == 404
            print("PASS: static CSS; read-only routes and server-selected demo scope")

        with TemporaryDirectory() as temp:
            router = Path(temp, "selective-failure.php")
            router.write_text("""<?php
if (str_starts_with($_SERVER['REQUEST_URI'], '/v1/dealer/orders/')) {
    http_response_code(503);
    header('Content-Type: application/json');
    echo '{"code":"upstream_unavailable"}';
    return;
}
require getenv('NETOPENX_TEST_ROUTER');
""", encoding="utf-8")
            with listening(["php", "-S", f"127.0.0.1:{upstream}", "-t",
                            "sdk/php/services/gateway/public", str(router)], upstream,
                           NETOPENX_TEST_ROUTER=str(ROOT / "sdk/php/services/gateway/router.php")):
                status, _, body = get(panel)
                assert status == 503 and "Siparişler şu anda doğrulanamıyor." in body
                assert "Onay bekleyen sipariş yok." not in body
                assert "1.100,00 TL" in body and "Katalog şu anda doğrulanamıyor." not in body
                print("PASS: unavailable orders do not hide verified catalog data")

        status, _, body = get(panel)
        assert status == 503 and "Katalog şu anda doğrulanamıyor." in body
        assert "Siparişler şu anda doğrulanamıyor." in body
        assert "Onay bekleyen sipariş yok." not in body
        assert not any(token in body for token in ("0.000", "1.200,00 TL", "1.100,00 TL", endpoint))
        print("PASS: offline fixture returns 503 without fake stock or prices")


if __name__ == "__main__":
    main()
