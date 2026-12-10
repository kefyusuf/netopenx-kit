"""Check the additive catalog/quote slice against the local gateway and PHP CLIs."""
import argparse
import json
import os
import socket
import subprocess
import time
from pathlib import Path
from tempfile import TemporaryDirectory

from jsonschema import Draft202012Validator, FormatChecker

from gateway_e2e import http
from verify import ROOT, CONTRACT, load

CLIENTS = [
    ["php", "sdk/php/examples/standalone/bin/gateway"],
    ["php", "sdk/laravel/test-app/artisan", "netsis:gateway"],
    ["node", "sdk/node/examples/node-js/gateway.mjs"],
    ["node", "sdk/node/examples/node-ts/gateway.mts"],
]


def main(clients):
    product_path = "/v1/catalog/items/DEMO-SKU"
    price_path = product_path + "/price"
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    address = f"127.0.0.1:{port}"
    base = f"http://{address}"
    server = subprocess.Popen(["php", "-S", address, "-t", "sdk/php/services/gateway/public", "sdk/php/services/gateway/router.php"],
                              cwd=ROOT, stderr=subprocess.DEVNULL)
    try:
        for _ in range(80):
            if server.poll() is not None:
                raise AssertionError("gateway failed to start")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.03)
        else:
            raise AssertionError("gateway not listening")

        # RED on the previous gateway, independently of new schema artifacts.
        status, _ = http(base, product_path, "demo-a")
        assert status == 200, f"product route returned {status}"
        spec = load(CONTRACT / "openapi.json")
        for case in load(CONTRACT / "catalog-examples.json"):
            uri = case["template"].format(**case["path"])
            actual = http(base, uri, case["actor"])
            assert actual == (case["status"], case["response"]), (case["id"], actual)
            ref = spec["paths"][case["template"]]["get"]["responses"][str(case["status"])]["content"]["application/json"]["schema"]["$ref"]
            schema = spec["components"]["schemas"][ref.rsplit("/", 1)[-1]]
            Draft202012Validator.check_schema(schema)
            Draft202012Validator(schema, format_checker=FormatChecker()).validate(actual[1])
            for cli in clients:
                result = subprocess.run([*cli, *case["args"]], cwd=ROOT, capture_output=True, text=True, timeout=8,
                                        env={**os.environ, "NETOPENX_GATEWAY_URL": base, "NETOPENX_GATEWAY_TOKEN": case["actor"]})
                assert result.returncode == (0 if case["status"] == 200 else 2), (case["id"], cli, result.stdout)
                assert json.loads(result.stdout) == case["response"], (case["id"], cli, result.stdout)
            print(f"PASS HTTP and {len(clients)} clients:", case["id"])

        assert http(base, product_path, "") == (401, {"code": "unauthenticated"})
        assert http(base, price_path + "/10?dealer=demo-b", "demo-a") == (400, {"code": "invalid_input"})
        assert http(base, price_path + "/10", "demo-a", "POST") == (405, {"code": "method_not_allowed"})
        assert http(base, "/v1/catalog/items/DEMO-PRIVATE", "demo-b") == http(base, "/v1/catalog/items/MISSING", "demo-b")
        for quantity in ("0", "01", "1000001", "1.5", "%31"):
            assert http(base, price_path + "/" + quantity, "demo-a") == (400, {"code": "invalid_input"})
        print("PASS no caller-selected scope, invalid quantity rejected, foreign and missing match, no writes")
    finally:
        server.terminate()
        server.wait(timeout=5)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--with-go", action="store_true", help="also run the Go CLI")
    if parser.parse_args().with_go:
        with TemporaryDirectory(prefix="netopenx-catalog-") as temp:
            name = "netopenx-gateway.exe" if os.name == "nt" else "netopenx-gateway"
            binary = Path(temp) / name
            subprocess.run(["go", "build", "-buildvcs=false", "-o", str(binary), "./cmd/netopenx-gateway"],
                           cwd=ROOT / "sdk" / "go", check=True, timeout=180)
            main([*CLIENTS, [str(binary)]])
    else:
        main(CLIENTS)
