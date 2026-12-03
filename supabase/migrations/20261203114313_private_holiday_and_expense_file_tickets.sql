CREATE TABLE private_storage.media_file_tickets (
 token_hash text PRIMARY KEY CHECK (token_hash ~ '^[a-f0-9]{64}$'),
 operation text NOT NULL CHECK (operation IN ('upload','download','delete')),
 bucket text NOT NULL CHECK (bucket IN ('holidays','expenses')),
 object_key text NOT NULL CHECK (object_key ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.(jpg|png|webp|pdf)$'),
 mime text NOT NULL CHECK (mime IN ('image/jpeg','image/png','image/webp','application/pdf')),
 byte_count integer,
 content_hash text,
 expires_at timestamptz NOT NULL DEFAULT now()+interval '90 seconds',
 consumed_at timestamptz,
 CHECK (bucket <> 'holidays' OR mime <> 'application/pdf'),
 CHECK ((operation='upload' AND byte_count BETWEEN 1 AND 5242880 AND content_hash ~ '^[a-f0-9]{64}$' AND byte_count IS NOT NULL AND content_hash IS NOT NULL)
 OR (operation IN ('download','delete') AND byte_count IS NULL AND content_hash IS NULL))
);
ALTER TABLE private_storage.media_file_tickets ENABLE ROW LEVEL SECURITY;
ALTER TABLE private_storage.media_file_tickets FORCE ROW LEVEL SECURITY;
REVOKE ALL ON private_storage.media_file_tickets FROM PUBLIC,anon,authenticated,service_role,app_runtime;
GRANT INSERT(token_hash,operation,bucket,object_key,mime,byte_count,content_hash) ON private_storage.media_file_tickets TO app_runtime;
CREATE POLICY runtime_issue_media_ticket ON private_storage.media_file_tickets FOR INSERT TO app_runtime WITH CHECK (consumed_at IS NULL AND expires_at BETWEEN now() AND now()+interval '90 seconds');
CREATE INDEX media_file_tickets_expiry_idx ON private_storage.media_file_tickets(expires_at);
CREATE FUNCTION public.claim_media_file_ticket(p_token text,p_operation text)
RETURNS TABLE(bucket text,object_key text,mime text,byte_count integer,content_hash text)
LANGUAGE sql SECURITY DEFINER SET search_path='' AS $f$
 UPDATE private_storage.media_file_tickets AS t SET consumed_at=now()
 WHERE p_token ~ '^[a-f0-9]{64}$' AND t.token_hash=encode(extensions.digest(p_token,'sha256'),'hex')
 AND t.operation=p_operation AND t.expires_at>now() AND t.consumed_at IS NULL
 RETURNING t.bucket,t.object_key,t.mime,t.byte_count,t.content_hash
$f$;
REVOKE ALL ON FUNCTION public.claim_media_file_ticket(text,text) FROM PUBLIC,anon,authenticated,app_runtime;
GRANT EXECUTE ON FUNCTION public.claim_media_file_ticket(text,text) TO service_role;
SELECT cron.schedule('media_file_ticket_cleanup_job','43 20 * * *',$job$DELETE FROM private_storage.media_file_tickets WHERE expires_at<now()-interval '1 day';$job$);
ALTER TABLE public.company_holidays ADD CONSTRAINT holiday_private_image_key_ck CHECK ("holidayImage" IS NULL OR "holidayImage"='' OR "holidayImage" ~ '^[a-f0-9-]{36}/[a-f0-9]{48}\.(jpg|png|webp)$');
ALTER TABLE public.expenses ADD CONSTRAINT expense_private_receipt_key_ck CHECK (bill_url IS NULL OR bill_url='' OR bill_url ~ ('^'||user_id::text||'/[a-f0-9]{48}\.(jpg|png|webp|pdf)$'));
