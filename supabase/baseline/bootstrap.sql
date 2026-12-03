\set ON_ERROR_STOP on
-- Only on a new, isolated PostgreSQL 17/Supabase database as postgres.
BEGIN;
SET LOCAL search_path TO pg_catalog, public, pg_temp;
DO $guard$
BEGIN
 IF to_regclass('public.users') IS NOT NULL OR to_regclass('public.employee') IS NOT NULL OR to_regclass('private_storage.avatar_files') IS NOT NULL THEN
  RAISE EXCEPTION 'Baseline requires an empty application schema';
 END IF;
 IF NOT EXISTS(SELECT 1 FROM pg_roles WHERE rolname='app_runtime') THEN
  CREATE ROLE app_runtime LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
 END IF;
 IF EXISTS(SELECT 1 FROM pg_roles WHERE rolname='app_runtime' AND (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb OR rolreplication)) THEN
  RAISE EXCEPTION 'Unsafe app_runtime role';
 END IF;
END
$guard$;
CREATE SCHEMA IF NOT EXISTS private_storage AUTHORIZATION postgres;
CREATE SCHEMA IF NOT EXISTS extensions;
CREATE EXTENSION IF NOT EXISTS pgcrypto WITH SCHEMA extensions;
CREATE EXTENSION IF NOT EXISTS "uuid-ossp" WITH SCHEMA extensions;
\ir 10-tables.sql
\ir 20-constraints-indexes.sql
-- As with pg_dump, creation may precede managed service provisioning.
SET LOCAL check_function_bodies = false;
\ir 30-functions.sql
\ir 40-triggers.sql
\ir 50-security.sql
COMMIT;
