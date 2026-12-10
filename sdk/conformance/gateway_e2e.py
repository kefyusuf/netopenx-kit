"""Run the same gateway contract through the real HTTP and all demo CLIs."""
import argparse
import json
import os
import socket
import subprocess
import time
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.error import HTTPError
from urllib.request import Request, urlopen

from verify import CONTRACT, ROOT, load, run

CLIENTS = [
    ["php", "sdk/php/examples/standalone/bin/gateway"],
    ["php", "sdk/laravel/test-app/artisan", "netsis:gateway"],
    ["node", "sdk/node/examples/node-js/gateway.mjs"],
    ["node", "sdk/node/examples/node-ts/gateway.mts"],
]


def http(base, path, token, method="GET"):
    req = Request(base + path, headers={"Authorization": f"Bearer {token}"} if token else {}, method=method)
    try:
        with urlopen(req, timeout=2) as res:
            return res.status, json.load(res)
    except HTTPError as res:
        with res:
            return res.code, json.load(res)


def main(clients):
    run()
    cases = load(CONTRACT / "examples.json")
    tokens = {"scopeDenied": "demo-b", "health": "", "stock": "demo-a",
              "unknownStock": "demo-a", "exactQuantity": "demo-a"}
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        port = s.getsockname()[1]
    addr = f"127.0.0.1:{port}"
    base = f"http://{addr}"
    server = subprocess.Popen(
        ["php", "-S", addr, "-t", "sdk/php/services/gateway/public", "sdk/php/services/gateway/router.php"],
        cwd=ROOT, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    try:
        for _ in range(60):
            if server.poll() is not None:
                raise AssertionError("gateway did not start")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.03)
        else:
            raise AssertionError("gateway did not listen")
        for case in cases:
            ident = case["id"]
            args = list(case.get("path", {}).values())
            token = tokens[ident]
            assert http(base, case["template"].format(**case.get("path", {})), token) == (
                case["status"], case["response"]
            ), ident
            for cmd in clients:
                proc = subprocess.run(
                    [*cmd, "stock" if args else "health", *args], cwd=ROOT,
                    env={**os.environ, "NETOPENX_GATEWAY_URL": base, "NETOPENX_GATEWAY_TOKEN": token},
                    capture_output=True, text=True, timeout=8,
                )
                assert proc.returncode == (0 if case["status"] == 200 else 2), (ident, cmd, proc.stdout, proc.stderr)
                assert json.loads(proc.stdout) == case["response"], (ident, cmd, proc.stdout)
            print(f"PASS HTTP and {len(clients)} clients:", ident)
        path = "/v1/catalog/items/DEMO-SKU/warehouses/W1/stock"
        assert http(base, path, "") == (401, {"code": "unauthenticated"})
        assert http(base, path, "demo-b") == http(base, path.replace("DEMO-SKU", "MISSING"), "demo-b")
        assert http(base, path, "demo-a", "POST") == (405, {"code": "method_not_allowed"})
        assert http(base, path + "?dealer=DEMO-B", "demo-a") == (400, {"code": "invalid_input"})
        print("PASS missing auth, unknown/foreign parity, write blocked, caller scope rejected")
        for cmd in clients:
            for url, token, args, expected in (
                ("http://example.invalid:8747", "", ["health"], "invalid_config"),
                (base, "", ["stock", "DEMO-SKU", "W1"], "unauthenticated"),
                (base, "demo-a", ["stock", "DEMO-SKU", "../W1"], "invalid_input"),
            ):
                proc = subprocess.run([*cmd, *args], cwd=ROOT, capture_output=True, text=True, timeout=8,
                                      env={**os.environ, "NETOPENX_GATEWAY_URL": url, "NETOPENX_GATEWAY_TOKEN": token})
                assert proc.returncode == 2 and json.loads(proc.stdout) == {"code": expected}, (cmd, expected, proc.stdout)
        print("PASS all clients reject non-loopback, missing auth and invalid path")

    finally:
        server.terminate()
        server.wait(timeout=5)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--with-go", action="store_true", help="also compile and run the Go CLI")
    if parser.parse_args().with_go:
        with TemporaryDirectory(prefix="netopenx-go-") as temp:
            name = "netopenx-gateway.exe" if os.name == "nt" else "netopenx-gateway"
            binary = Path(temp) / name
            # The ephemeral test binary also builds from GitHub source archives.
            subprocess.run(["go", "build", "-buildvcs=false", "-o", str(binary), "./cmd/netopenx-gateway"],
                           cwd=ROOT / "sdk" / "go", check=True, timeout=180)
            main([*CLIENTS, [str(binary)]])
    else:
        main(CLIENTS)
