# Synthetic demo scenarios and acceptance

[Türkçe](../tr/demo-kabul.md)

PHP, Laravel, JavaScript, TypeScript, Go, Ruby and Rust run the same
scenarios through their own client code. They share the data, HTTP contract
and expected outcome, while API style, types and error handling stay
language-specific. The Docker dealer dashboard is a separate, read-only
Node.js example.

## Try one SDK

[Start the shared fixture](local-fixtures.md) and use the [SDK’s native command](../../README.en.md#try-your-sdk).

## Synthetic example coverage

- Product card, warehouse stock (exact decimal and confirmed zero), and two price tiers
- Dealer orders, pending portal approval, account movements, open future-due documents and top products
- Dealer profile and isolation, and a credit preview that grants no write access
- No document for a denied order; acceptance, exact replay, conflicting replay and read-only lost-response reconciliation

The respective SDK’s `tests/` directory contains deeper runtime-specific tests.

## SDK tests

From the repository root, run one SDK’s tests with, for example,
`bash sdk/ruby/tests/run.sh`. PHP, Laravel, Node.js, Go and Rust have their
own `tests/run.sh` entry points. Each requires its own runtime, not the
other SDKs. If every runtime is available, `bash sdk/acceptance.sh`
runs these independent suites. The Docker dashboard smoke test runs
separately in GitHub Actions.

[Separate test-company verification (#10)](https://github.com/kefyusuf/netopenx-kit/issues/10)
is required for live ERP claims. Publishing and production deployment are
separate decisions.
