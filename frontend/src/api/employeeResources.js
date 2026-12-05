// Keep response shapes and key contracts identical between all consumers.
export function employeeResourceOptions(api, resource, month) {
  const queryKey = resource === 'attendance' ? ['employee', resource, month] : ['employee', resource];
  const endpoint = resource === 'mapsRateLimit' ? '/employee/maps-rate-limit-status' : '/employee/' + resource;
  return {
    queryKey,
    queryFn: async ({ signal }) => {
      const { data } = await api.get(endpoint, { signal, ...(resource === 'attendance' ? { params: { month } } : {}) });
      if (resource === 'payroll') return data.payslips || [];
      if (resource === 'birthdays') return data?.birthdays || [];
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
