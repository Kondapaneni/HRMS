# Database runtime access boundary (Phase 03)

The application tables are server-mediated. Browser roles and the Supabase service role have no direct CRUD grants on public application tables. The service role can invoke only the designated mail worker RPCs in public. Managed Auth and Storage schemas are not included in this migration.

The `hrms_runtime` role has no RLS bypass, database creation, role creation, replication or public schema DDL privilege. Its RLS policies deliberately allow the trusted PHP backend to implement application authorization. They are not per-user or per-tenant policies. Email queue access is insert-only for the backend; audit logs are append/read-only.

Existing PostgreSQL admin credentials are temporarily used to connect and then SET ROLE to hrms_runtime. This is a transitional safeguard, not a replacement for a separate login credential: RESET ROLE can restore the original session user's privileges. To finish the credential cutover, provision a strong dedicated login password in Supabase and update Render DB_USERNAME and DB_PASSWORD directly in secret settings. Shared pooler usernames are hrms_runtime.<project-ref> on port 5432. Never commit a password. Confirm actual login and effective roles both equal hrms_runtime.

TLS is required. Configure DB_SSLMODE=verify-full and DB_SSLROOTCERT with the official Supabase CA file on the server to enable hostname verification. Do not disable TLS. Existing prepared-statement emulation remains for compatibility with repeated named parameters; native-prepare conversion requires a separate query regression audit.

The Vault view is owned by supabase_admin. Removing the inherited/managed service_role grant was not verified; do not assume it is removed. The runtime role has no Vault access, and OTP computation is restricted to a scoped RPC.

Database row-level authorization remains dependent on Phase 02 backend controls. No employee ID type changes are made. Existing jobs and managed platform objects are preserved.
