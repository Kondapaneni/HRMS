ALTER TABLE private_storage.media_file_tickets DROP CONSTRAINT media_file_tickets_bucket_check,
 ADD CONSTRAINT media_file_tickets_bucket_check CHECK (bucket IN ('holidays','expenses','attendance','job_descriptions')),
 ADD CONSTRAINT media_job_description_pdf_only_ck CHECK (bucket <> 'job_descriptions' OR (mime='application/pdf' AND object_key ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.pdf$'));
ALTER TABLE public.jobs ADD CONSTRAINT jobs_private_description_key_ck CHECK (description_pdf_url IS NULL OR description_pdf_url='' OR description_pdf_url ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.pdf$') NOT VALID;
ALTER TABLE public.jobs VALIDATE CONSTRAINT jobs_private_description_key_ck;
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
   VALUES(encode(extensions.digest(token,'sha256'),'hex'),'delete',r.bucket_id,r.name,CASE split_part(r.name,'.',2) WHEN 'jpg' THEN 'image/jpeg' WHEN 'png' THEN 'image/png' WHEN 'webp' THEN 'image/webp' ELSE 'application/pdf' END);
   PERFORM net.http_post(url:='https://usivcbuuolajkajkyvoh.supabase.co/functions/v1/private-media',
     headers:=jsonb_build_object('Content-Type','application/json','X-File-Ticket',token,'X-File-Operation','delete'),body:='{}'::jsonb,timeout_milliseconds:=15000);
  END IF;
  total:=total+1;
 END LOOP;
 RETURN total;
END $f$;
REVOKE ALL ON FUNCTION private_storage.enqueue_orphan_file_cleanup() FROM PUBLIC,anon,authenticated,service_role,app_runtime;