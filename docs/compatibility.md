# Compatibility evidence

| Path | Verified | Evidence |
|---|---|---|
| PHP-only install | PHP 8.4.28 + cURL | isolated Composer consumer; no Laravel dependency installed |
| Laravel install | Laravel 13.46.0 / PHP 8.4.28 | provider discovered in separate application |
| PHP 8.3 | dependency-resolution target | not runtime-tested |
| Real NetOpenX | not tested | endpoint names are a reference; auth and JSON in this alpha are synthetic |

[NetOpenX REST endpoint reference](https://polaris.logo.cloud/product/netsis-uyarlama-araclari/803cd896-76fe-4472-9cc8-88f3ad12e44b).
