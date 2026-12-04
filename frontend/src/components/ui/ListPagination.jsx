import React from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

export default function ListPagination({ page, total, limit, setPage, loading, error, retry }) {
  const pages = Math.max(1, Math.ceil(total / limit));
  return <div className="flex flex-wrap items-center justify-between gap-3 border-t border-[var(--line)] p-4 text-xs text-[var(--muted)]" aria-label="List pagination">
    <span aria-live="polite">{error ? 'Unable to load records.' : loading ? 'Loading records…' : total ? `${(page-1)*limit+1}–${Math.min(page*limit,total)} of ${total}` : '0 records'}</span>
    <div className="flex items-center gap-3">
      {error && <button type="button" onClick={retry} className="rounded-full border border-[var(--line)] px-3 py-2">Retry</button>}
      <button type="button" aria-label="Previous page" disabled={page<=1||loading} onClick={()=>setPage(p=>Math.max(1,p-1))} className="rounded-full border border-[var(--line)] p-2 disabled:opacity-40"><ChevronLeft size={16}/></button>
      <span>Page {page} of {pages}</span>
      <button type="button" aria-label="Next page" disabled={page>=pages||loading||error} onClick={()=>setPage(p=>Math.min(pages,p+1))} className="rounded-full border border-[var(--line)] p-2 disabled:opacity-40"><ChevronRight size={16}/></button>
    </div>
  </div>;
}
