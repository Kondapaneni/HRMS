SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';
ALTER TABLE public.loan_applications ADD COLUMN lead_uuid uuid GENERATED ALWAYS AS (NULLIF(btrim(lead_id), '')::uuid) STORED;
ALTER TABLE public.loan_documents ADD COLUMN application_uuid uuid GENERATED ALWAYS AS (application_id::uuid) STORED;
ALTER TABLE public.loan_applications ADD CONSTRAINT loan_applications_lead_uuid_fk FOREIGN KEY (lead_uuid) REFERENCES public.loan_leads(id) ON DELETE RESTRICT;
ALTER TABLE public.loan_documents ADD CONSTRAINT loan_documents_application_uuid_fk FOREIGN KEY (application_uuid) REFERENCES public.loan_applications(id) ON DELETE NO ACTION DEFERRABLE INITIALLY DEFERRED;
CREATE INDEX loan_applications_lead_uuid_idx ON public.loan_applications (lead_uuid);
CREATE INDEX loan_documents_application_uuid_idx ON public.loan_documents (application_uuid);
