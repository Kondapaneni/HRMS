import { useId, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ChevronDown } from 'lucide-react';
import api from '../api/axios';

const label = m => `${m.firstName} ${m.lastName} (${m.employeeId})`;
export default function ReportingManagerSelect({ value, onChange, excludeId = '', id, disabled = false }) {
  const generatedId = useId();
  const inputId = id || generatedId;
  const listId = inputId + '-options';
  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');
  const [highlight, setHighlight] = useState(0);
  const selected = useQuery({
    queryKey: ['admin', 'manager-option', value],
    queryFn: async ({ signal }) => (await api.get('/admin/employee-manager-options', { signal, params: { id: value } })).data.managers?.[0] || null,
    enabled: Boolean(value)
  });
  const results = useQuery({
    queryKey: ['admin', 'manager-options', search, excludeId],
    queryFn: async ({ signal }) => (await api.get('/admin/employee-manager-options', { signal, params: { search, exclude: excludeId } })).data.managers || [],
    enabled: open && !disabled,
    staleTime: 0
  });
  const matches = results.data || [];
  const options = [{ id: '', text: 'No manager (Direct executive)' }, ...matches.map(m => ({ id: m.id, text: label(m) }))];
  const select = option => { onChange(option.id); setOpen(false); setSearch(''); setHighlight(0); };
  const begin = () => { setOpen(true); setSearch(''); setHighlight(0); };
  return (
    <div className="relative" onBlur={e => { if (!e.currentTarget.contains(e.relatedTarget)) setOpen(false); }}>
      <input id={inputId} role="combobox" aria-autocomplete="list" aria-expanded={open} aria-controls={listId}
        aria-activedescendant={open && options[highlight] ? listId + '-' + highlight : undefined}
        autoComplete="off" disabled={disabled}
        className="w-full h-10 rounded-[12px] border border-[var(--line)] bg-[var(--surface)] pl-3.5 pr-9 text-xs text-[var(--text)] focus:border-[var(--brand)] focus:ring-2 focus:ring-[var(--brand)]/20 outline-none transition-all"
        placeholder="Search manager by name or ID..."
        value={open ? search : value ? (selected.data ? label(selected.data) : 'Selected manager') : ''}
        onFocus={begin} onChange={e => { setSearch(e.target.value); setOpen(true); setHighlight(0); }}
        onKeyDown={e => {
          if (e.key === 'Enter') {
            e.preventDefault(); e.stopPropagation();
            if (!open) { begin(); return; }
            if (!results.isFetching && !results.isError && matches.length && search.trim() && highlight === 0) select(options[1]);
            else if (!results.isFetching && !results.isError && options[highlight] && (highlight > 0 || !search.trim())) select(options[highlight]);
          } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!open) { begin(); return; }
            setHighlight(i => Math.max(0, Math.min(options.length - 1, i + (e.key === 'ArrowDown' ? 1 : -1))));
          } else if (e.key === 'Escape') { e.preventDefault(); setOpen(false); }
        }} />
      <button type="button" aria-label="Toggle manager options" tabIndex={-1} disabled={disabled} onMouseDown={e => e.preventDefault()} onClick={() => open ? setOpen(false) : (document.getElementById(inputId)?.focus(), begin())} className="absolute right-2 top-2.5 text-[var(--muted)]"><ChevronDown size={16} /></button>
      {open && <div id={listId} role="listbox" className="absolute z-30 w-full mt-1 bg-[var(--surface)] border border-[var(--line)] rounded-[14px] shadow-lg max-h-56 overflow-y-auto p-1 text-xs">
        {options.map((option, i) => <button type="button" key={option.id || 'none'} id={listId + '-' + i} role="option" aria-selected={value === option.id}
          onMouseDown={e => e.preventDefault()} onClick={() => select(option)} className={'block w-full text-left px-3 py-2 rounded-lg cursor-pointer ' + (highlight === i ? 'bg-[var(--brand-tint)]' : 'hover:bg-[var(--surface-alt)]')}>{option.text}</button>)}
        {results.isFetching ? <p className="px-3 py-2 text-[var(--muted)]">Searching...</p> : results.isError ? <button type="button" onMouseDown={e => e.preventDefault()} onClick={() => results.refetch()} className="px-3 py-2 text-red-600">Unable to load managers. Retry</button> : matches.length === 0 ? <p className="px-3 py-2 text-[var(--muted)]">No matching managers found</p> : null}
      </div>}
    </div>
  );
}
