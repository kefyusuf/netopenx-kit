# Dealer panel: read-only demo

Set `NETOPENX_DEMO_SUBJECT=MEMBER-A` (PowerShell: `$env:NETOPENX_DEMO_SUBJECT = "MEMBER-A"`). In a host application, derive the identity from the authenticated server session; never trust a dealer code or demo identity supplied by a request.

From the repo root after installing the standalone Composer dependencies:

~~~bash
php sdk/php/examples/standalone/bin/netopenx panel:orders 2026-12-01 2026-12-10
php sdk/php/examples/standalone/bin/netopenx panel:orders 2026-12-01 2026-12-10 pending
php sdk/php/examples/standalone/bin/netopenx panel:order B2B-A-001
~~~

Laravel equivalent: `php sdk/laravel/test-app/artisan netsis:panel:orders 2026-12-01 2026-12-10 pending`. Dates are inclusive; portal approval, ERP approval and fulfillment are independent. Detail includes approval history and partial fulfillment. Quantities ending in `_milli` are in thousandths of a unit. Missing and other-dealer orders both return `not_found`.

These historical fixtures are independent of local SQLite writes. Real NetOpenX mappings require a separate test installation. Commands have no production connection. Test: `php sdk/conformance/php/panel-orders.php`.

## Account statement and open future-due documents

~~~bash
php sdk/php/examples/standalone/bin/netopenx panel:statement TRY 2026-12-04 2026-12-10
php sdk/php/examples/standalone/bin/netopenx panel:open-documents TRY 2026-12-10
~~~

Laravel uses the same arguments with `netsis:panel:statement` and `netsis:panel:open-documents`. Statements include opening, debit, credit, running and closing balances. Positive balances represent what the dealer owes. TRY and USD remain separate; `_minor` denotes the smallest currency unit.

Due-today, overdue, fully settled and not-yet-posted items do not appear. For an invoice of TRY 10,000, an allocated payment of TRY 4,000 as of the cutoff leaves TRY 6,000 open. The demo uses explicit payment allocation; real Netsis settlement rules still need verification. Test: `php sdk/conformance/php/panel-finance.php`.

## Top purchased products

~~~bash
php sdk/php/examples/standalone/bin/netopenx panel:top-products 2026-12-01 2026-12-10 5
php sdk/laravel/test-app/artisan netsis:panel:top-products 2026-12-01 2026-12-10 5
~~~

Ranking is by net invoiced quantity in base units, not sales revenue. Two six-unit packs minus a 2.500-unit return produce 9.500 units. A return counts on its own posting date. Pending, cancelled and non-positive net quantities are excluded. Ties sort by SKU ascending. Default limit: 10; maximum: 50. Fixtures use countable units throughout; report unlike units separately when adapting to real data. Test: `php sdk/conformance/php/panel-ranking.php`.

Before production use, verify order status mapping, statement and settlement parity, invoice and return types, posting time zone, unit conversions and dealer permissions against a separate Netsis test installation. An unavailable source must not look like an empty result.
