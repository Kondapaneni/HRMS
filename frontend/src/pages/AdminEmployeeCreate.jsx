import React, { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, User, Briefcase, Mail, Clock } from 'lucide-react';
import toast from 'react-hot-toast';
import api from '../api/axios';
import Button from '../components/ui/Button';

const inputClass = 'w-full h-10 rounded-[12px] border border-[var(--line)] bg-[var(--surface)] px-3.5 text-xs text-[var(--text)] focus:border-[var(--brand)] focus:ring-2 focus:ring-[var(--brand)]/20 outline-none transition-all';
const fieldGroups = [
  { title: 'Personal information', icon: User, description: 'Primary contact information', fields: [
    ['firstName', 'First name', 'text'], ['lastName', 'Last name', 'text'],
    ['email', 'Personal email', 'email'], ['phone', 'Phone number', 'tel']
  ] },
  { title: 'Work profile & assignments', icon: Briefcase, description: 'Position, assignment, joining date and compensation', fields: [
    ['department', 'Department', 'text'], ['position', 'Position / role', 'text'],
    ['branch_id', 'Assigned branch', 'branch'], ['joinDate', 'Joining date', 'date'],
    ['salary', 'Monthly salary (₹)', 'number']
  ] }
];
const additionalGroups = [
  { title: 'Personal information', icon: User, description: 'Additional personal and demographic details', fields: [
    ['gender', 'Gender', 'select', ['Male', 'Female', 'Other']],
    ['maritalStatus', 'Marital status', 'select', ['Single', 'Married', 'Divorced', 'Widowed']],
    ['nationality', 'Nationality', 'text'], ['address', 'Residential address', 'text'],
    ['panNumber', 'PAN number', 'text'], ['dateOfBirth', 'Date of birth', 'date'],
    ['bloodGroup', 'Blood group', 'select', ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']]
  ] },
  { title: 'Work profile & assignments', icon: Briefcase, description: 'Additional employment and reporting details', fields: [
    ['workEmail', 'Official work email', 'email'], ['managerId', 'Reporting manager', 'manager'],
    ['employmentType', 'Employment type', 'select', [['full-time', 'Full time'], ['part-time', 'Part time'], ['freelancer', 'Freelancer']]],
    ['noticePeriod', 'Notice period (Days)', 'number']
  ] },
  { title: 'Shift & workplace logistics', icon: Clock, description: 'Shift timings, work mode, and regular off days', fields: [
    ['shiftTime', 'Shift time', 'shift'],
    ['workMode', 'Work mode', 'select', [['office', 'Office'], ['remote', 'Remote'], ['hybrid', 'Hybrid']]],
    ['weekOff', 'Weekly off day', 'select', ['Sunday', 'Monday', 'Saturday']]
  ] }
];
const requiredKeys = fieldGroups.flatMap(group => group.fields.map(([name]) => name));
const initialForm = Object.fromEntries([...fieldGroups, ...additionalGroups].flatMap(group => group.fields.map(([name]) => [name, ''])));


export default function AdminEmployeeCreate() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [form, setForm] = useState(initialForm);
  const [step, setStep] = useState(1);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const { data: branches = [], isLoading, isError } = useQuery({
    queryKey: ['admin', 'branches'],
    queryFn: async () => (await api.get('/branches')).data.branches || [],
  });
  const managersQuery = useQuery({
    queryKey: ['admin', 'employees-dropdown'],
    queryFn: async () => (await api.get('/admin/employees?limit=500')).data.employees || [],
    enabled: step === 2
  });
  const shiftsQuery = useQuery({
    queryKey: ['admin', 'shifttimes'],
    queryFn: async () => (await api.get('/admin/shifttimes')).data || [],
    enabled: step === 2
  });
  const [managerSearch, setManagerSearch] = useState('');
  const managers = managersQuery.data || [];
  const shifts = shiftsQuery.data || [];
  const change = (event) => setForm(previous => ({ ...previous, [event.target.name]: event.target.value }));
  const back = () => navigate('/admin/employees');
  const changeStep = (next) => { setError(''); setStep(next); window.scrollTo(0, 0); };
  const submit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    const salary = Number(form.salary);
    if (requiredKeys.some(key => !String(form[key]).trim()) || !Number.isFinite(salary) || salary < 0 || !branches.some(branch => branch.id === form.branch_id)) {
      setError('Please complete all required fields and select a valid branch.');
      if (step === 2) setStep(1);
      return;
    }
    if (step === 1) { changeStep(2); return; }
    setSaving(true);
    try {
      const { data } = await api.post('/employees', { ...form, salary });
      queryClient.invalidateQueries({ queryKey: ['admin', 'employees'] });
      queryClient.invalidateQueries({ queryKey: ['admin', 'employees-dropdown'] });
      queryClient.invalidateQueries({ queryKey: ['admin', 'employees-dropdown-regularize'] });
      queryClient.invalidateQueries({ queryKey: ['admin', 'attendance'] });
      toast.success('Employee created. Invitation queued for delivery.');
      navigate(data.id ? '/admin/employees/' + data.id : '/admin/employees');
    } catch (err) {
      setError(err.response?.data?.error || 'Failed to create employee.');
    } finally {
      setSaving(false);
    }
  };
  return (
    <div className="space-y-5 w-full pb-12 antialiased">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-medium tracking-tight text-[var(--text)]">Add employee</h1>
          <p className="text-xs text-[var(--muted)] mt-0.5">Create a profile and invite the employee to set up their account.</p>
        </div>
        <Button variant="secondary" onClick={back} className="h-9 px-4 rounded-full font-medium text-xs self-start sm:self-auto"><ArrowLeft size={14} />Back to employees</Button>
      </div>
      <nav aria-label="Employee creation steps" className="flex flex-wrap items-center gap-3 text-xs">
        <span aria-current={step === 1 ? 'step' : undefined} className={step === 1 ? 'font-semibold text-[var(--text)]' : 'text-[var(--muted)]'}>1. Basic information</span>
        <span aria-hidden="true" className="text-[var(--muted)]">/</span>
        <span aria-current={step === 2 ? 'step' : undefined} className={step === 2 ? 'font-semibold text-[var(--text)]' : 'text-[var(--muted)]'}>2. Additional details</span>
      </nav>
      <form onSubmit={submit} className="space-y-5">
        {(step === 1 ? fieldGroups : additionalGroups).map(({ title, description, icon: Icon, fields }) => (
          <section key={title} className="rounded-[24px] bg-[var(--surface)] p-[18px]">
            <div className="pb-3 border-b border-[var(--line)] flex items-center gap-2.5 mb-4">
              <div className="w-7 h-7 rounded-[10px] bg-[var(--brand-tint)] text-[var(--brand-deep)] flex items-center justify-center"><Icon size={15} /></div>
              <div><h2 className="text-sm font-medium text-[var(--text)]">{title}</h2><p className="text-[11px] text-[var(--muted)]">{description}</p></div>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {fields.map(([name, label, type, options]) => (
                <div key={name}>
                  <label htmlFor={name} className="block text-xs font-medium text-[var(--text)] mb-1.5">{label}{step === 1 ? ' *' : ''}</label>
                  {type === 'branch' ? (
                    <select id={name} name={name} required value={form[name]} onChange={change} className={inputClass} disabled={isLoading || isError}>
                      <option value="">{isLoading ? 'Loading branches...' : 'Select branch'}</option>
                      {branches.map(branch => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                    </select>
                  ) : type === 'manager' ? (
                    <div className="space-y-2">
                      <input aria-label="Search reporting manager" value={managerSearch} onChange={e => setManagerSearch(e.target.value)} placeholder="Search manager by name or ID" className={inputClass} />
                      <select id={name} name={name} value={form[name]} onChange={change} className={inputClass} disabled={managersQuery.isLoading || managersQuery.isError}>
                        <option value="">{managersQuery.isLoading ? 'Loading managers...' : 'No manager (Direct executive)'}</option>
                        {managers.filter(m => m.id === form.managerId || (m.firstName + ' ' + m.lastName + ' ' + m.employeeId).toLowerCase().includes(managerSearch.toLowerCase())).map(m => <option key={m.id} value={m.id}>{m.firstName} {m.lastName} ({m.employeeId})</option>)}
                      </select>
                      {managersQuery.isError && <p role="alert" className="text-xs text-red-600">Unable to load reporting managers. <button type="button" onClick={() => managersQuery.refetch()} className="underline">Retry</button></p>}
                    </div>
                  ) : type === 'shift' ? (
                    <>
                      <select id={name} name={name} value={form[name]} onChange={change} className={inputClass} disabled={shiftsQuery.isLoading || shiftsQuery.isError}>
                        <option value="">{shiftsQuery.isLoading ? 'Loading shifts...' : 'Select shift'}</option>
                        {shifts.map(s => <option key={s.id} value={s.shiftLabel}>{s.shiftLabel}</option>)}
                      </select>
                      {shiftsQuery.isError && <p role="alert" className="text-xs text-red-600">Unable to load shifts. <button type="button" onClick={() => shiftsQuery.refetch()} className="underline">Retry</button></p>}
                    </>
                  ) : type === 'select' ? (
                    <select id={name} name={name} value={form[name]} onChange={change} className={inputClass}>
                      <option value="">Select {label.toLowerCase()}</option>
                      {options.map(option => { const [value, text] = Array.isArray(option) ? option : [option, option]; return <option key={value} value={value}>{text}</option>; })}
                    </select>
                  ) : (
                    <input id={name} name={name} type={type} required={step === 1} value={form[name]} onChange={change} className={inputClass} {...(type === 'number' ? { min: '0', step: name === 'noticePeriod' ? '1' : '0.01' } : {})} {...(name === 'dateOfBirth' ? { max: new Date().toISOString().slice(0, 10) } : {})} />
                  )}
                </div>
              ))}
            </div>
            {step === 2 && title === 'Personal information' && <div className="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 mt-4 border-t border-[var(--line)]">
              {['Emergency contact name', 'Emergency contact phone'].map(label => <div key={label}><label className="block text-xs font-medium text-[var(--muted)] mb-1.5">{label} (Self-service managed)</label><input readOnly value="" aria-label={label} placeholder="Employee completes after sign-in" className={inputClass + ' cursor-not-allowed bg-[var(--surface-alt)]'} /></div>)}
            </div>}
            {step === 1 && isError && title === 'Work profile & assignments' && <p role="alert" className="mt-3 text-xs text-red-600">Unable to load branches. Refresh and try again.</p>}
          </section>
        ))}
        {step === 2 && <section className="rounded-[24px] bg-[var(--surface)] p-[18px] flex items-start gap-3">
          <Mail size={18} className="text-[var(--brand-deep)] shrink-0" />
          <div><h2 className="text-sm font-medium text-[var(--text)]">Account invitation</h2><p className="text-xs text-[var(--muted)] mt-1">The employee will receive a secure invitation by email and choose their own password. The administrator does not set or see a password.</p></div>
        </section>}
        {error && <p role="alert" className="text-sm text-red-600">{error}</p>}
        <div className="flex items-center justify-end gap-2.5 pt-2">
          <Button type="button" variant="secondary" disabled={saving} onClick={step === 1 ? back : () => changeStep(1)} className="h-10 px-5 rounded-full text-xs font-medium">{step === 1 ? 'Cancel' : 'Back'}</Button>
          <Button type="submit" variant="primary" disabled={saving || isLoading || isError || !branches.length || (step === 2 && (managersQuery.isLoading || shiftsQuery.isLoading || managersQuery.isError || shiftsQuery.isError))} isLoading={saving} className="h-10 px-6 rounded-full text-xs font-medium">{step === 1 ? 'Next' : 'Create & invite employee'}</Button>
        </div>
      </form>
    </div>
  );
}
