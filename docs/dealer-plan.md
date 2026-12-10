# Dealer account and quote

**Historical implementation notes.** Kept for context; old test commands and delivery instructions are not current. See the [maintained demo guide](en/demo-acceptance.md).

1. Exercise two synthetic identities through both entry points. Verify RED before implementation.
2. Bind a known, app-selected demo subject to a dealer and shop scope. Fetch its profile and price without accepting a dealer/account code from command input. Validate upstream scope and response.
3. Prove two different dealer prices, quantity bands, context mismatch refusal, not found, expiry, and missing/unknown identity. Run the historical order suite and publish a stacked draft.
