# Node.js synthetic order lab

[Türkçe](README.md) · [Separate simulation contract](../../../../contracts/simulation/v1/openapi.json)

Use disposable local SQLite files only. The main catalog gateway stays
read-only. Requires PHP 8.3+ CLI with cURL and PDO SQLite, and Node.js 24+.
No npm or Composer install is needed. See the Turkish guide for equivalent
PowerShell commands.

## Start the synthetic ERP and the separate lab

Terminal 1, from the repository root in Bash/WSL:

~~~sh
mkdir -p .local-order-lab
export NETOPENX_MOCK_ORDER_DB="$PWD/.local-order-lab/erp.sqlite"
export NETOPENX_MOCK_TEST_LOST_REFERENCE=NODE-LOST
php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php
~~~

Terminal 2:

~~~sh
export NETOPENX_ORDER_LAB_ENABLED=1
export NETOPENX_ORDER_LAB_FIXTURE_URL=http://127.0.0.1:8746
export NETOPENX_ORDER_LAB_STATE_DIR="$PWD/.local-order-lab"
php -S 127.0.0.1:8748 -t sdk/php/services/order-lab/public sdk/php/services/order-lab/router.php
~~~

The lab creates a separate `attempts.sqlite` ledger in this directory.
Choose a new empty directory for an independent run; never use real ERP data.

## Submit and explicitly reconcile

Terminal 3:

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
node sdk/node/examples/order-lab/cli.mjs submit NODE-OK DEMO-SKU 1 W1
node sdk/node/examples/order-lab/cli.mjs submit NODE-LOST DEMO-SKU 1 W1
node sdk/node/examples/order-lab/cli.mjs reconcile NODE-LOST
~~~

The first order returns a SIM document. The second commits in the simulator
but its delayed response produces `unknown`. The client does not resend it.
Explicit reconciliation reads by reference and can record the observation
in the local ledger; it does not write another ERP document. Exact replay
returns the original result, while changed contents return `conflict`.
`no_local_record` does not prove that nothing was written to an ERP.

The JavaScript and TypeScript entry point is
`@kefyusuf/netopenx-gateway/order-lab` in the same local private package.
Nothing is published. Run the Node.js SDK tests with `bash sdk/node/tests/run.sh`.
