# Public schema catalog baseline

Captured from live PostgreSQL 17 after the Phase 07 employee-integrity migration. The SQL emits sorted definition fingerprints (not application data or secrets) for tables, columns, constraints, indexes, RLS policies, triggers, functions and sequence configuration. Compare output to `catalog-fingerprint.json` using an administrative connection with the same search path. Differences require investigation and a reviewed migration; do not overwrite the baseline blindly.

This is a drift-detection baseline, **not** a restorable SQL dump. A full schema-only export and clean-database restore rehearsal are still required. Managed Supabase schemas, extensions, Vault secret contents, cron jobs and storage objects are not included. Do not commit data, credentials or Vault secrets. Keep legacy incremental migrations unchanged.
