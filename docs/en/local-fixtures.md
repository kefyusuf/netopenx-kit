# Shared local synthetic services

[Türkçe](../tr/yerel-fixture.md)

Requires Bash/WSL and PHP 8.4 CLI with cURL and PDO SQLite. Start the
services once, then run any SDK’s native command. No other SDK runtime,
Docker, Python, ERP account or customer data is required.

## Default: read only

Start from the repository root in one terminal:

~~~sh
bash sdk/php/services/local-fixtures.sh
~~~

In another terminal:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
~~~

Run the [command for your SDK](../../README.en.md#try-your-sdk). For example,
`ruby sdk/ruby/examples/demo.rb credit-preview DEMO-SKU 5 W1` shows a denied
credit decision without creating an order.

## Opt in: simulated order writes

Stop the running fixture with Ctrl+C, then explicitly enable the write lab:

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
without a second write. Substitute your SDK’s command as needed. Ctrl+C
stops only this launcher’s processes and cleans up disposable state. A
new launch starts with fresh state.

All listeners bind to `127.0.0.1`. Set `NETOPENX_MOCK_PORT`,
`NETOPENX_GATEWAY_PORT` or `NETOPENX_ORDER_LAB_PORT` to avoid port conflicts
and update the client URLs accordingly. In PowerShell use
`$env:NAME = 'value'` for the environment variables (if using WSL, run
the example in the same WSL environment).
