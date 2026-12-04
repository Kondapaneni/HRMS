import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import SearchBar from '../components/ui/SearchBar';
import ListPagination from '../components/ui/ListPagination';
import { getLoanMembersPage } from '../services/loanServices';
import { Loader2, Eye, Phone, MapPin } from 'lucide-react';
import { format } from 'date-fns';
import MemberDetailsSidebar from '../components/MemberDetailsSidebar';
import OriginationMobileLoanMemberList from './OriginationMobileLoanMemberList';
import { maskPhoneNumber } from '../utils/phoneUtils';

const OriginationLoanMembersList = () => {
  const [searchTerm, setSearchTerm] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [selectedMember, setSelectedMember] = useState(null);
  const [page,setPage] = useState(1);

  // Debounce the search input
  React.useEffect(() => {
    // An unchanged search must never reset a page (including on initial mount).
    if (searchTerm === debouncedSearch) return;
    const timer = setTimeout(() => {setDebouncedSearch(searchTerm);setPage(1);}, 300);
    return () => clearTimeout(timer);
  }, [searchTerm, debouncedSearch]);

  const {data:response,isLoading,isFetching,error,refetch}=useQuery({
    queryKey:['origination','leads','members',debouncedSearch,page],
    queryFn:getLoanMembersPage,
  });
  const members=response?.members||[];
  const total=response?.total??0;
  if (response && !isFetching && page > Math.max(1, Math.ceil(total / 25))) setPage(Math.max(1, Math.ceil(total / 25)));
  const pagination={page,total,limit:25,setPage,loading:isFetching,error,retry:refetch};

  const formatLoanTypes = (loans) => {
    if (!loans || loans.length === 0) return 'Personal Loan';
    const uniqueTypes = [...new Set(loans.map(l => l.loan_type || 'Personal Loan'))];
    if (uniqueTypes.length <= 2) {
      return uniqueTypes.join(', ');
    } else {
      return `${uniqueTypes.slice(0, 2).join(', ')} +${uniqueTypes.length - 2}`;
    }
  };

  return (
    <>
      {/* Mobile View */}
      <div className="md:hidden">
        <OriginationMobileLoanMemberList {...{searchTerm,setSearchTerm,members,total,isLoading,error,pagination}} />
      </div>

      {/* Web Desktop Experience */}
      <div className="hidden md:block space-y-6 pb-12 font-sans text-[var(--text)]">
        {/* Header Bar */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
          <div>
            <p className="text-[11px] font-semibold text-[var(--muted)] uppercase tracking-wider mb-1">
              Converted Members Directory
            </p>
            <h1 className="text-2xl sm:text-3xl font-semibold text-[var(--text)] tracking-tight flex items-center gap-2">
              <span>Converted Loan Members</span> 
              <span className="text-xs font-semibold text-[var(--badge-success-text)] bg-[var(--badge-success-bg)] px-2.5 py-0.5 rounded-full">
                {total} Converted
              </span>
            </h1>
            <p className="text-xs sm:text-sm text-[var(--muted)] mt-0.5">
              Comprehensive list of borrower prospects converted into active members.
            </p>
          </div>
        </div>

        {/* Search Bar */}
        <div className="bg-[var(--surface)] rounded-[20px] border border-[var(--line)] p-3.5 shadow-xs flex items-center justify-between gap-3">
          <SearchBar
            placeholder="Search members by name, phone..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            isFetching={isFetching}
            wrapperClassName="w-full sm:w-80"
          />
        </div>

        {/* Data Table */}
        <div className="bg-[var(--surface)] rounded-[20px] border border-[var(--line)] shadow-xs overflow-hidden">
          {error ? (
            <div className="p-8 text-center text-xs text-[var(--badge-danger-text)] bg-[var(--badge-danger-bg)]">
              Failed to load members. Please check your network connection.
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-left text-xs">
                <thead className="bg-[var(--surface-alt)] border-b border-[var(--line)] text-[11px] font-semibold text-[var(--muted)] uppercase tracking-wider">
                  <tr>
                    <th className="py-3 px-3.5 whitespace-nowrap">Member Name</th>
                    <th className="py-3 px-3.5 whitespace-nowrap">Contact</th>
                    <th className="py-3 px-3.5 whitespace-nowrap">Location</th>
                    <th className="py-3 px-3.5 whitespace-nowrap">Loan Products</th>
                    <th className="py-3 px-3.5 whitespace-nowrap">Converted Date</th>
                    <th className="py-3 px-3.5 text-right whitespace-nowrap">Action</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[var(--line)]">
                  {isLoading ? (
                    <tr>
                      <td colSpan="6" className="p-12 text-center">
                        <Loader2 className="animate-spin h-6 w-6 text-[var(--brand-deep)] mx-auto mb-2" />
                        <p className="text-xs text-[var(--muted)]">Loading members directory...</p>
                      </td>
                    </tr>
                  ) : members.length === 0 ? (
                    <tr>
                      <td colSpan="6" className="text-center py-12 text-xs text-[var(--muted)]">
                        No converted members found.
                      </td>
                    </tr>
                  ) : (
                    members.map((member) => (
                      <tr 
                        key={member.id} 
                        className="hover:bg-[var(--surface-alt)] transition-colors cursor-pointer"
                        onClick={() => setSelectedMember(member)}
                      >
                        <td className="py-3 px-3.5 font-semibold text-[var(--text)] whitespace-nowrap">
                          <div className="flex items-center gap-2">
                            <div className="w-7 h-7 rounded-[8px] bg-[var(--brand-tint)] text-[var(--brand-deep)] font-semibold flex items-center justify-center text-[11px] shrink-0">
                              {(member.name || 'M').charAt(0).toUpperCase()}
                            </div>
                            <span className="truncate max-w-[135px]">{member.name || 'Unnamed Member'}</span>
                          </div>
                        </td>
                        <td className="py-3 px-3.5 text-[var(--muted)] whitespace-nowrap">
                          <span className="inline-flex items-center gap-1.5">
                            <Phone className="w-3.5 h-3.5 text-[var(--icon-muted)]" />
                            {maskPhoneNumber(member.phone)}
                          </span>
                        </td>
                        <td className="py-3 px-3.5 text-[var(--muted)] max-w-[160px] truncate" title={member.address}>
                          <span className="inline-flex items-center gap-1.5">
                            <MapPin className="w-3.5 h-3.5 text-[var(--icon-muted)] shrink-0" />
                            <span className="truncate max-w-[145px]">{member.address || '—'}</span>
                          </span>
                        </td>
                        <td className="py-3 px-3.5 text-[var(--text)] font-medium whitespace-nowrap">
                          <span className="inline-flex items-center px-2.5 py-0.5 rounded-[8px] text-[11px] bg-[var(--surface-alt)] border border-[var(--line)] text-[var(--text)] whitespace-nowrap font-medium">
                            {formatLoanTypes(member.loans)}
                          </span>
                        </td>
                        <td className="py-3 px-3.5 text-[var(--muted)] whitespace-nowrap">
                          {member.updated_at || member.created_at ? format(new Date(member.updated_at || member.created_at), 'MMM d, yyyy') : '—'}
                        </td>
                        <td className="py-3 px-3.5 text-right whitespace-nowrap" onClick={(e) => e.stopPropagation()}>
                          <button 
                            type="button"
                            onClick={() => setSelectedMember(member)}
                            className="px-3 py-1 text-xs font-semibold text-[var(--brand-deep)] hover:bg-[var(--brand-tint)] rounded-full transition-colors cursor-pointer inline-flex items-center gap-1 whitespace-nowrap"
                          >
                            <Eye size={13} />
                            <span>Details</span>
                          </button>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          )}
          <ListPagination {...pagination} />
        </div>
      </div>

      <MemberDetailsSidebar 
        isOpen={!!selectedMember} 
        onClose={() => setSelectedMember(null)} 
        member={selectedMember} 
      />
    </>
  );
};

export default OriginationLoanMembersList;