# Legacy JSON spool

1. Prove RED on a missing standalone spool runner. Exercise final publication, two workers, duplicate input, rejected fields, lost response and explicit recovery.
2. Keep producer dependency-free. Publish complete JSON without overwriting an existing handoff.
3. Claim work once, write results atomically, quarantine duplicates, and never dispatch a previously claimed job during recovery. Only reconcile against the active mock ERP.
4. Run prior admission/read examples and deliver a stacked draft PR with bilingual deployment notes.
