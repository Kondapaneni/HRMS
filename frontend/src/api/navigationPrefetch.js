export function canWarmNavigation(connection, visibility, online) {
  return visibility === 'visible' && online !== false && !connection?.saveData &&
    !['slow-2g', '2g'].includes(connection?.effectiveType);
}

// Only explicit read-only resources with identical page query contracts.
// No assessment attempts, documents, camera, location, payroll or MFA reads.
export function employeeIntentResource(profile, pathname, month) {
  if (!profile || profile.forcePasswordChange || !['employee','hr','manager'].includes(profile.role)) return null;
  const resources = {
    '/employee/attendance': ['attendance', month],
    '/employee/leaves': ['leaves'],
    '/employee/performance': ['performance'],
    '/employee/expenses': ['expenses'],
    '/employee/profile': ['profile'],
  };
  return Object.hasOwn(resources, pathname) ? resources[pathname] : null;
}
