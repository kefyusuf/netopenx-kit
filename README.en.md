# NetOpenX Kit

[Adoption roadmap](ROADMAP.md)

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

### Preview and feedback

![Synthetic dealer dashboard: two quantity price tiers, pending order and dealer ledger](docs/media/dealer-panel-demo.gif)

Actual screen capture of the local synthetic dashboard; no live ERP data. Try the quickstart above. If setup works, leave a short [tester check-in on #44](https://github.com/kefyusuf/netopenx-kit/issues/44): OS, commit (`git rev-parse --short HEAD`), panel or SDK path, success, and whether you needed help. If blocked, use the [synthetic demo setup report](https://github.com/kefyusuf/netopenx-kit/issues/new?template=synthetic-demo.yml).

[Clean-install evidence](docs/en/clean-install-evidence.md) records tested profiles and limits; it is not real Netsis verification.

## SDK guides

Start the shared synthetic service separately from the dashboard, from the repository root:

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

[PHP](sdk/php/README.md) · [Laravel](sdk/laravel/README.md) · [Node.js (JavaScript / TypeScript)](sdk/node/README.md) · [Go](sdk/go/README.md) · [Ruby](sdk/ruby/README.md) · [Rust](sdk/rust/README.md)

[Native setup, shutdown, and simulated orders](docs/en/local-fixtures.md)

## Architecture and verification

- [HTTP contracts](contracts/v1/) define the shared data formats. Each SDK owns [its examples and tests](sdk/).
- The [architecture guide](docs/en/gateway-contract.md) explains the read gateway and the separate disposable write lab.
- The [demo and acceptance guide](docs/en/demo-acceptance.md) documents clean-source setup. [GitHub Actions](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) runs each SDK’s native tests and the Docker dashboard and SDK fixture smoke tests as separate jobs.

Run a single SDK’s tests, for example with `bash sdk/ruby/tests/run.sh`. Each SDK owns its own `tests/run.sh` entry point.

## Contributing and license

[Contribution guide](CONTRIBUTING.md#english) · [Report a bug](https://github.com/kefyusuf/netopenx-kit/issues) · [MIT license](LICENSE)

Include the command, SDK and runtime version, expected result, and observed result. Do not share customer data, ERP addresses, or credentials.
