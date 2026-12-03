CREATE TABLE public.employee_invitations (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  email text NOT NULL UNIQUE CHECK (email=lower(btrim(email)) AND length(email)>0),
  token_hash text NOT NULL UNIQUE CHECK (token_hash ~ '^[a-f0-9]{64}$'),
  profile jsonb NOT NULL CHECK (jsonb_typeof(profile)='object'),
  created_at timestamptz NOT NULL DEFAULT now(),
  expires_at timestamptz NOT NULL,
  CHECK (expires_at > created_at)
);
CREATE INDEX employee_invitations_expiry_idx ON public.employee_invitations(expires_at);
ALTER TABLE public.employee_invitations ENABLE ROW LEVEL SECURITY;
ALTER TABLE public.employee_invitations FORCE ROW LEVEL SECURITY;
REVOKE ALL ON public.employee_invitations FROM PUBLIC, anon, authenticated, service_role;
GRANT SELECT, INSERT, UPDATE, DELETE ON public.employee_invitations TO app_runtime;
CREATE POLICY runtime_employee_invitation_access ON public.employee_invitations FOR ALL TO app_runtime USING (true) WITH CHECK (true);
SELECT cron.schedule('employee_invitation_expiry_cleanup', '31 * * * *', $job$DELETE FROM public.employee_invitations WHERE expires_at <= now();$job$);
