# Language-neutral NetOpenX gateway: M0

[Turkish](../tr/ag-gecidi-sozlesmesi.md) · [Architecture decision](../adr/0001-language-neutral-gateway.md)

This consumer contract is separate from Logo's NetOpenX REST API.
M0 does not ship a gateway server or new SDK. Existing standalone PHP
and Laravel demo commands are unchanged.

- GET /v1/health identifies gateway readiness only, not ERP availability.
- GET /v1/catalog/items/{sku}/warehouses/{warehouse}/stock reads one
  item/warehouse within server-derived company, branch and dealer scope.
  Not found and out of scope both return 404; unverified stock returns 503.
- Known zero is a 200 with "0.000". Consumers must preserve quantities
  as fixed-three-decimal text rather than binary floating point.

Version [OpenAPI](../../contracts/v1/openapi.json) and
[the five synthetic cases](../../contracts/v1/examples.json) together.
Install tests/contract/requirements.txt into a Python environment, then run
python tests/contract/verify.py from the repository root. This checks example
data, response schemas and negative cases; it does not exercise HTTP auth,
live inventory or the Netsis service.
