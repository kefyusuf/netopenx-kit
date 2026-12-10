# Dealer accounts and dealer-specific quotes

Local simulated ERP only. A host application must resolve its authenticated user's dealer/account/company/branch server-side. The environment variable below selects a synthetic CLI subject. It is not a production login or web session and must not come from user input.

Start the local fixture and install the examples using the README, then:

~~~bash
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/php/examples/standalone/bin/netopenx dealer:show
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/php/examples/standalone/bin/netopenx price:show DEMO-SKU 3
NETOPENX_DEMO_SUBJECT=MEMBER-B php sdk/laravel/test-app/artisan netsis:price:show DEMO-SKU 3
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/laravel/test-app/artisan netsis:price:show DEMO-SKU 10
~~~

- The profile exposes dealer/account codes, company/branch, display name, active flag, price list and payment terms. It does not expose or decide credit.
- For quantity three the unit quote is TRY 1,200 for A and TRY 1,350 for B. At ten units A sees TRY 1,100 per unit. Money is expressed in integer minor units; the fixture supports whole items. VAT basis points and inclusion are explicit synthetic fields.
- Only SKU and quantity enter the quote request. The mock binds the caller to a dealer token. The client validates the returned dealer/account/company/branch and quantity before returning the allowlisted fields.
- No scope gives forbidden. Expired or future prices and invalid responses return no quote. A price quote is neither a reservation nor an order approval.
- The demo endpoints, money and identifiers are synthetic. Production price lookup, addresses, credit and order admission are separate milestones.
