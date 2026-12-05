import { calendarDateKey } from '../utils/calendarDates.js';

// Keep response shapes and key contracts identical between all consumers.
export function employeeResourceOptions(api, resource, month) {
  const monthScoped = resource === 'attendance' || (resource === 'holidays' && Boolean(month));
  const queryKey = resource === 'assessments' ? ['employeeAssessments']
    : monthScoped ? ['employee', resource, month] : ['employee', resource];
  const endpoint = resource === 'mapsRateLimit' ? '/employee/maps-rate-limit-status'
    : resource === 'trainingVideos' ? '/employee/training/videos' : '/employee/' + resource;
  return {
    queryKey,
    queryFn: async ({ signal }) => {
      const { data } = await api.get(endpoint, { signal, ...(monthScoped ? { params: { month } } : {}) });
      if (resource === 'payroll') return data.payslips || [];
      if (resource === 'birthdays') return data?.birthdays || [];
      if (resource === 'expenses') return data?.expenses || [];
      if (['trainingVideos', 'assessments', 'holidays'].includes(resource)) return data || [];
      return data;
    },
  };
}

// Revalidate only attendance and its derived performance summary after a punch.
export function invalidateEmployeeAttendance(client) {
  return Promise.all([
    client.invalidateQueries({ queryKey: ['employee', 'attendance'] }),
    client.invalidateQueries({ queryKey: ['employee', 'performance'] }),
  ]);
}

// Compare normalized server snapshots, retaining only fields edited locally.
export function mergeProfileDraft(draft, previous, next) {
  return Object.fromEntries(Object.entries(next).map(([key, value]) =>
    [key, previous && draft[key] !== previous[key] ? draft[key] : value]));
}

export function updateCachedAttendance(client, record) {
  const month = calendarDateKey(record?.date).slice(0, 7);
  if (!month) return;
  const key = ['employee', 'attendance', month];
  // Do not create a partial month's list from a single punch response.
  client.setQueryData(key, previous => {
    if (!Array.isArray(previous)) return previous;
    const next = [...previous];
    const index = next.findIndex(item => item.id === record.id || item.date === record.date);
    if (index >= 0) next[index] = record;
    else next.unshift(record);
    return next;
  });
}

export function invalidateEmployeeLeave(client) {
  return Promise.all([
    client.invalidateQueries({ queryKey: ['employee', 'leaves'] }),
    invalidateEmployeeAttendance(client),
  ]);
}
