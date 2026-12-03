DO $retire$
BEGIN
 IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname='hrms_runtime' AND rolcanlogin) THEN RAISE EXCEPTION 'Legacy role is a login role'; END IF;
 IF EXISTS (SELECT 1 FROM pg_shdepend WHERE refclassid='pg_authid'::regclass AND refobjid='hrms_runtime'::regrole) THEN RAISE EXCEPTION 'Legacy role owns or holds privileges on objects'; END IF;
END $retire$;
DROP ROLE hrms_runtime;