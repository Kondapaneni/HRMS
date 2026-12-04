/**
 * Roles that land on the admin dashboard after login.
 * All others land on the employee dashboard.
 */
const ADMIN_ROLES = ['admin'];

/**
 * Returns the home path for a given role.
 * Used when redirecting an unauthorised user to the page they belong on.
 */
export function getRoleHomePath(role) {
  return ADMIN_ROLES.includes(role) ? '/admin' : '/employee';
}

