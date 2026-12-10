"""Check the example from its public loopback HTTP entry point."""
from contextlib import contextmanager
from pathlib import Path
import os
import socket
import subprocess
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
    endpoint = f"http://127.0.0.1:{upstream}"
    with listening(["node", "examples/node-dealer-panel/server.mjs"], panel,
                   NETOPENX_PANEL_PORT=str(panel), NETOPENX_GATEWAY_URL=endpoint):
        with listening(["php", "-S", f"127.0.0.1:{upstream}", "-t",
                        "services/gateway/public", "services/gateway/router.php"], upstream):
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

        status, _, body = get(panel)
        assert status == 503 and "Katalog şu anda doğrulanamıyor." in body
        assert not any(token in body for token in ("0.000", "1.200,00 TL", "1.100,00 TL", endpoint))
        print("PASS: offline fixture returns 503 without fake stock or prices")


if __name__ == "__main__":
    main()
