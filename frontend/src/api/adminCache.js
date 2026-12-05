// Mutation-to-resource dependencies, not blanket cache resets.
const directoryKeys = [
  ['admin', 'employees'], ['admin', 'employees-dropdown'],
  ['admin', 'employees-dropdown-regularize'], ['admin', 'employeesList'],
  ['admin', 'manager-option'], ['admin', 'manager-options'],
  ['adminEmployeesForAssignment'], ['globalSearch'], ['admin_report_employees'],
  ['admin', 'dashboard'], ['admin', 'attendance'], ['admin', 'payroll', 'pending-employees'],
];

export function invalidateResources(client, keys) {
  return Promise.all(keys.map(queryKey => client.invalidateQueries({ queryKey })));
}

export function invalidateAdminEmployee(client, id) {
  return invalidateResources(client, [
    ...directoryKeys,
    ...(id ? [['admin', 'employee', id], ['admin', 'employee-settings', id],
      ['admin', 'performance', id], ['admin', 'attendance-regularize', id]] : []),
  ]);
}

export function invalidateAdminAttendance(client) {
  return invalidateResources(client, [
    ['admin', 'attendance'], ['admin', 'attendance-regularize'],
    ['admin', 'performance'], ['admin', 'dashboard'], ['admin_report_attendance'],
    ['admin', 'payroll', 'pending-employees'],
    ['employee', 'attendance'], ['employee', 'performance'],
  ]);
}

export function invalidateAdminHolidays(client) {
  return invalidateResources(client, [
    ['admin', 'holidays'], ['admin', 'holidays-archive'],
    ['employee', 'holidays'], ['admin', 'attendance'],
    ['admin', 'attendance-regularize'], ['employee', 'attendance'],
    ['admin_report_attendance'], ['admin', 'payroll', 'pending-employees'],
  ]);
}

export function invalidateAdminPayroll(client) {
  return invalidateResources(client, [
    ['admin', 'payroll'], ['admin_report_payroll'], ['admin', 'dashboard'], ['employee', 'payroll'],
  ]);
}

export function adminShiftOptions(api) {
  return {
    queryKey: ['admin', 'shifttimes'],
    queryFn: async ({ signal }) => (await api.get('/admin/shifttimes', { signal })).data || [],
  };
}

export function normalizeAdminEmployee(employee) {
  const clean = Object.fromEntries(Object.entries(employee).map(([key, value]) => [key, value ?? '']));
  for (const key of ['dateOfBirth', 'joinDate']) if (clean[key]) clean[key] = clean[key].split('T')[0];
  for (const key of ['gender', 'maritalStatus', 'weekOff']) {
    if (clean[key]) clean[key] = clean[key].charAt(0).toUpperCase() + clean[key].slice(1).toLowerCase();
  }
  return clean;
}

const editableEmployeeFields = new Set([
  'firstName','lastName','email','phone','department','position','branch','joinDate','salary',
  'gender','maritalStatus','nationality','address','panNumber','dateOfBirth','bloodGroup',
  'workEmail','employmentType','noticePeriod','shiftTime','workMode','weekOff',
  'emergencyContact','emergencyPhone','managerId',
]);

export function mergeAdminEmployeeDraft(draft, previous, next, canViewSalary) {
  const result = normalizeAdminEmployee(next);
  if (previous && previous.id === next.id) {
    const prior = normalizeAdminEmployee(previous);
    for (const key of editableEmployeeFields) {
      if (Object.hasOwn(result, key) && Object.hasOwn(draft, key) && draft[key] !== prior[key]) {
        result[key] = draft[key];
      }
    }
  }
  // Never carry a salary from a previous response into a restricted form.
  if (!canViewSalary) delete result.salary;
  return result;
}
