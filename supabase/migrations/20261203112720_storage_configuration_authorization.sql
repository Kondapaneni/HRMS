CREATE OR REPLACE FUNCTION public.authorize_storage_configuration(p_token text)
RETURNS boolean LANGUAGE sql SECURITY DEFINER SET search_path='' AS $f$
 SELECT COALESCE((SELECT extensions.digest(s.decrypted_secret,'sha256')=extensions.digest(p_token,'sha256') AND s.created_at>now()-interval '15 minutes'
 FROM vault.decrypted_secrets s WHERE s.name='storage_configuration_nonce' LIMIT 1),false)
$f$;
REVOKE ALL ON FUNCTION public.authorize_storage_configuration(text) FROM PUBLIC,anon,authenticated,app_runtime;
GRANT EXECUTE ON FUNCTION public.authorize_storage_configuration(text) TO service_role;
DO $setup$ BEGIN
 IF NOT EXISTS (SELECT 1 FROM vault.secrets WHERE name='storage_configuration_nonce') THEN
 PERFORM vault.create_secret(encode(extensions.gen_random_bytes(32),'hex'),'storage_configuration_nonce','One-time storage configuration authorization');
 END IF;
END $setup$;