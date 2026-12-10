# Dealer panel: read-only demo

Set `NETOPENX_DEMO_SUBJECT=MEMBER-A` (PowerShell: `$env:NETOPENX_DEMO_SUBJECT = "MEMBER-A"`). In a host application, derive the identity from the authenticated server session; never trust a dealer code or demo identity supplied by a request.

From the repo root after installing the standalone Composer dependencies:

~~~bash
php examples/standalone/bin/netopenx panel:orders 2026-12-01 2026-12-10
php examples/standalone/bin/netopenx panel:orders 2026-12-01 2026-12-10 pending
php examples/standalone/bin/netopenx panel:order B2B-A-001
~~~

Laravel equivalent: `php tests/laravel/artisan netsis:panel:orders 2026-12-01 2026-12-10 pending`. Dates are inclusive; portal approval, ERP approval and fulfillment are independent. Detail includes approval history and partial fulfillment. Quantities ending in `_milli` are in thousandths of a unit. Missing and other-dealer orders both return `not_found`.

These historical fixtures are independent of local SQLite writes. Real NetOpenX mappings require a separate test installation. Commands have no production connection. Test: `php tests/panel-orders.php`.
