# Catalog and warehouse availability

This read-only slice uses a local simulated ERP. It does not connect to a customer database or a real Netsis server.

After starting the fixture and installing both Composer examples as described in the README:

~~~bash
php sdk/php/examples/standalone/bin/netopenx catalog:show DEMO-SKU
php sdk/php/examples/standalone/bin/netopenx stock:show DEMO-SKU DEMO-FIRM MAIN W1

php sdk/laravel/test-app/artisan netsis:catalog:show DEMO-SKU
php sdk/laravel/test-app/artisan netsis:stock:show DEMO-SKU DEMO-FIRM MAIN W1
~~~

- Product metadata: code, name, barcode (leading zero preserved), base unit, active flag and attributes. This is not warehouse availability.
- Stock identity includes product, company, branch and warehouse. W1 returns "12.500" physical, "2.250" reserved and "10.250" sellable. Quantities are fixed-scale decimal strings, in the product's base unit for this mock. The mock policy floors physical minus reserved at zero; a negative physical observation is still preserved.
- An observation over five minutes old is "stale". A timestamp more than five seconds in the future, a scope mismatch, or an invalid body is "invalid_response". Failures do not return quantities.
- EMPTY is a known zero observation. OFFLINE is "unavailable", an unrecognised warehouse is "not_found" and a denied company is "forbidden".
- Exit codes: 0 known; 2 invalid input/access denied/not found; 3 transport, stale or invalid upstream response. The older item:show output is unchanged.

The /demo/warehouse-availability endpoint belongs only to this repository's fixture. It is not a vendor endpoint. Check the [Polaris reference](https://polaris.logo.cloud/product/netsis-uyarlama-araclari/803cd896-76fe-4472-9cc8-88f3ad12e44b), and verify the specific vendor version's warehouse, reservation and unit behavior before migration. Compare matching scopes with read-only MSSQL; log field-level discrepancies and observation time without silently changing sources.
