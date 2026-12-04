\set ON_ERROR_STOP on
-- Test fixtures are transactional and run only in the isolated CI database.
BEGIN;
DO $test$
DECLARE u uuid := '10000000-0000-4000-8000-000000000001'; e uuid := '20000000-0000-4000-8000-000000000001'; n integer;
BEGIN
 SELECT count(*) INTO n FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace WHERE s.nspname IN ('public','private_storage') AND c.relkind='r';
 IF n<>43 THEN RAISE EXCEPTION 'Baseline table count mismatch: %',n; END IF;
 IF EXISTS(SELECT 1 FROM pg_class c JOIN pg_namespace s ON s.oid=c.relnamespace WHERE s.nspname IN ('public','private_storage') AND c.relkind='r' AND NOT c.relrowsecurity) THEN RAISE EXCEPTION 'Missing RLS'; END IF;
 IF EXISTS(SELECT 1 FROM pg_roles WHERE rolname='app_runtime' AND (rolsuper OR rolbypassrls OR rolcreaterole OR rolcreatedb OR rolreplication)) OR has_schema_privilege('app_runtime','public','CREATE') THEN RAISE EXCEPTION 'Runtime role privilege escalation'; END IF;
 IF has_table_privilege('anon','public.users','SELECT') OR has_table_privilege('authenticated','public.users','SELECT') OR has_table_privilege('service_role','public.users','SELECT') OR has_function_privilege('anon','public.email_worker_claim()','EXECUTE') THEN RAISE EXCEPTION 'Unauthorized database access'; END IF;
 SELECT count(*) INTO n FROM pg_constraint WHERE conname IN ('attendance_employee_fk','leaves_employee_fk','leave_balances_employee_fk','payslips_employee_fk') AND convalidated AND confdeltype='r' AND confrelid='public.employee'::regclass AND confkey=ARRAY[(SELECT attnum FROM pg_attribute WHERE attrelid='public.employee'::regclass AND attname='userId')]::smallint[];
 IF n<>4 THEN RAISE EXCEPTION 'Employee UUID FK mismatch'; END IF;
 SELECT count(*) INTO n FROM pg_index i JOIN pg_class c ON c.oid=i.indexrelid WHERE c.relname IN ('attendance_date_employee_idx','leaves_status_dates_idx','payslips_period_employee_idx','loan_leads_branch_created_idx','loan_applications_branch_created_idx','sale_leads_branch_created_idx','origination_activities_creator_idx','loan_applications_lead_uuid_idx','loan_documents_application_uuid_idx','applications_candidate_resume_idx','assessments_created_by_idx','assets_assigned_to_idx','department_question_bank_created_by_idx','employee_training_progress_user_id_idx','employee_training_progress_video_id_idx','loan_application_audit_logs_application_idx','training_videos_created_by_idx','leaves_employee_status_start_idx','audit_logs_module_timestamp_idx','audit_logs_action_timestamp_idx') AND i.indisvalid AND i.indisready;
 IF n<>20 THEN RAISE EXCEPTION 'Phase 07 indexes missing'; END IF;
 INSERT INTO public.users(id,email,password,"firstName") VALUES(u,'phase07-fixture@example.invalid','not-a-login-credential','CI fixture');
 INSERT INTO public.employee(id,"userId","employeeId","firstName") VALUES(e,u,'EMP-999999','CI fixture');
 INSERT INTO public.attendance("employeeId",date) VALUES(u,'2026-01-01');
 INSERT INTO public.leaves("employeeId","leaveType","startDate","endDate",days) VALUES(u,'paid','2026-01-02','2026-01-02',1);
 INSERT INTO public.leave_balances("employeeId") VALUES(u);
 INSERT INTO public.payslips("employeeId",month,year) VALUES(u,1,2026);
 BEGIN
  INSERT INTO public.attendance("employeeId",date) VALUES(e,'2026-01-03');
  RAISE EXCEPTION 'Employee row UUID incorrectly accepted';
 EXCEPTION WHEN foreign_key_violation THEN NULL;
 END;
 BEGIN
  DELETE FROM public.employee WHERE id=e;
  RAISE EXCEPTION 'Employee history deletion was not restricted';
 EXCEPTION WHEN foreign_key_violation THEN NULL;
 END;
 RAISE NOTICE 'Phase 07 schema and employee UUID relationship checks passed';
END
$test$;

-- Loan integrity: valid parent references, explicit deletion ordering, legacy compatibility.
DO $loan$
DECLARE l uuid:='30000000-0000-4000-8000-000000000001'; a uuid:='40000000-0000-4000-8000-000000000001'; missing uuid:='50000000-0000-4000-8000-000000000001';
BEGIN
 INSERT INTO public.loan_leads(id,name) VALUES(l,'CI fixture');
 INSERT INTO public.loan_applications(id,lead_id) VALUES(a,l::text);
 INSERT INTO public.loan_documents(application_id,slot_key,url) VALUES(a::text,'applicant_photo',a::text||'/'||repeat('a',48)||'.webp');
 IF NOT EXISTS(SELECT 1 FROM public.loan_documents WHERE application_uuid=a) THEN RAISE EXCEPTION 'Generated document reference missing'; END IF;
 BEGIN
  INSERT INTO public.loan_applications(lead_id) VALUES(missing::text);
  RAISE EXCEPTION 'Orphan lead accepted';
 EXCEPTION WHEN foreign_key_violation THEN NULL;
 END;
 BEGIN
  DELETE FROM public.loan_leads WHERE id=l;
  RAISE EXCEPTION 'Referenced lead deleted';
 EXCEPTION WHEN foreign_key_violation THEN NULL;
 END;
 BEGIN
  INSERT INTO public.loan_documents(application_id,slot_key,url) VALUES(missing::text,'applicant_photo',missing::text||'/'||repeat('a',48)||'.webp');
  SET CONSTRAINTS loan_documents_application_uuid_fk IMMEDIATE;
  RAISE EXCEPTION 'Orphan loan document accepted';
 EXCEPTION WHEN foreign_key_violation THEN NULL;
 END;
 SET CONSTRAINTS loan_documents_application_uuid_fk DEFERRED;
 DELETE FROM public.loan_documents WHERE application_uuid=a;
 DELETE FROM public.loan_applications WHERE id=a;
 SET CONSTRAINTS loan_documents_application_uuid_fk IMMEDIATE;
 -- Existing main's parent-first transaction remains supported until deployment.
 INSERT INTO public.loan_applications(id,lead_id) VALUES(a,l::text);
 INSERT INTO public.loan_documents(application_id,slot_key,url) VALUES(a::text,'applicant_photo',a::text||'/'||repeat('a',48)||'.webp');
 SET CONSTRAINTS loan_documents_application_uuid_fk DEFERRED;
 DELETE FROM public.loan_applications WHERE id=a;
 DELETE FROM public.loan_documents WHERE application_id=a::text;
 SET CONSTRAINTS loan_documents_application_uuid_fk IMMEDIATE;
 DELETE FROM public.loan_leads WHERE id=l;
 RAISE NOTICE 'Loan integrity and both deletion orders passed';
END
$loan$;

-- Phase 09D: verify the restored schema's date contracts, independent of session timezone.
DO $dates$
DECLARE n integer; zone text;
BEGIN
 SELECT count(*) INTO n FROM information_schema.columns
 WHERE table_schema='public' AND data_type='date' AND
 ( (table_name='attendance' AND column_name='date')
 OR (table_name='employee' AND column_name IN ('joinDate','dateOfBirth'))
 OR (table_name='leaves' AND column_name IN ('startDate','endDate'))
 OR (table_name='company_holidays' AND column_name='holidayDate') );
 IF n<>6 THEN RAISE EXCEPTION 'Business calendar DATE contract changed'; END IF;
 SELECT count(*) INTO n FROM information_schema.columns
 WHERE table_schema='public' AND table_name='attendance' AND column_name IN ('checkIn','checkOut')
 AND data_type='timestamp without time zone';
 IF n<>2 THEN RAISE EXCEPTION 'Legacy IST punch timestamp contract changed'; END IF;
 SELECT count(*) INTO n FROM information_schema.columns
 WHERE table_schema='public' AND table_name='shift_times' AND column_name IN ('startTime','endTime')
 AND data_type='time without time zone';
 IF n<>2 THEN RAISE EXCEPTION 'Shift wall clock contract changed'; END IF;
 FOREACH zone IN ARRAY ARRAY['UTC','Asia/Kolkata','America/Los_Angeles','Pacific/Auckland'] LOOP
   PERFORM set_config('TimeZone',zone,true);
   IF (timestamptz '2026-12-31 18:30:00+00' AT TIME ZONE 'Asia/Kolkata')::date<>date '2027-01-01'
     OR (timestamptz '2026-12-31 18:29:59+00' AT TIME ZONE 'Asia/Kolkata')::date<>date '2026-12-31'
     THEN RAISE EXCEPTION 'IST date boundary changed in %',zone; END IF;
   IF (timestamp '2027-01-01 09:30:00' AT TIME ZONE 'Asia/Kolkata')<>timestamptz '2027-01-01 04:00:00+00'
     THEN RAISE EXCEPTION 'Legacy punch instant changed in %',zone; END IF;
   IF date '2028-02-28'+1<>date '2028-02-29' OR date '2028-02-29'+1<>date '2028-03-01'
     THEN RAISE EXCEPTION 'Leap-day arithmetic changed in %',zone; END IF;
 END LOOP;
 PERFORM set_config('TimeZone','UTC',true);
 RAISE NOTICE 'Phase 09D schema and four-timezone date contracts passed';
END
$dates$;

ROLLBACK;
