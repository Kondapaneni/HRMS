CREATE TABLE private_storage.avatar_files (
 kind text NOT NULL CHECK(kind IN ('employee','candidate')),
 owner_id uuid NOT NULL,
 storage_key text NOT NULL UNIQUE CHECK(storage_key ~ ('^'||owner_id::text||'/[a-f0-9]{48}\.webp$')),
 display_url text GENERATED ALWAYS AS ('/api/media/avatars/'||kind||'/'||owner_id::text||'/'||split_part(split_part(storage_key,'/',2),'.',1)) STORED,
 PRIMARY KEY(kind,owner_id)
);
ALTER TABLE private_storage.avatar_files ENABLE ROW LEVEL SECURITY;
ALTER TABLE private_storage.avatar_files FORCE ROW LEVEL SECURITY;
REVOKE ALL ON private_storage.avatar_files FROM PUBLIC,anon,authenticated,service_role,app_runtime;
GRANT SELECT,INSERT,UPDATE ON private_storage.avatar_files TO app_runtime;
CREATE POLICY avatar_runtime ON private_storage.avatar_files FOR ALL TO app_runtime USING (true) WITH CHECK (true);
ALTER TABLE public.employee ADD CONSTRAINT employee_private_avatar_ck CHECK(coalesce(avatar,'')='' OR avatar ~ ('^/api/media/avatars/employee/'||id::text||'/[a-f0-9]{48}$')) NOT VALID;
ALTER TABLE public.employee VALIDATE CONSTRAINT employee_private_avatar_ck;
ALTER TABLE public.candidate_profiles ADD CONSTRAINT candidate_private_avatar_ck CHECK(coalesce(avatar_url,'')='' OR avatar_url ~ ('^/api/media/avatars/candidate/'||user_id::text||'/[a-f0-9]{48}$')) NOT VALID;
ALTER TABLE public.candidate_profiles VALIDATE CONSTRAINT candidate_private_avatar_ck;
ALTER TABLE private_storage.media_file_tickets DROP CONSTRAINT media_file_tickets_bucket_check,
 ADD CONSTRAINT media_file_tickets_bucket_check CHECK (bucket IN ('holidays','expenses','attendance','job_descriptions','offer_letters','resumes','training_videos','avatars')),
 ADD CONSTRAINT media_avatar_type_ck CHECK(bucket<>'avatars' OR (mime IN ('image/jpeg','image/png','image/webp') AND object_key ~ '\.(jpg|png|webp)$'));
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
  OR (o.bucket_id='training_videos' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.(mp4|mov|webm)$' AND NOT EXISTS(SELECT 1 FROM public.training_videos v WHERE v.video_url=o.name))
  OR (o.bucket_id='avatars' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.webp$' AND NOT EXISTS(
    SELECT 1 FROM private_storage.avatar_files a WHERE a.storage_key=o.name AND
    ((a.kind='employee' AND EXISTS(SELECT 1 FROM public.employee e WHERE e.id=a.owner_id AND e.avatar=a.display_url)) OR
     (a.kind='candidate' AND EXISTS(SELECT 1 FROM public.candidate_profiles cp WHERE cp.user_id=a.owner_id AND cp.avatar_url=a.display_url)))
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
   VALUES(encode(extensions.digest(token,'sha256'),'hex'),'delete',r.bucket_id,r.name,CASE split_part(r.name,'.',2) WHEN 'jpg' THEN 'image/jpeg' WHEN 'png' THEN 'image/png' WHEN 'webp' THEN 'image/webp' WHEN 'doc' THEN 'application/msword' WHEN 'docx' THEN 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' WHEN 'mp4' THEN 'video/mp4' WHEN 'mov' THEN 'video/quicktime' WHEN 'webm' THEN 'video/webm' ELSE 'application/pdf' END);
   PERFORM net.http_post(url:='https://usivcbuuolajkajkyvoh.supabase.co/functions/v1/private-media',
     headers:=jsonb_build_object('Content-Type','application/json','X-File-Ticket',token,'X-File-Operation','delete'),body:='{}'::jsonb,timeout_milliseconds:=15000);
  END IF;
  total:=total+1;
 END LOOP;
 RETURN total;
END $f$;
REVOKE ALL ON FUNCTION private_storage.enqueue_orphan_file_cleanup() FROM PUBLIC,anon,authenticated,service_role,app_runtime;