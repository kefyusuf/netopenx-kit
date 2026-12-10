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

From the checkout, start the shared synthetic services with Docker. This command also works in PowerShell and does not require PHP on the host:

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

[Native startup, shutdown, and simulated orders](docs/en/local-fixtures.md).
Each SDK still needs its own runtime; Docker runs the shared services.

In a second terminal at the repository root:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
~~~

Then run the native command for your SDK. See its guide for runtime
requirements and Composer setup for PHP or Laravel. For TypeScript, replace
`node-js/demo.mjs` with `node-ts/demo.mts` in the Node.js command.

| SDK | Example command | Guide |
| --- | --- | --- |
| PHP | `php sdk/php/examples/standalone/bin/gateway profile` | [PHP CLI](sdk/php/README.md) |
| Laravel | `php sdk/laravel/test-app/artisan netsis:demo profile` | [Artisan](sdk/laravel/README.md) |
| Node.js, JavaScript / TypeScript | `node sdk/node/examples/node-js/demo.mjs profile` | [Node.js](sdk/node/README.md) |
| Go | `go -C sdk/go run ./examples/synthetic profile` | [Go](sdk/go/README.md) |
| Ruby | `ruby sdk/ruby/examples/demo.rb profile` | [Ruby](sdk/ruby/README.md) |
| Rust | `cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- profile` | [Rust](sdk/rust/README.md) |

[The shared fixture guide](docs/en/local-fixtures.md) also shows how to
opt in to simulated order writes. SDK demos do not require Python.

Shared flow: product card, warehouse stock and tier pricing → dealer orders, pending approval, statement, future-due open documents and top products → dealer profile and credit preview → order submission, replay and lost-response reconciliation. For example, a denied order creates no document and a lost response is resolved without a second write.

## Architecture and verification

- [HTTP contracts](contracts/v1/) define the shared data formats. Each SDK owns [its examples and tests](sdk/).
- The [architecture guide](docs/en/gateway-contract.md) explains the read gateway and the separate disposable write lab.
- The [demo and acceptance guide](docs/en/demo-acceptance.md) documents clean-source setup. [GitHub Actions](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) runs each SDK’s native tests and the Docker dashboard and SDK fixture smoke tests as separate jobs.

Run a single SDK’s tests, for example with `bash sdk/ruby/tests/run.sh`. Each SDK owns its own `tests/run.sh` entry point.

## Contributing and license

[Contribution guide](CONTRIBUTING.md#english) · [Report a bug](https://github.com/kefyusuf/netopenx-kit/issues) · [MIT license](LICENSE)

Include the command, SDK and runtime version, expected result, and observed result. Do not share customer data, ERP addresses, or credentials.
