import { ArrowUpRight, ArrowDownRight } from 'lucide-react';

export default function DashboardTrend({ value, cohort = false }) {
  const basis = cohort
    ? 'Current status of leads created this month versus last month; not historical status transitions.'
    : 'Leads created this month versus last month.';
  if (!Number.isFinite(value)) {
    return <span className="text-xs font-semibold text-[var(--muted)]" title={basis + ' Percentage unavailable without a nonzero prior baseline.'} aria-label="Percentage change unavailable">—</span>;
  }
  const Icon = value >= 0 ? ArrowUpRight : ArrowDownRight;
  return <span title={basis} aria-label={basis + ' ' + value + '%'} className={`inline-flex items-center text-xs font-semibold ${value >= 0 ? 'text-[var(--badge-success-text)]' : 'text-[var(--badge-danger-text)]'}`}>
    <Icon className="w-3.5 h-3.5" />
    {Math.abs(value)}%
  </span>;
}
