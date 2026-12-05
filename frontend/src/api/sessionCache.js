import { clearTransientRouteState } from './transientRouteState.js';

// Memory-only request epoch. This is not an authentication token.
let epoch = 0;
const listeners = new Set();
export const SESSION_CHANGE_KEY = 'karyahr:session-change';
export const SESSION_RECHECK_MS = 60_000;

export const currentSessionEpoch = () => epoch;
export const advanceSessionEpoch = () => {
  clearTransientRouteState();
  return ++epoch;
};
export const isCurrentSessionEpoch = value => value === epoch;

export function subscribeSessionStatus(listener) {
  listeners.add(listener);
  return () => listeners.delete(listener);
}

export function reportSessionStatus(requestEpoch, kind) {
  if (isCurrentSessionEpoch(requestEpoch)) {
    for (const listener of listeners) listener(kind);
  }
}

// Only a random change notification is stored; never identity, credentials or API data.
export function publishSessionChange() {
  try {
    localStorage.setItem(SESSION_CHANGE_KEY, crypto.randomUUID());
  } catch { /* Revalidation on focus and polling still applies. */ }
}

export function sessionScope(profile) {
  if (!profile) return null;
  if (typeof profile.sessionCacheScope === 'string' && /^[a-f0-9]{64}$/.test(profile.sessionCacheScope)) {
    return profile.sessionCacheScope;
  }
  // Compatibility with existing isolated fixtures and an older server during rollout.
  return JSON.stringify([
    profile.id, profile.email, profile.role, profile.department, profile.position,
    profile.employeeId, profile.forcePasswordChange,
    Object.entries(profile.featureAccess || {}).sort(([a], [b]) => a.localeCompare(b)),
  ]);
}

export function sessionDeadline(profile, requestStartedAt) {
  const seconds = profile.sessionRemainingSeconds;
  if (Number.isInteger(seconds) && seconds >= 0 && seconds <= 86400) {
    return requestStartedAt + seconds * 1000;
  }
  // A missing expiry must never authorize indefinite retention.
  return requestStartedAt + 2 * SESSION_RECHECK_MS;
}

export function retireSessionClient(client) {
  // Cancellation begins synchronously. Late mutation callbacks hold only the retired client.
  const pending = client.getQueryCache().getAll();
  const cancellation = client.cancelQueries();
  client.clear();
  // The canceled fetch can finish its internal teardown after clear().
  void cancellation.then(() => {
    for (const query of pending) {
      if (client.getQueryCache().get(query.queryHash) !== query) query.destroy();
    }
  });
}
