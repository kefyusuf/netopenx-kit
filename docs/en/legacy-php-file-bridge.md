# Standalone JSON bridge for legacy PHP

The legacy app writes a JSON file, not a network request. A modern PHP CLI process uses its own Composer installation and connects only to the local simulated ERP. The producer helper uses no Composer package or ERP credential.

See the [Turkish-first setup](../tr/eski-php-dosya-koprusu.md) for the same runnable Bash/WSL2 commands. Install the standalone example, create inbox/processing/results/rejected on one private local filesystem, start the loopback mock with a fixture database, and set the worker's dealer and separate local ledger from trusted configuration. The sample uses one OS account; configure least-privilege access separately in customer deployments.

A job of at most 4 KiB has exactly schema_version, reference, sku, quantity and warehouse. The final filename matches the reference. Only whole amounts are supported in this fixture; no dealer, ERP endpoint, credential or price enters the job. Use the provided helper to publish a complete file atomically without replacing a pending file.

Run php sdk/php/examples/standalone/bin/legacy-spool "$SPOOL" drain to process up to 50 files. One process claims at a time; duplicate references move to rejected, preserving the first result. Unfinished claims are never dispatched a second time. Run the same CLI with reconcile and the reference for a read-only recovery. A matching result is stored as .reconciled.json without overwriting history. An absent ERP record remains unknown.

php sdk/php/tests/spool.php exercises the independent worker, input validation, concurrent claims, lost responses and read-only recovery. The demo does not implement a transaction between legacy order creation and publication. A production integration needs a transactional outbox or audited recovery scan, retention, access controls and real ERP validation.
