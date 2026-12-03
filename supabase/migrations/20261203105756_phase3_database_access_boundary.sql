SET LOCAL lock_timeout='5s';
-- Phase 03: server-mediated database access.
-- PostgreSQL administrator and cron retain their existing administrative access.
DO $role$
BEGIN
 IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='hrms_runtime') THEN
  CREATE ROLE hrms_runtime NOLOGIN NOINHERIT NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
 END IF;
END $role$;
GRANT hrms_runtime TO postgres WITH SET TRUE;
GRANT USAGE ON SCHEMA public TO hrms_runtime;
GRANT CONNECT ON DATABASE postgres TO hrms_runtime;
ALTER ROLE hrms_runtime SET search_path TO pg_catalog,public,pg_temp;
ALTER ROLE hrms_runtime SET statement_timeout TO '20s';
ALTER ROLE hrms_runtime SET lock_timeout TO '5s';
ALTER ROLE hrms_runtime SET idle_in_transaction_session_timeout TO '30s';
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM PUBLIC,anon,authenticated,service_role;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM PUBLIC,anon,authenticated,service_role;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA public FROM PUBLIC,anon,authenticated,service_role;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON TABLES FROM PUBLIC,anon,authenticated,service_role;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON SEQUENCES FROM PUBLIC,anon,authenticated,service_role;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres IN SCHEMA public REVOKE ALL ON FUNCTIONS FROM anon,authenticated,service_role;
ALTER DEFAULT PRIVILEGES FOR ROLE postgres REVOKE EXECUTE ON FUNCTIONS FROM PUBLIC;
-- Only explicitly approved relations receive runtime access. No schema creation or truncate.
DO $pol$
DECLARE t text;
BEGIN
 FOREACH t IN ARRAY ARRAY['application_timeline','applications','assessment_attempts','assessments','assets','attendance','attendance_punches','auth_sessions','branches','candidate_documents','candidate_profiles','company_holidays','department_question_bank','employee','employee_training_progress','expenses','geofences','global_settings','jobs','leave_balances','leaves','loan_application_audit_logs','loan_applications','loan_documents','loan_leads','mfa_backup_codes','mfa_secrets','origination_activities','payslips','portal_item_reads','rate_limits','sale_leads','shift_times','training_videos','user_feature_access','users'] LOOP
  EXECUTE format('ALTER TABLE public.%I ENABLE ROW LEVEL SECURITY',t);
  EXECUTE format('ALTER TABLE public.%I FORCE ROW LEVEL SECURITY',t);
  EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON public.%I TO hrms_runtime',t);
  EXECUTE format('CREATE POLICY runtime_backend_access ON public.%I FOR ALL TO hrms_runtime USING (true) WITH CHECK (true)',t);
 END LOOP;
END $pol$;
ALTER TABLE public.audit_logs FORCE ROW LEVEL SECURITY;
GRANT SELECT,INSERT ON public.audit_logs TO hrms_runtime;
CREATE POLICY runtime_audit_read ON public.audit_logs FOR SELECT TO hrms_runtime USING (true);
CREATE POLICY runtime_audit_append ON public.audit_logs FOR INSERT TO hrms_runtime WITH CHECK (true);
ALTER TABLE public.email_queue FORCE ROW LEVEL SECURITY;
GRANT INSERT (to_email,subject,body) ON public.email_queue TO hrms_runtime;
CREATE POLICY runtime_email_enqueue ON public.email_queue FOR INSERT TO hrms_runtime
WITH CHECK (status='pending' AND attempt_count=0 AND claim_token IS NULL AND claimed_at IS NULL AND sent_at IS NULL);
GRANT USAGE ON SEQUENCE public.global_settings_id_seq,public.rate_limits_id_seq TO hrms_runtime;
-- Limit sensitive operations to server roles. Email worker uses only these three RPCs.
GRANT EXECUTE ON FUNCTION public.email_worker_authorized(text), public.email_worker_claim(), public.email_worker_finish(uuid,uuid,text,text) TO service_role;
-- Runtime can compute an OTP digest but cannot read any Vault value.
ALTER FUNCTION public.auth_otp_digest(uuid,text) SECURITY DEFINER;
GRANT EXECUTE ON FUNCTION public.auth_otp_digest(uuid,text) TO hrms_runtime;
GRANT EXECUTE ON FUNCTION public.bump_auth_version(),public.revoke_on_mfa_change() TO hrms_runtime;
REVOKE SELECT ON vault.decrypted_secrets FROM service_role;
-- Preserve existing human-readable employee IDs.
CREATE UNIQUE INDEX IF NOT EXISTS users_email_normalized_unique_idx ON public.users (lower(btrim(email)));
ALTER TABLE public.users ADD CONSTRAINT users_email_nonblank_ck CHECK (btrim(email)<>'');
ALTER TABLE public.users ADD CONSTRAINT users_auth_version_positive_ck CHECK (auth_version>0);
ALTER TABLE public.employee ADD CONSTRAINT employee_salary_nonnegative_ck CHECK (salary>=0);
ALTER TABLE public.employee ADD CONSTRAINT employee_no_self_manager_ck CHECK ("managerId" IS NULL OR "managerId"<>id);
ALTER TABLE public.expenses ADD CONSTRAINT expenses_amount_nonnegative_ck CHECK (amount>=0);
ALTER TABLE public.geofences ADD CONSTRAINT geofences_latitude_range_ck CHECK (latitude BETWEEN -90 AND 90);
ALTER TABLE public.geofences ADD CONSTRAINT geofences_longitude_range_ck CHECK (longitude BETWEEN -180 AND 180);
ALTER TABLE public.email_queue ADD CONSTRAINT email_queue_status_ck CHECK (status IN ('pending','processing','processed','failed','expired','needs_review'));
ALTER TABLE public.email_queue ADD CONSTRAINT email_queue_attempts_ck CHECK (attempt_count BETWEEN 0 AND 5);
ALTER TABLE public.mfa_secrets ADD CONSTRAINT mfa_last_step_nonnegative_ck CHECK (last_used_step>=0);
