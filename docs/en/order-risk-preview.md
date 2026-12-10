# Order preview: stock, dealer price and credit

A local read-only demo for one line, whole units and TRY. Each decision has write_authorized=false. Eligible is advisory: nothing is reserved, requested for approval or written to the ERP.

After starting the mock and installing the examples:

~~~bash
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/php/examples/standalone/bin/netopenx order:preview DEMO-SKU 3 W1
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/laravel/test-app/artisan netsis:order:preview DEMO-SKU 5 W1
NETOPENX_DEMO_SUBJECT=MEMBER-B php sdk/laravel/test-app/artisan netsis:order:preview DEMO-SKU 3 W1
~~~

A has TRY 6,000 remaining: a TRY 4,320 gross order is eligible; TRY 7,200 is denied. B's over-limit example returns review_required. An exact-limit order remains eligible under the mock policy. Inactive account or known insufficient stock is denied. Bad, stale or unavailable evidence makes the result indeterminate and provides a reason, not a credit approval. A foreign risk response leaks no amounts.

The fixture uses limit minus exposure minus a non-overlapping pending amount, a 30-second risk window, and half-up VAT rounding on one line when the quote excludes VAT. These are synthetic choices, not Netsis production policies. Exit codes: 0 eligible, 2 denied/review/invalid input, 3 inconclusive.

Two simultaneous previews can both be eligible. Actual acceptance requires an ERP-enforced atomic check or shared reservation across all order channels, separate validation of the target installation, and a new price/stock/risk check when placing the order. The mock risk endpoint is not an official vendor endpoint.
