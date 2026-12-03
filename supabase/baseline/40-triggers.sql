-- Catalog-derived schema-only snapshot; no table rows, passwords or Vault secret values.
-- For clean isolated bootstrap only. Never apply over production.
CREATE TRIGGER revoke_on_mfa_change AFTER INSERT OR DELETE OR UPDATE ON public.mfa_secrets FOR EACH ROW EXECUTE FUNCTION revoke_on_mfa_change();
CREATE TRIGGER bump_auth_version BEFORE UPDATE ON public.users FOR EACH ROW EXECUTE FUNCTION bump_auth_version();
