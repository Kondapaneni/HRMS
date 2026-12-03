SET LOCAL lock_timeout = '5s';
SET LOCAL statement_timeout = '60s';
ALTER TABLE public.attendance DROP CONSTRAINT attendance_employee_fk, ADD CONSTRAINT attendance_employee_fk FOREIGN KEY ("employeeId") REFERENCES public.employee("userId") ON DELETE RESTRICT;
ALTER TABLE public.leaves DROP CONSTRAINT leaves_employee_fk, ADD CONSTRAINT leaves_employee_fk FOREIGN KEY ("employeeId") REFERENCES public.employee("userId") ON DELETE RESTRICT;
ALTER TABLE public.leave_balances DROP CONSTRAINT leave_balances_employee_fk, ADD CONSTRAINT leave_balances_employee_fk FOREIGN KEY ("employeeId") REFERENCES public.employee("userId") ON DELETE RESTRICT;
ALTER TABLE public.payslips DROP CONSTRAINT payslips_employee_fk, ADD CONSTRAINT payslips_employee_fk FOREIGN KEY ("employeeId") REFERENCES public.employee("userId") ON DELETE RESTRICT;
