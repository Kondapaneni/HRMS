REVOKE ALL ON FUNCTION public.authorize_storage_configuration(text) FROM PUBLIC,anon,authenticated,service_role,app_runtime;
DROP FUNCTION public.authorize_storage_configuration(text);
DELETE FROM vault.secrets WHERE name='storage_configuration_nonce';