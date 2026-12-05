import { deviceCachePolicy } from './deviceCachePolicy.js';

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

// Constrained devices warm code only on actual navigation intent; no idle
// imports or speculative data requests. Normal destination fetches still run.
export function canWarmIntent(eventType, policy = deviceCachePolicy()) {
  return eventType === 'pointerdown' || policy.idleRoutes > 0;
}

export function canPrefetchIntent(policy = deviceCachePolicy()) {
  return policy.dataPrefetch;
}
