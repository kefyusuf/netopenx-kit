# Catalog and warehouse availability

**Historical implementation notes.** Kept for context; old test commands and delivery instructions are not current. See the [maintained demo guide](en/demo-acceptance.md).

1. Add loopback fixtures and process-level parity tests; run RED before the new commands exist.
2. Add a typed product card and a warehouse snapshot. Keep the older item card command unchanged. Check scope, decimal quantity inputs, freshness, and error shapes.
3. Connect both standalone PHP and Laravel. Document the synthetic contract and preserve the order simulation. Run parity and the prior order suite before opening a stacked PR.
