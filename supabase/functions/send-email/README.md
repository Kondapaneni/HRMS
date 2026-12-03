# Email worker deployment boundary

This source is synchronized from the active Supabase send-email version 6 (2026-12-03).
Deploy with the same configuration: verify_jwt=false because this scheduled worker uses its own authorization token, verified by email_worker_authorized before any queue claim. Never deploy the historical arbitrary-payload relay.

The worker claims a single eligible database queue row through email_worker_claim, sends only that row, and records the outcome through email_worker_finish. Its authorization token is stored in Vault and must never appear in repository files or browser bundles. All three RPCs are executable by service_role and not by anon or authenticated, as verified on the active database. Do not grant service_role direct CRUD on application tables.

Configure SMTP credentials and scheduling in the deployment platform. Actual delivery verification is deferred to Phase 10, per project policy. This source sync does not redeploy or change the current working email function.
