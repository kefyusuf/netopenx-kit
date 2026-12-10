"""Run the shared health and stock examples against a new runtime CLI."""
import argparse
import json
import os
import subprocess
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from threading import Event, Thread

from node_panel_e2e import ROOT, free_port, listening


def main(cli):
    port = free_port()
    base = f"http://127.0.0.1:{port}"
    examples = json.loads((ROOT / "contracts/v1/examples.json").read_text(encoding="utf-8"))
    tokens = {"health": "", "scopeDenied": "demo-b"}

    def run(args, expected, token, url=base):
        result = subprocess.run([*cli, *args], cwd=ROOT, capture_output=True, text=True, timeout=5,
                                env={**os.environ, "NETOPENX_GATEWAY_URL": url, "NETOPENX_GATEWAY_TOKEN": token})
        assert result.returncode == (2 if "code" in expected else 0), (args, result.stdout, result.stderr)
        assert json.loads(result.stdout) == expected, (args, result.stdout, expected)

    with listening(["php", "-S", f"127.0.0.1:{port}", "-t", "sdk/php/services/gateway/public",
                    "sdk/php/services/gateway/router.php"], port):
        for case in examples:
            args = case.get("path", {})
            run(["stock", args["sku"], args["warehouse"]] if args else ["health"],
                case["response"], tokens.get(case["id"], "demo-a"))
        run(["stock", "DEMO-SKU", "W1"], {"code": "unauthenticated"}, "")
        run(["stock", "DEMO-SKU", "../W1"], {"code": "invalid_input"}, "demo-a")
        run(["health"], {"code": "invalid_config"}, "", "http://example.invalid:8747")
    followed = Event()
    failure = {"code": "invalid_response"}

    class FakeGateway(BaseHTTPRequestHandler):
        def do_GET(self):
            if self.path == "/v1/health":
                self.send_response(302)
                self.send_header("Location", "/redirect-target")
                raw = b"{}"
            elif self.path == "/redirect-target":
                followed.set()
                self.send_response(200)
                raw = b'{"status":"ok","component":"gateway"}'
            elif self.path.endswith("/OVERSIZED/stock"):
                self.send_response(200)
                raw = b"{\"" + b"a" * 17000 + b"\":0}"
            else:
                self.send_response(200)
                raw = b'{"sku":"DEMO-SKU","warehouse":"W1","unit":"ADET","available_quantity":0,"observed_at":"2026-12-10T00:00:00Z"}'
            self.send_header("Content-Type", "application/json")
            self.send_header("Content-Length", str(len(raw)))
            self.end_headers()
            self.wfile.write(raw)

        def log_message(self, *args):
            pass

    with ThreadingHTTPServer(("127.0.0.1", 0), FakeGateway) as server:
        fake_url = f"http://127.0.0.1:{server.server_port}"
        thread = Thread(target=server.serve_forever, daemon=True)
        thread.start()
        try:
            run(["health"], failure, "", fake_url)
            assert not followed.is_set()
            run(["stock", "DEMO-SKU", "W1"], failure, "demo-a", fake_url)
            run(["stock", "DEMO-SKU", "OVERSIZED"], failure, "demo-a", fake_url)
        finally:
            server.shutdown()
            thread.join(timeout=2)
    print("PASS: redirects, numeric quantities and oversized responses rejected")
    print("PASS: shared health, zero and exact stock, missing auth, dealer scope, upstream error and input guards")


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("cli", nargs="+")
    main(parser.parse_args().cli)
