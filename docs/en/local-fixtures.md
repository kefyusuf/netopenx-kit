# Shared local synthetic services

[Türkçe](../tr/yerel-fixture.md)

Start the shared services with Docker or directly on your machine.
Each SDK example uses its own runtime. No ERP account or customer data is needed.

## Docker (PowerShell, Bash, or WSL)

Requires Docker Engine 28+ or a current Docker Desktop with Compose. From the repo root:

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

The read-only gateway is at `http://127.0.0.1:8747`. No host PHP or Bash is
required, and the internal mock is not published. The dashboard remains
separate; `docker compose up --build` still serves it on port 8780.

To opt in to simulated orders:

~~~sh
docker compose -f compose.fixtures.yaml --profile orders up --build -d --wait
~~~

The default startup does not start the order service. The profile starts it at
`http://127.0.0.1:8748`. Its temporary SQLite state is discarded when the
container stops. To stop both services:

~~~sh
docker compose -f compose.fixtures.yaml --profile orders down
~~~

## Without Docker (Bash or WSL)

Requires PHP 8.4+ CLI with cURL and PDO SQLite. From the repo root, start read-only mode:

~~~sh
bash sdk/php/services/local-fixtures.sh
~~~

## Connect your SDK

In another terminal:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
~~~

Run the [command in your SDK’s guide](../../README.en.md#sdk-guides). For example,
`ruby sdk/ruby/examples/demo.rb credit-preview DEMO-SKU 5 W1` shows a denied
credit decision without creating an order.

## Opt in: simulated order writes

For native mode, stop the running fixture with Ctrl+C, then enable the write lab:

~~~sh
bash sdk/php/services/local-fixtures.sh --order-lab
~~~

In the second terminal, alongside the read settings:

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
ruby sdk/ruby/examples/demo.rb submit PARITY-LOST DEMO-SKU 1 W1
ruby sdk/ruby/examples/demo.rb reconcile PARITY-LOST
~~~

Submission simulates a lost response; reconciliation finds the document
without a second write. Substitute your SDK’s command as needed. In native mode, Ctrl+C
stops only this launcher’s processes and cleans up disposable state. A
new launch starts with fresh state.

All listeners bind to `127.0.0.1`. In native mode, set `NETOPENX_MOCK_PORT`,
`NETOPENX_GATEWAY_PORT` or `NETOPENX_ORDER_LAB_PORT` to avoid port conflicts
and update the client URLs accordingly. In PowerShell use
`$env:NAME = 'value'` for the environment variables (if using WSL, run
the example in the same WSL environment).
