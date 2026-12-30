# Clean-install evidence — 2026-12-30

Tested source: [`0193e1f73647b04b786fcd53b17c5d8e97b2b659`](https://github.com/kefyusuf/netopenx-kit/tree/0193e1f73647b04b786fcd53b17c5d8e97b2b659), including the documentation-only adoption roadmap. [Hosted synthetic acceptance](https://github.com/kefyusuf/netopenx-kit/actions/runs/52708087741) on that commit succeeded (six native SDK jobs and two Docker jobs).

Two fresh checkouts on one physical workstation were exercised by an assisted operator, not two independent testers. The Windows and WSL2 clients used the same Docker Desktop Linux engine and therefore shared build cache. Existing unrelated containers were left alone; unique Compose project names isolated both experiments. All test-owned containers were removed afterward.

| Profile | Dashboard | Independent fixture + native Node SDK |
| --- | --- | --- |
| Windows 11 Pro, build 26300; Docker Engine 29.10.2 / Compose 5.8.1; Node 24.22.0 | PASS. First build pulled an updated PHP image; clock was not instrumented. Timed repeat from removed test containers (warm image cache): 92.1 s to verified HTTP 200. Two initial health probes failed, then recovered without changes. | PASS. 56.3 s from build/start through checked SDK output. |
| Ubuntu 26.04.1 LTS on WSL2, Linux 6.18.33.2; same Docker 29.10.2 / Compose 5.8.1 | PASS. 21 s to verified HTTP, warm shared cache. | PASS. 8 s from start through checked SDK output, warm shared cache. |

Time includes build/start and the first verified outcome, not cloning or installing host prerequisites. These are observations from this machine, not performance targets or cross-platform benchmarks.

## Verification

- Dashboard: HTTP 200, `DEMO-SKU`, barcode `0123456789012`, W1 stock `0.000`, 9 units at 1,200.00 TRY per unit and 10 units at 1,100.00 TRY per unit (excluding VAT), B2B-A-002 pending approval and B2B-A-001 present. POST to the dashboard's order-simulation path returned HTTP 404. Published dashboard port was loopback-only. The [actual screen capture](../media/dealer-panel-demo.gif) shows the same Windows run.
- Fixture: separate Compose service on loopback port 8747; no order-lab profile enabled. JavaScript product and stock plus TypeScript quantity-10 price example returned exact expected values: `0123456789012`, `0.000`, `110000` minor units. No npm or Composer install was needed.
- WSL host Node was initially 22.22.1, below the documented 24+ requirement. The operator used an isolated Node 24.22.0 distribution after verifying the official SHA-256, without changing the host runtime. An initial wrapper invocation failed to pass the intended checkout path; a direct documented clone succeeded. This is an assisted pass, not proof that an unaided first-time user can install prerequisites or start the demo.
- No application repair was required on either documented quickstart. No claim is made about clean operating-system installations, macOS, a different Docker engine, network latency, or real ERP.

## Repeat

Follow [the dashboard quickstart](../../README.en.md#quickstart) and then [the Node SDK guide](../../sdk/node/README.md#run-the-examples-from-a-fresh-checkout) separately. For automated verification, use the documented smoke test or an isolated Compose project with `up --build -d --wait`, verify the expected output before stopping, then run `down` on that project only.

Report a successful setup in [#44](https://github.com/kefyusuf/netopenx-kit/issues/44), or use the synthetic demo issue form for a repeatable blocker.

## Boundaries

This run used only fictional fixtures. No Netsis service, credentials, live company data or writes were used. Real contract verification remains [#10](https://github.com/kefyusuf/netopenx-kit/issues/10) and the real connector [#46](https://github.com/kefyusuf/netopenx-kit/issues/46). External tester feedback is still outstanding under #44; neither the two assisted checkouts nor hosted CI substitutes for independent attempts.
