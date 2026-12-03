CREATE SCHEMA IF NOT EXISTS private_storage;
REVOKE ALL ON SCHEMA private_storage FROM PUBLIC,anon,authenticated,service_role;
GRANT USAGE ON SCHEMA private_storage TO app_runtime;
CREATE TABLE private_storage.candidate_file_tickets (
 token_hash text PRIMARY KEY CHECK (token_hash ~ '^[a-f0-9]{64}$'),
 operation text NOT NULL CHECK (operation IN ('upload','download','delete')),
 object_key text NOT NULL CHECK (object_key ~ '^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}/[a-f0-9]{48}\.pdf$'),
 byte_count integer,
 content_hash text,
 expires_at timestamptz NOT NULL DEFAULT now()+interval '90 seconds',
 consumed_at timestamptz,
 CHECK ((operation='upload' AND byte_count IS NOT NULL AND byte_count BETWEEN 1 AND 5242880 AND content_hash IS NOT NULL AND content_hash ~ '^[a-f0-9]{64}$') OR (operation IN ('download','delete') AND byte_count IS NULL AND content_hash IS NULL))
);
ALTER TABLE private_storage.candidate_file_tickets ENABLE ROW LEVEL SECURITY;
ALTER TABLE private_storage.candidate_file_tickets FORCE ROW LEVEL SECURITY;
REVOKE ALL ON private_storage.candidate_file_tickets FROM PUBLIC,anon,authenticated,service_role,app_runtime;
GRANT INSERT(token_hash,operation,object_key,byte_count,content_hash) ON private_storage.candidate_file_tickets TO app_runtime;
CREATE POLICY runtime_issue_candidate_ticket ON private_storage.candidate_file_tickets FOR INSERT TO app_runtime
 WITH CHECK (consumed_at IS NULL AND expires_at BETWEEN now() AND now()+interval '90 seconds');
CREATE INDEX candidate_file_ticket_expiry_idx ON private_storage.candidate_file_tickets(expires_at);
CREATE OR REPLACE FUNCTION public.claim_candidate_file_ticket(p_token text,p_operation text)
RETURNS TABLE(object_key text,byte_count integer,content_hash text)
LANGUAGE sql SECURITY DEFINER SET search_path='' AS $f$
 UPDATE private_storage.candidate_file_tickets AS t
 SET consumed_at=now()
 WHERE p_token ~ '^[a-f0-9]{64}$' AND t.token_hash=encode(extensions.digest(p_token,'sha256'),'hex')
 AND t.operation=p_operation AND t.expires_at>now() AND t.consumed_at IS NULL
 RETURNING t.object_key,t.byte_count,t.content_hash
$f$;
REVOKE ALL ON FUNCTION public.claim_candidate_file_ticket(text,text) FROM PUBLIC,anon,authenticated,app_runtime;
GRANT EXECUTE ON FUNCTION public.claim_candidate_file_ticket(text,text) TO service_role;
SELECT cron.schedule('candidate_file_ticket_cleanup_job','41 20 * * *',$job$DELETE FROM private_storage.candidate_file_tickets WHERE expires_at<now()-interval '1 day';$job$);
ALTER TABLE public.candidate_documents ADD CONSTRAINT candidate_document_private_key_ck CHECK (file_path IS NULL OR file_path ~ ('^'||candidate_id::text||'/[a-f0-9]{48}\.pdf$')) NOT VALID;
