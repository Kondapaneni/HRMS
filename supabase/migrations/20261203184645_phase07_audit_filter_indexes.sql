SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';
CREATE INDEX IF NOT EXISTS leaves_employee_status_start_idx ON public.leaves ("employeeId", status, "startDate" DESC);
CREATE INDEX IF NOT EXISTS audit_logs_module_timestamp_idx ON public.audit_logs (module_name, "timestamp" DESC);
CREATE INDEX IF NOT EXISTS audit_logs_action_timestamp_idx ON public.audit_logs (action_type, "timestamp" DESC);
