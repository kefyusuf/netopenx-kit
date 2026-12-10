# Simulated order admission and reconciliation

Approval is recalculated inside the mock ERP's SQLite write transaction, not taken from an earlier preview. The mock has one SKU, one sellable warehouse, two fictional accounts and a shared inventory. This does not connect to real Netsis.

With both Composer examples installed, put two separate SQLite files in a private directory outside the document root. The PHP CLI needs cURL and PDO SQLite for this example:

~~~bash
# Terminal 1, from repo root:
mkdir -p /tmp/netopenx-demo
NETOPENX_MOCK_ORDER_DB=/tmp/netopenx-demo/erp.sqlite php -S 127.0.0.1:8746 -t sdk/php/tests sdk/php/tests/mock-router.php

# Terminal 2:
export NETOPENX_DEMO_SUBJECT=MEMBER-A
export NETOPENX_ORDER_LEDGER=/tmp/netopenx-demo/local.sqlite
php sdk/php/examples/standalone/bin/netopenx order:submit DEMO-001 DEMO-SKU 3 W1
php sdk/laravel/test-app/artisan netsis:order:submit DEMO-001 DEMO-SKU 3 W1
php sdk/php/examples/standalone/bin/netopenx order:submit DEMO-002 DEMO-SKU 1 W1 lost-response
php sdk/laravel/test-app/artisan netsis:order:reconcile DEMO-002
~~~

An identical retry returns the previously recorded document. A changed payload under the same key conflicts. A response lost after commit remains unknown and is not resubmitted; reconciliation is read-only and checks the ERP instance, account context, external reference and payload fingerprint. Absence is not a safe retry signal. Manual review does not create an ERP document or send a separate approval request.

Run php sdk/conformance/php/admission.php to verify concurrent admission with two HTTP workers sharing the fixture database. Real ERP idempotency and atomic enforcement across all channels remain unverified.
