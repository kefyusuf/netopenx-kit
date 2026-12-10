# v0.1 implementation plan

1. Write and run process-level tests in tests/e2e.php, using isolated temporary SQLite files and a real loopback HTTP server. Expect RED until the command and mock are implemented.
2. Add the deliberately synthetic mock in mock/router.php, then wire Laravel console commands, HTTP calls, and a SQLite dispatch ledger. Verify happy path, duplicates, conflicts, validation rejection, lost response, and reconciliation.
3. Document mock vs. vendor contract and deliver a ZIP with locked dependencies (no vendor directory, data, or credentials). Verify the archive and run the demo from it.
