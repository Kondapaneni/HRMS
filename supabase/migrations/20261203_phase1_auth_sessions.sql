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
