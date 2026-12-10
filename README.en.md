# NetOpenX Kit

[Türkçe](README.md) · [![Synthetic acceptance](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml/badge.svg?branch=main)](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) · [MIT](LICENSE)

A multi-language local demo for learning Logo Netsis integration workflows: catalog, warehouse stock, dealer pricing, dealer dashboard and order transfer.

**v0.2.0-alpha.1 · Synthetic data.** Runs against the local simulator only. Real Netsis authentication, field mapping and live reads or writes are not implemented. This is not an official Logo Yazılım package.

## Run the dealer dashboard with Docker

Requires Git, Docker Engine 28+ and the Compose plugin. No PHP or Node.js installation is needed on the host.

~~~sh
git clone https://github.com/kefyusuf/netopenx-kit.git
cd netopenx-kit
docker compose up --build
~~~

Open [http://127.0.0.1:8780](http://127.0.0.1:8780). The demo shows sample warehouse stock, unit prices for two quantities and a pending dealer order. The panel is read-only; order writes and the optional credit preview are disabled. To stop it, run `docker compose down` from the same directory in another terminal.

## Try an SDK without Docker

| SDK | Synthetic demo coverage |
| --- | --- |
| [Node.js · JavaScript and TypeScript](sdk/node/README.md) | Catalog, stock, pricing, five dealer reads and separate profile/credit and order demos |
| [Plain PHP](sdk/php/README.md) · [Laravel](sdk/laravel/README.md) | Catalog, stock, pricing, dealer reads, profile/credit preview and order simulation |
| [Go](sdk/go/README.md) | Catalog, stock, pricing and five dealer reads |
| [Ruby](sdk/ruby/README.md) · [Rust](sdk/rust/README.md) | Health and warehouse stock |

[Demo coverage and acceptance tests](docs/en/demo-acceptance.md) · [Standalone JSON bridge for legacy PHP](docs/en/legacy-php-file-bridge.md) · [Synthetic order transfer and reconciliation](sdk/node/examples/order-lab/README.en.md)

Each SDK has its own `examples/` and `tests/` directories. Shared HTTP behavior tests live under `sdk/conformance/`. PHP and Laravel are separate Composer packages; the examples install from this repository.

## Verification

[GitHub Actions](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) runs SDK acceptance and Docker dashboard tests with synthetic data. Real Netsis compatibility is tracked in the [isolated test-company verification issue](https://github.com/kefyusuf/netopenx-kit/issues/10).
