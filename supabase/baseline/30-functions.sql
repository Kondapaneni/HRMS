-- Catalog-derived schema-only snapshot; no table rows, passwords or Vault secret values.
-- For clean isolated bootstrap only. Never apply over production.
CREATE OR REPLACE FUNCTION private_storage.enqueue_orphan_file_cleanup()
 RETURNS integer
 LANGUAGE plpgsql
 SET search_path TO ''
AS $function$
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
  OR (o.bucket_id='loan_documents' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.webp$' AND NOT EXISTS(SELECT 1 FROM public.loan_documents d JOIN public.loan_applications a ON a.id::text=d.application_id WHERE d.url=o.name))
  OR (o.bucket_id='loan_signatures' AND o.name ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.webp$' AND NOT EXISTS(SELECT 1 FROM public.loan_applications a WHERE a.signatures->>'Origination'=o.name))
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
END $function$;

CREATE OR REPLACE FUNCTION public.auth_otp_digest(p_user uuid, p_code text)
 RETURNS text
 LANGUAGE sql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
 SELECT 'v1:'||encode(extensions.hmac(p_user::text||':'||p_code,s.decrypted_secret,'sha256'),'hex')
 FROM vault.decrypted_secrets s WHERE s.name='auth_otp_hmac_key' AND p_code ~ '^[0-9]{6}$' LIMIT 1
$function$;

CREATE OR REPLACE FUNCTION public.bump_auth_version()
 RETURNS trigger
 LANGUAGE plpgsql
 SET search_path TO ''
AS $function$
BEGIN
 IF ROW(NEW.password,NEW.role,NEW.email,NEW."isActive",NEW."mfaEnabled",NEW."forcePasswordChange")
 IS DISTINCT FROM ROW(OLD.password,OLD.role,OLD.email,OLD."isActive",OLD."mfaEnabled",OLD."forcePasswordChange") THEN
  NEW.auth_version := OLD.auth_version + 1;
  NEW.otp_code := NULL;
  NEW.otp_expires_at := NULL;
  NEW.reset_token := NULL;
  NEW.reset_token_expires := NULL;
 END IF;
 RETURN NEW;
END $function$;

CREATE OR REPLACE FUNCTION public.claim_candidate_file_ticket(p_token text, p_operation text)
 RETURNS TABLE(object_key text, byte_count integer, content_hash text)
 LANGUAGE sql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
 UPDATE private_storage.candidate_file_tickets AS t
 SET consumed_at=now()
 WHERE p_token ~ '^[a-f0-9]{64}$' AND t.token_hash=encode(extensions.digest(p_token,'sha256'),'hex')
 AND t.operation=p_operation AND t.expires_at>now() AND t.consumed_at IS NULL
 RETURNING t.object_key,t.byte_count,t.content_hash
$function$;

CREATE OR REPLACE FUNCTION public.claim_media_file_ticket(p_token text, p_operation text)
 RETURNS TABLE(bucket text, object_key text, mime text, byte_count integer, content_hash text)
 LANGUAGE sql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
 UPDATE private_storage.media_file_tickets AS t SET consumed_at=now()
 WHERE p_token ~ '^[a-f0-9]{64}$' AND t.token_hash=encode(extensions.digest(p_token,'sha256'),'hex')
 AND t.operation=p_operation AND t.expires_at>now() AND t.consumed_at IS NULL
 RETURNING t.bucket,t.object_key,t.mime,t.byte_count,t.content_hash
$function$;

CREATE OR REPLACE FUNCTION public.daily_attendance_master()
 RETURNS void
 LANGUAGE plpgsql
 SET search_path TO 'public', 'pg_temp'
 SET "TimeZone" TO 'Asia/Kolkata'
AS $function$
BEGIN
    -- First, proactively insert any weekend/holiday records for TODAY
    PERFORM public.insert_weekend_holiday_attendance();
    
    -- Second, retroactively clean up any missed attendances for the LAST 30 DAYS
    PERFORM public.finalize_attendance();
    
    -- Third, resolve any incomplete check-ins from previous days
    -- Dynamically calculate hours worked up to the employee's individual shift end time
    WITH missing_checkouts AS (
        SELECT 
            a.id,
            CASE 
                WHEN a.status ILIKE '%late%' THEN 'present (late+checkout missing)'
                ELSE 'present (checkout missing)'
            END AS new_status,
            GREATEST(0.00, ROUND(
                EXTRACT(EPOCH FROM (
                    (CASE 
                        WHEN COALESCE(st."endTime", '18:30:00'::time) < COALESCE(st."startTime", '09:45:00'::time)
                        THEN (a.date + INTERVAL '1 day' + COALESCE(st."endTime", '18:30:00'::time))
                        ELSE (a.date + COALESCE(st."endTime", '18:30:00'::time))
                    END) - a."checkIn"
                )) / 3600.0, 2
            )) AS calc_hours
        FROM attendance a
        LEFT JOIN employee e ON (a."employeeId" = e."userId" OR a."employeeId" = e.id)
        LEFT JOIN shift_times st ON e."shiftTime" = st."shiftLabel"
        WHERE a."checkIn" IS NOT NULL
          AND a."checkOut" IS NULL
          AND a.date < CURRENT_DATE
          AND (
              a.status NOT ILIKE '%checkout missing%'
              OR a.hours IS NULL 
              OR a.hours = 0.00
          )
    )
    UPDATE attendance a
    SET status = mc.new_status,
        hours = mc.calc_hours,
        "updatedAt" = CURRENT_TIMESTAMP
    FROM missing_checkouts mc
    WHERE a.id = mc.id;
END;
$function$;

CREATE OR REPLACE FUNCTION public.email_worker_authorized(p_token text)
 RETURNS boolean
 LANGUAGE sql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
 SELECT COALESCE((SELECT extensions.digest(s.decrypted_secret,'sha256')=extensions.digest(p_token,'sha256') FROM vault.decrypted_secrets s WHERE s.name='email_worker_token' LIMIT 1),false)
$function$;

CREATE OR REPLACE FUNCTION public.email_worker_claim()
 RETURNS TABLE(id uuid, to_email text, subject text, body text, claim_token uuid, attempt_count integer)
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
BEGIN
 UPDATE public.email_queue q SET status='needs_review',last_error_code='worker_interrupted'
 WHERE q.status='processing' AND q.claimed_at<now()-interval '10 minutes';
 UPDATE public.email_queue q SET status='expired',last_error_code='reset_token_expired_or_replaced'
 WHERE q.status='pending' AND q.subject ILIKE 'Password Reset - %'
 AND NOT EXISTS (SELECT 1 FROM public.users u WHERE lower(u.email)=lower(q.to_email)
 AND u.reset_token IS NOT NULL AND u.reset_token<>'' AND u.reset_token_expires>now() AND u."isActive"=true
 AND (CASE WHEN u.reset_token LIKE 'v1:%' THEN u.reset_token='v1:'||encode(extensions.digest(substring(q.body from 'token=([a-f0-9]{64})'),'sha256'),'hex') ELSE strpos(q.body,u.reset_token)>0 END));
 UPDATE public.email_queue q SET status='expired',last_error_code='otp_expired_or_replaced'
 WHERE q.status='pending' AND q.subject ILIKE '%is your KaryaHR verification code'
 AND NOT EXISTS (SELECT 1 FROM public.users u WHERE lower(u.email)=lower(q.to_email)
 AND u.otp_code IS NOT NULL AND u.otp_code<>'' AND u.otp_expires_at>now() AND u."isActive"=true
 AND (CASE WHEN u.otp_code LIKE 'v1:%' THEN u.otp_code=public.auth_otp_digest(u.id,substring(q.subject from '^([0-9]{6}) ')) ELSE q.subject LIKE u.otp_code||' is your KaryaHR verification code' END));
 UPDATE public.email_queue q SET status='expired',last_error_code='activation_token_expired_or_replaced'
 WHERE q.status='pending' AND q.subject ILIKE 'Activate your % Candidate Account'
 AND NOT EXISTS (SELECT 1 FROM public.users u WHERE lower(u.email)=lower(q.to_email) AND u.role='candidate' AND u."isActive"=false
 AND ((u.activation_expires_at>now() AND u.activation_token_hash=encode(extensions.digest(substring(q.body from 'token=([a-f0-9]{64})'),'sha256'),'hex'))
 OR (u.activation_token_hash IS NULL AND u.reset_token IS NOT NULL AND u.reset_token<>'' AND strpos(q.body,u.reset_token)>0)));
 RETURN QUERY WITH candidate AS (
 SELECT q.id FROM public.email_queue q WHERE q.status='pending' AND q.next_attempt_at<=now() AND q.attempt_count<5
 ORDER BY q.created_at NULLS LAST,q.id FOR UPDATE SKIP LOCKED LIMIT 1)
 UPDATE public.email_queue q SET status='processing',claimed_at=now(),claim_token=pg_catalog.gen_random_uuid(),attempt_count=q.attempt_count+1
 FROM candidate c WHERE q.id=c.id RETURNING q.id,q.to_email,q.subject,q.body,q.claim_token,q.attempt_count;
END $function$;

CREATE OR REPLACE FUNCTION public.email_worker_finish(p_id uuid, p_claim uuid, p_outcome text, p_code text DEFAULT NULL::text)
 RETURNS boolean
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
BEGIN
 IF p_outcome NOT IN ('processed','retry','failed','needs_review') THEN RAISE EXCEPTION 'Invalid outcome'; END IF;
 UPDATE public.email_queue q SET
 status=CASE WHEN p_outcome='retry' THEN CASE WHEN q.attempt_count<5 THEN 'pending' ELSE 'failed' END ELSE p_outcome END,
 next_attempt_at=CASE WHEN p_outcome='retry' THEN now()+make_interval(mins=>LEAST(30,2^q.attempt_count::integer)::integer) ELSE q.next_attempt_at END,
 sent_at=CASE WHEN p_outcome='processed' THEN now() ELSE q.sent_at END,
 last_error_code=CASE WHEN p_outcome='processed' THEN NULL ELSE left(p_code,80) END,
 claimed_at=NULL,claim_token=NULL
 WHERE q.id=p_id AND q.claim_token=p_claim AND q.status='processing';
 RETURN FOUND;
END $function$;

CREATE OR REPLACE FUNCTION public.finalize_attendance()
 RETURNS void
 LANGUAGE sql
 SET search_path TO 'public', 'pg_temp'
 SET "TimeZone" TO 'Asia/Kolkata'
AS $function$
 insert into public.attendance("employeeId",date,status,hours)
 select e."userId",d.day::date,
 case when exists(select 1 from public.company_holidays h where h."holidayDate"=d.day::date and h."isActive"=1) then 'holiday'
 when lower(to_char(d.day,'FMDay'))=any(regexp_split_to_array(lower(coalesce(nullif(e."weekOff",''),'sunday')),'\s*,\s*')) then 'weekend'
 when l."leaveType" is not null then lower(l."leaveType")||' leave' else 'absent' end,0
 from public.employee e cross join generate_series(current_date-30,current_date-1,interval '1 day') d(day)
 left join lateral(select "leaveType" from public.leaves l where l."employeeId" in(e."userId",e.id) and lower(l.status)='approved' and d.day::date between l."startDate" and l."endDate" order by l.id limit 1) l on true
 where e.status='active' and e."userId" is not null and e."joinDate"<=d.day::date
 and not exists(select 1 from public.attendance a where a."employeeId" in(e.id,e."userId") and a.date=d.day::date)
 on conflict ("employeeId",date) do nothing;
$function$;

CREATE OR REPLACE FUNCTION public.insert_weekend_holiday_attendance()
 RETURNS void
 LANGUAGE sql
 SET search_path TO 'public', 'pg_temp'
 SET "TimeZone" TO 'Asia/Kolkata'
AS $function$
 insert into public.attendance("employeeId",date,status,hours)
 select e."userId",current_date,case when exists (select 1 from public.company_holidays h where h."holidayDate"=current_date and h."isActive"=1) then 'holiday' else 'weekend' end,0
 from public.employee e where e.status='active' and e."userId" is not null and e."joinDate"<=current_date
 and (exists(select 1 from public.company_holidays h where h."holidayDate"=current_date and h."isActive"=1) or lower(to_char(current_date,'FMDay'))=any(regexp_split_to_array(lower(coalesce(nullif(e."weekOff",''),'sunday')),'\s*,\s*')))
 and not exists(select 1 from public.attendance a where a."employeeId" in(e.id,e."userId") and a.date=current_date)
 on conflict ("employeeId",date) do nothing;
$function$;

CREATE OR REPLACE FUNCTION public.revoke_on_mfa_change()
 RETURNS trigger
 LANGUAGE plpgsql
 SET search_path TO ''
AS $function$
BEGIN
 IF TG_OP='DELETE' THEN
  IF OLD.confirmed THEN UPDATE public.users SET auth_version=auth_version+1 WHERE id=OLD.user_id; END IF;
  RETURN OLD;
 ELSIF TG_OP='INSERT' THEN
  IF NEW.confirmed THEN UPDATE public.users SET auth_version=auth_version+1 WHERE id=NEW.user_id; END IF;
 ELSE
  IF NEW.confirmed IS DISTINCT FROM OLD.confirmed OR (NEW.confirmed AND NEW.secret IS DISTINCT FROM OLD.secret) THEN
   UPDATE public.users SET auth_version=auth_version+1 WHERE id=NEW.user_id;
  END IF;
 END IF;
 RETURN NEW;
END $function$;
