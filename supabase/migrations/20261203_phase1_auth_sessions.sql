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
