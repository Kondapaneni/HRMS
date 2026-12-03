import React, { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, User, Briefcase, Mail } from 'lucide-react';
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
const initialForm = { firstName: '', lastName: '', email: '', phone: '', department: '', position: '', branch_id: '', joinDate: '', salary: '' };

export default function AdminEmployeeCreate() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [form, setForm] = useState(initialForm);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const { data: branches = [], isLoading, isError } = useQuery({
    queryKey: ['admin', 'branches'],
    queryFn: async () => (await api.get('/branches')).data.branches || [],
  });
  const change = (event) => setForm(previous => ({ ...previous, [event.target.name]: event.target.value }));
  const back = () => navigate('/admin/employees');
  const submit = async (event) => {
    event.preventDefault();
    if (saving) return;
    setError('');
    const salary = Number(form.salary);
    if (Object.values(form).some(value => !String(value).trim()) || !Number.isFinite(salary) || salary < 0 || !branches.some(branch => branch.id === form.branch_id)) {
      setError('Please complete all required fields and select a valid branch.');
      return;
    }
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
      <form onSubmit={submit} className="space-y-5">
        {fieldGroups.map(({ title, description, icon: Icon, fields }) => (
          <section key={title} className="rounded-[24px] bg-[var(--surface)] p-[18px]">
            <div className="pb-3 border-b border-[var(--line)] flex items-center gap-2.5 mb-4">
              <div className="w-7 h-7 rounded-[10px] bg-[var(--brand-tint)] text-[var(--brand-deep)] flex items-center justify-center"><Icon size={15} /></div>
              <div><h2 className="text-sm font-medium text-[var(--text)]">{title}</h2><p className="text-[11px] text-[var(--muted)]">{description}</p></div>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
              {fields.map(([name, label, type]) => (
                <div key={name}>
                  <label htmlFor={name} className="block text-xs font-medium text-[var(--text)] mb-1.5">{label} *</label>
                  {type === 'branch' ? (
                    <select id={name} name={name} required value={form[name]} onChange={change} className={inputClass} disabled={isLoading || isError}>
                      <option value="">{isLoading ? 'Loading branches...' : 'Select branch'}</option>
                      {branches.map(branch => <option key={branch.id} value={branch.id}>{branch.name}</option>)}
                    </select>
                  ) : (
                    <input id={name} name={name} type={type} required value={form[name]} onChange={change} className={inputClass} {...(type === 'number' ? { min: '0', step: '0.01' } : {})} />
                  )}
                </div>
              ))}
            </div>
            {isError && title === 'Work profile & assignments' && <p role="alert" className="mt-3 text-xs text-red-600">Unable to load branches. Refresh and try again.</p>}
          </section>
        ))}
        <section className="rounded-[24px] bg-[var(--surface)] p-[18px] flex items-start gap-3">
          <Mail size={18} className="text-[var(--brand-deep)] shrink-0" />
          <div><h2 className="text-sm font-medium text-[var(--text)]">Account invitation</h2><p className="text-xs text-[var(--muted)] mt-1">The employee will receive a secure invitation by email and choose their own password. The administrator does not set or see a password.</p></div>
        </section>
        {error && <p role="alert" className="text-sm text-red-600">{error}</p>}
        <div className="flex items-center justify-end gap-2.5 pt-2">
          <Button type="button" variant="secondary" onClick={back} className="h-10 px-5 rounded-full text-xs font-medium">Cancel</Button>
          <Button type="submit" variant="primary" disabled={saving || isLoading || isError || !branches.length} loading={saving} className="h-10 px-6 rounded-full text-xs font-medium">Create &amp; invite employee</Button>
        </div>
      </form>
    </div>
  );
}
