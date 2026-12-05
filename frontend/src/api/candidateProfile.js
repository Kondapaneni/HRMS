// One resource contract shared by layout, dashboard, jobs and profile.
export const candidateProfileKey = id => ['candidate', 'profile', id];

export function candidateProfileOptions(api, id) {
  return {
    queryKey: candidateProfileKey(id),
    enabled: !!id,
    staleTime: 60_000,
    refetchOnMount: true,
    refetchOnWindowFocus: true,
    queryFn: async ({ signal }) => {
      const { data } = await api.get('/candidate/profile', { signal });
      return data?.profile || null;
    },
  };
}

// A background refresh must not overwrite fields edited since the last snapshot.
export function reconcileCandidateDraft(draft, previous, next) {
  const result = { ...draft };
  for (const [field, source] of Object.entries({
    phone: 'phone', address: 'address', currentTitle: 'current_title', experience: 'experience',
  })) {
    if (!previous || draft[field] === (previous[source] || '')) result[field] = next[source] || '';
  }
  result.resumes = Array.isArray(next.resume_url) ? next.resume_url : [];
  result.avatarUrl = next.avatar_url || draft.avatarUrl;
  return result;
}
