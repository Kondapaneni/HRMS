CREATE TABLE public.candidate_resumes (
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
 candidate_id uuid NOT NULL REFERENCES public.users(id),
 storage_key text NOT NULL UNIQUE CHECK (storage_key ~ ('^'||candidate_id::text||'/[a-f0-9]{48}\.(pdf|doc|docx)$')),
 display_name text NOT NULL CHECK (char_length(display_name) BETWEEN 1 AND 160),
 active boolean NOT NULL DEFAULT true,
 is_primary boolean NOT NULL DEFAULT false CHECK(active OR NOT is_primary),
 created_at timestamptz NOT NULL DEFAULT now(),
 UNIQUE(candidate_id,id)
);
CREATE INDEX candidate_resumes_active_idx ON public.candidate_resumes(candidate_id,active,created_at);
CREATE UNIQUE INDEX candidate_resumes_one_primary_idx ON public.candidate_resumes(candidate_id) WHERE active AND is_primary;
ALTER TABLE public.candidate_resumes ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.candidate_resumes FORCE ROW LEVEL SECURITY;
REVOKE ALL ON public.candidate_resumes FROM PUBLIC,anon,authenticated,service_role,app_runtime;
GRANT SELECT,INSERT,UPDATE ON public.candidate_resumes TO app_runtime;
CREATE POLICY runtime_candidate_resumes ON public.candidate_resumes FOR ALL TO app_runtime USING (true) WITH CHECK (true);
ALTER TABLE public.applications ADD COLUMN resume_id uuid,
 ADD CONSTRAINT applications_candidate_resume_fk FOREIGN KEY (candidate_id,resume_id) REFERENCES public.candidate_resumes(candidate_id,id),
 ADD CONSTRAINT applications_no_external_resume_ck CHECK(resume_url IS NULL OR resume_url='') NOT VALID;
ALTER TABLE public.applications VALIDATE CONSTRAINT applications_no_external_resume_ck;
ALTER TABLE public.candidate_profiles ADD CONSTRAINT candidate_profiles_no_external_resume_ck CHECK(resume_url IS NULL OR resume_url IN ('','[]','null')) NOT VALID;
ALTER TABLE public.candidate_profiles VALIDATE CONSTRAINT candidate_profiles_no_external_resume_ck;
CREATE INDEX applications_resume_id_idx ON public.applications(resume_id);
ALTER TABLE private_storage.media_file_tickets DROP CONSTRAINT media_file_tickets_bucket_check,
 DROP CONSTRAINT media_file_tickets_mime_check,
 DROP CONSTRAINT media_file_tickets_object_key_check,
 ADD CONSTRAINT media_file_tickets_bucket_check CHECK (bucket IN ('holidays','expenses','attendance','job_descriptions','offer_letters','resumes')),
 ADD CONSTRAINT media_file_tickets_mime_check CHECK (mime IN ('image/jpeg','image/png','image/webp','application/pdf','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document')),
 ADD CONSTRAINT media_file_tickets_object_key_check CHECK(object_key ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.(jpg|png|webp|pdf|doc|docx)$'),
 ADD CONSTRAINT media_resume_type_ck CHECK ((bucket='resumes' AND mime IN ('application/pdf','application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document') AND object_key ~ '\.(pdf|doc|docx)$') OR (bucket<>'resumes' AND mime NOT IN ('application/msword','application/vnd.openxmlformats-officedocument.wordprocessingml.document') AND object_key !~ '\.(doc|docx)$'));
CREATE OR REPLACE FUNCTION private_storage.enqueue_orphan_file_cleanup()
RETURNS integer LANGUAGE plpgsql SECURITY INVOKER SET search_path='' AS $f$
DECLARE r record; token text; total integer:=0;
BEGIN
 FOR r IN
 SELECT o.bucket_id,o.name FROM storage.objects o
 WHERE o.created_at<now()-interval '24 hours'
 AND (
  (o.bucket_id='candidate_documents' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.pdf$' AND NOT EXISTS(SELECT 1 FROM public.candidate_documents d WHERE d.file_path=o.name))
  OR (o.bucket_id='holidays' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.(jpg|png|webp)$' AND NOT EXISTS(SELECT 1 FROM public.company_holidays h WHERE h."holidayImage"=o.name))
  OR (o.bucket_id='expenses' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.(jpg|png|webp|pdf)$' AND NOT EXISTS(SELECT 1 FROM public.expenses e WHERE e.bill_url=o.name))
  OR (o.bucket_id='job_descriptions' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.pdf$' AND NOT EXISTS(SELECT 1 FROM public.jobs j WHERE j.description_pdf_url=o.name))
  OR (o.bucket_id='offer_letters' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.pdf$' AND NOT EXISTS(SELECT 1 FROM public.applications a WHERE a.offer_letter_key=o.name))
  OR (o.bucket_id='resumes' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.(pdf|doc|docx)$' AND NOT EXISTS(
    SELECT 1 FROM public.candidate_resumes r WHERE r.storage_key=o.name AND (r.active OR EXISTS(SELECT 1 FROM public.applications a WHERE a.resume_id=r.id AND a.candidate_id=r.candidate_id))
  ))
  OR (
    o.bucket_id='attendance' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.webp$'
    AND NOT EXISTS(SELECT 1 FROM public.attendance a WHERE (a."checkInPhoto"=o.name OR a."checkOutPhoto"=o.name))
    AND NOT EXISTS(SELECT 1 FROM public.attendance_punches p WHERE p.photo=o.name)
  )
 )
 ORDER BY o.created_at,o.id LIMIT 10
 LOOP
  token:=encode(extensions.gen_random_bytes(32),'hex');
  IF r.bucket_id='candidate_documents' THEN
   INSERT INTO private_storage.candidate_file_tickets(token_hash,operation,object_key) VALUES(encode(extensions.digest(token,'sha256'),'hex'),'delete',r.name);
   PERFORM net.http_post(url:='https://usivcbuuolajkajkyvoh.supabase.co/functions/v1/candidate-files',
     headers:=jsonb_build_object('Content-Type','application/json','X-File-Ticket',token,'X-File-Operation','delete'),body:='{}'::jsonb,timeout_milliseconds:=15000);
  ELSE
   INSERT INTO private_storage.media_file_tickets(token_hash,operation,bucket,object_key,mime)
   VALUES(encode(extensions.digest(token,'sha256'),'hex'),'delete',r.bucket_id,r.name,CASE split_part(r.name,'.',2) WHEN 'jpg' THEN 'image/jpeg' WHEN 'png' THEN 'image/png' WHEN 'webp' THEN 'image/webp' WHEN 'doc' THEN 'application/msword' WHEN 'docx' THEN 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' ELSE 'application/pdf' END);
   PERFORM net.http_post(url:='https://usivcbuuolajkajkyvoh.supabase.co/functions/v1/private-media',
     headers:=jsonb_build_object('Content-Type','application/json','X-File-Ticket',token,'X-File-Operation','delete'),body:='{}'::jsonb,timeout_milliseconds:=15000);
  END IF;
  total:=total+1;
 END LOOP;
 RETURN total;
END $f$;
REVOKE ALL ON FUNCTION private_storage.enqueue_orphan_file_cleanup() FROM PUBLIC,anon,authenticated,service_role,app_runtime;