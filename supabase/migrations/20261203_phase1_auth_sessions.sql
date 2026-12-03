-- Phase 1 authentication migration; apply before deploying matching PHP code.
ALTER TABLE public.users ADD COLUMN IF NOT EXISTS auth_version bigint NOT NULL DEFAULT 1;
ALTER TABLE public.users ADD COLUMN IF NOT EXISTS activation_token_hash text;
ALTER TABLE public.users ADD COLUMN IF NOT EXISTS activation_expires_at timestamptz;
CREATE TABLE IF NOT EXISTS public.auth_sessions (
 token_id text PRIMARY KEY CHECK (token_id ~ '^[a-f0-9]{64}$'),
 user_id uuid NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
 auth_version bigint NOT NULL,
 purpose text NOT NULL CHECK (purpose IN ('access','mfa_pending')),
 expires_at timestamptz NOT NULL,
 revoked_at timestamptz,
 created_at timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE public.auth_sessions ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON public.auth_sessions FROM PUBLIC,anon,authenticated;
CREATE INDEX IF NOT EXISTS auth_sessions_expiry_idx ON public.auth_sessions(expires_at);
CREATE INDEX IF NOT EXISTS auth_sessions_user_idx ON public.auth_sessions(user_id);
CREATE UNIQUE INDEX IF NOT EXISTS users_activation_token_hash_idx ON public.users(activation_token_hash) WHERE activation_token_hash IS NOT NULL;
CREATE OR REPLACE FUNCTION public.bump_auth_version() RETURNS trigger
LANGUAGE plpgsql SECURITY INVOKER SET search_path='' AS $f$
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
END $f$;
REVOKE ALL ON FUNCTION public.bump_auth_version() FROM PUBLIC,anon,authenticated;
DROP TRIGGER IF EXISTS bump_auth_version ON public.users;
CREATE TRIGGER bump_auth_version BEFORE UPDATE ON public.users FOR EACH ROW EXECUTE FUNCTION public.bump_auth_version();

ALTER TABLE public.mfa_secrets ADD COLUMN IF NOT EXISTS last_used_step bigint;
CREATE INDEX IF NOT EXISTS rate_limits_lookup_idx ON public.rate_limits(action,ip_address,created_at);
CREATE OR REPLACE FUNCTION public.revoke_on_mfa_change() RETURNS trigger
LANGUAGE plpgsql SECURITY INVOKER SET search_path='' AS $f$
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
END $f$;
REVOKE ALL ON FUNCTION public.revoke_on_mfa_change() FROM PUBLIC,anon,authenticated;
DROP TRIGGER IF EXISTS revoke_on_mfa_change ON public.mfa_secrets;
CREATE TRIGGER revoke_on_mfa_change AFTER INSERT OR UPDATE OR DELETE ON public.mfa_secrets FOR EACH ROW EXECUTE FUNCTION public.revoke_on_mfa_change();

DO $do$ BEGIN
 IF NOT EXISTS (SELECT 1 FROM vault.secrets WHERE name='auth_otp_hmac_key') THEN
  PERFORM vault.create_secret(encode(extensions.gen_random_bytes(32),'hex'),'auth_otp_hmac_key','Server-side OTP digest key');
 END IF;
END $do$;
CREATE OR REPLACE FUNCTION public.auth_otp_digest(p_user uuid,p_code text)
RETURNS text LANGUAGE sql SECURITY INVOKER SET search_path='' AS $f$
 SELECT 'v1:'||encode(extensions.hmac(p_user::text||':'||p_code,s.decrypted_secret,'sha256'),'hex')
 FROM vault.decrypted_secrets s WHERE s.name='auth_otp_hmac_key' AND p_code ~ '^[0-9]{6}$' LIMIT 1
$f$;
REVOKE ALL ON FUNCTION public.auth_otp_digest(uuid,text) FROM PUBLIC,anon,authenticated,service_role;
GRANT EXECUTE ON FUNCTION public.auth_otp_digest(uuid,text) TO postgres;
CREATE OR REPLACE FUNCTION public.email_worker_claim()
RETURNS TABLE(id uuid,to_email text,subject text,body text,claim_token uuid,attempt_count integer)
LANGUAGE plpgsql SECURITY DEFINER SET search_path='' AS $f$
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
END $f$;
REVOKE ALL ON FUNCTION public.email_worker_claim() FROM PUBLIC,anon,authenticated;
GRANT EXECUTE ON FUNCTION public.email_worker_claim() TO service_role;

-- Keep bounded authentication history and remove expired credentials.
SELECT cron.schedule('auth_security_cleanup_job','17 20 * * *',$job$
 DELETE FROM public.auth_sessions WHERE expires_at<now()-interval '7 days';
 DELETE FROM public.rate_limits WHERE created_at<now()-interval '2 days';
 UPDATE public.users SET otp_code=NULL,otp_expires_at=NULL WHERE otp_expires_at<now();
 UPDATE public.users SET reset_token=NULL,reset_token_expires=NULL WHERE reset_token_expires<now();
 UPDATE public.users SET activation_token_hash=NULL,activation_expires_at=NULL WHERE activation_expires_at<now();
$job$);
