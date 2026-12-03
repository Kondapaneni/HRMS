DO $rename$
BEGIN
 IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname='app_runtime') OR NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='hrms_runtime' AND NOT rolcanlogin) THEN
  RAISE EXCEPTION 'Unexpected runtime role state';
 END IF;
END $rename$;
ALTER ROLE hrms_runtime RENAME TO app_runtime;
-- Temporary non-login compatibility role for the currently deployed application.
CREATE ROLE hrms_runtime NOLOGIN NOINHERIT NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
GRANT app_runtime TO hrms_runtime WITH INHERIT TRUE, SET FALSE, ADMIN FALSE;
GRANT hrms_runtime TO postgres WITH SET TRUE, INHERIT FALSE;
