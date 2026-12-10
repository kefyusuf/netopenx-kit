# NetOpenX Kit

[Türkçe](README.md) · [![Synthetic acceptance](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml/badge.svg?branch=main)](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) · [MIT](LICENSE)

A local reference project for teams building integrations with Logo Netsis. Try the same dealer portal, stock, pricing, account and order workflows in your language without ERP access or customer data.

**Alpha · Synthetic ERP.** Real Netsis authentication, field mapping and production reads or writes are not supported. This is not an official Logo Yazılım product. [Track real REST verification (#10)](https://github.com/kefyusuf/netopenx-kit/issues/10).

## Quickstart

Run the dashboard with Git, Docker Engine 28+ and Compose:

~~~sh
git clone https://github.com/kefyusuf/netopenx-kit.git
cd netopenx-kit
docker compose up --build
~~~

Open [localhost:8780](http://127.0.0.1:8780) to see two price tiers for the same product, a pending order, and the dealer ledger. The dashboard is read-only; the write simulator runs separately. Stop with `docker compose down`.

## Try your SDK

Each row runs a working example. Start from the repository root. The shared fixture uses Python 3.12 and PHP 8.4 CLI (cURL, PDO SQLite, mbstring). See the respective guide for Composer setup and each language’s prerequisites.

| SDK | Run the same scenarios | Guide |
| --- | --- | --- |
| PHP | `python sdk/conformance/demo_parity.py php` | [PHP CLI](sdk/php/README.md) |
| Laravel | `python sdk/conformance/demo_parity.py laravel` | [Artisan](sdk/laravel/README.md) |
| Node.js, JavaScript / TypeScript | `python sdk/conformance/demo_parity.py node-js node-ts` | [Node.js](sdk/node/README.md) |
| Go | `python sdk/conformance/demo_parity.py go` | [Go](sdk/go/README.md) |
| Ruby | `python sdk/conformance/demo_parity.py ruby` | [Ruby](sdk/ruby/README.md) |
| Rust | `python sdk/conformance/demo_parity.py rust` | [Rust](sdk/rust/README.md) |

Add `--show-results` to print the synthetic JSON responses.

Shared flow: product card, warehouse stock and tier pricing → dealer orders, pending approval, statement, future-due open documents and top products → dealer profile and credit preview → order submission, replay and lost-response reconciliation. For example, a denied order creates no document and a lost response is resolved without a second write.

## Architecture and verification

- [HTTP contracts](contracts/v1/) define the shared data formats. Each SDK owns [its examples and tests](sdk/).
- The [architecture guide](docs/en/gateway-contract.md) explains the read gateway and the separate disposable write lab.
- The [demo and acceptance guide](docs/en/demo-acceptance.md) documents clean-source setup. [GitHub Actions](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) verifies these scenarios and the Docker dashboard.

## Contributing and license

[Contribution guide](CONTRIBUTING.md#english) · [Report a bug](https://github.com/kefyusuf/netopenx-kit/issues) · [MIT license](LICENSE)

Include the command, SDK and runtime version, expected result, and observed result. Do not share customer data, ERP addresses, or credentials.
