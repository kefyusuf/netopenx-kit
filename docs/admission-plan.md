# Mock order admission and reconciliation

1. Add test with two PHP HTTP servers sharing the same synthetic ERP database; prove RED.
2. Add explicit loopback-only mock writes, synchronous authorization and stock/credit check in the same SQLite transaction.
3. Add a durable local attempt ledger. Never resend an unknown attempt; reconcile by order scope/reference and input fingerprint.
4. Verify race, replay, changed payload, lost response, absence, and prior read/order tests; publish a stacked draft.
