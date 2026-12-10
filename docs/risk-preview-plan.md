# Order risk preview

**Historical implementation notes.** Kept for context; old test commands and delivery instructions are not current. See the [maintained demo guide](en/demo-acceptance.md).

1. Add synthetic fixtures and parity tests. Verify RED before adding the command.
2. Add a bounded TRY-only decision preview. Read dealer, price, warehouse stock and dealer risk; deny or defer on explicit reasons. Do not place or reserve orders.
3. Validate scope, freshness, unknown-vs-zero, monetary rounding, exact-limit and over-limit cases. Document why an advisory check is not atomic admission.
4. Preserve the order-transfer demo and publish a stacked draft PR.
