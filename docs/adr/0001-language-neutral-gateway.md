# ADR 0001: A language-neutral NetOpenX gateway

Status: accepted for the local demo.

## Decision

Evolve the existing repository in place. Keep its private visibility, Git
history, issues, PRs, Composer identity and runnable PHP/Laravel demo.
Do not move packages during M0. The repository name is netopenx-kit. The Go module follows the current
repository path before its first publication. Composer and npm package names
are unchanged; publishing packages is a separate decision.

Define a consumer-facing HTTP/JSON contract independently of Logo's raw
REST payloads. A gateway installed in the customer's network owns ERP
credentials, dealer/company/branch policy, pricing, stock and order writes.
Language SDKs implement transport and domain decoding. A new SDK may add
its own package metadata, examples and conformance adapter without changing
other SDKs. PHP and Laravel share one PHP client; JavaScript and TypeScript
share one npm distribution. Go should be the first non-PHP/non-Node
conformance client, followed by Rust and Ruby as demand warrants.

## Trade-offs and release gates

A gateway is one additional process to deploy and monitor. Independent
direct-to-ERP SDKs would avoid that process but duplicate the most
sensitive business decisions and require separate ERP verification.
A new repository would discard visible project context with no benefit to
the first implementation slice.

M0 adds only an OpenAPI draft and offline example checks. M1 implements a
loopback fixture gateway and starts runtime parity checks. Laravel and the
standalone legacy workflow must keep working independently of Node. Later
phases cover dealer reads and order flow. Real ERP behavior depends on the
isolated test-company verification in issue #10. Do not label a mock pass as
NetOpenX compatibility. Do not publish SDKs, enable production access or
change the current default branch as part of this ADR.

## Later layout update

The initial root PHP package was moved to `sdk/php` without changing its
Composer identifier. The Laravel adapter now has its own package under
`sdk/laravel`. Examples, simulations and the shared conformance runner are
under `sdk/`; contracts and documentation stay language-neutral at the root.
