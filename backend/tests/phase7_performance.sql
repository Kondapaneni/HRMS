\set ON_ERROR_STOP on
-- Isolated PostgreSQL only. All synthetic rows are rolled back.
BEGIN;
INSERT INTO public.users(id,email,password,"firstName")
SELECT md5('phase07-user-'||g)::uuid,'phase07-'||g||'@example.invalid','not-a-login-credential','CI fixture'
FROM generate_series(1,1000) AS g;
INSERT INTO public.employee(id,"userId","employeeId","firstName")
SELECT md5('phase07-employee-'||g)::uuid,md5('phase07-user-'||g)::uuid,'EMP-'||(100000+g),'CI fixture'
FROM generate_series(1,1000) AS g;
INSERT INTO public.attendance("employeeId",date)
SELECT md5('phase07-user-'||g)::uuid,date '2026-01-01'+d
FROM generate_series(1,1000) AS g CROSS JOIN generate_series(0,59) AS d;
INSERT INTO public.loan_leads(name,branch,created_at)
SELECT 'CI fixture','branch-'||(g%100),timestamp with time zone '2026-01-01 00:00:00+00'+g*interval '1 minute'
FROM generate_series(1,10000) AS g;
ANALYZE public.attendance;
ANALYZE public.loan_leads;
DO $plan$
DECLARE p jsonb; q text; expected text; n integer;
BEGIN
 SELECT count(*) INTO n FROM public.attendance;
 IF n<>60000 THEN RAISE EXCEPTION 'Unexpected attendance fixture count'; END IF;
 FOR q,expected IN SELECT * FROM (VALUES
 ('SELECT id FROM public.attendance WHERE "employeeId"=md5(''phase07-user-500'')::uuid AND date BETWEEN date ''2026-01-01'' AND date ''2026-01-10''','attendance_employeeId_date_key'),
 ('SELECT "employeeId" FROM public.attendance WHERE date=date ''2026-02-01''','attendance_date_employee_idx'),
 ('SELECT id FROM public.loan_leads WHERE branch=''branch-42'' ORDER BY created_at DESC LIMIT 20','loan_leads_branch_created_idx')
 ) AS cases(sql,idx)
 LOOP
  EXECUTE 'EXPLAIN (ANALYZE, BUFFERS, FORMAT JSON) '||q INTO p;
  IF strpos(p::text,expected)=0 THEN RAISE EXCEPTION 'Expected index not chosen: %; plan: %',expected,p; END IF;
  RAISE NOTICE 'Index %; execution ms %; plan %',expected,p->0->>'Execution Time',p->0->'Plan';
 END LOOP;
END
$plan$;
ROLLBACK;
