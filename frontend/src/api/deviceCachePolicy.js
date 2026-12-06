// Device Memory is an optional, rounded hardware hint, not available free RAM.
// Unsupported browsers (including iOS Safari) use the conservative balanced tier.
const MiB = 1024 * 1024;
const tiers = Object.freeze({
  constrained: Object.freeze({ tier: 'constrained', maxBytes: 4 * MiB, maxEntries: 30, idleRoutes: 0, dataPrefetch: false }),
  balanced: Object.freeze({ tier: 'balanced', maxBytes: 8 * MiB, maxEntries: 60, idleRoutes: 1, dataPrefetch: true }),
  standard: Object.freeze({ tier: 'standard', maxBytes: 16 * MiB, maxEntries: 120, idleRoutes: 2, dataPrefetch: true }),
});

export function deviceCachePolicy(memory = globalThis.navigator?.deviceMemory) {
  if (!Number.isFinite(memory) || memory <= 0) return tiers.balanced;
  if (memory <= 2) return tiers.constrained;
  if (memory <= 4) return tiers.balanced;
  return tiers.standard;
}

// One recent result per family may receive eviction preference. No payroll,
// documents, credentials, permissions, assessment attempts or location data.
// This affects eviction order only, never freshness, gcTime or authorization.
const priorityFamilies = [
  ['employee','profile'], ['employee','attendance'], ['employee','leaves'],
  ['employee','performance'], ['employee','expenses'], ['employee','holidays'],
  ['candidate','profile'], ['candidate','dashboard'], ['candidate','jobs_page'],
  ['candidate','applications'], ['admin','dashboard'], ['admin','employees'],
  ['admin','attendance'], ['admin','leaves'], ['admin','expenses'],
  ['leadsDashboard'], ['salesDashboard'], ['branchOperationsDashboard'],
  ['origination','leads','list'], ['sales','leads','list'], ['branchOperationsLeads'],
];

export function priorityFamily(key) {
  const family = priorityFamilies.find(prefix => prefix.every((part, index) => key[index] === part));
  return family ? JSON.stringify(family) : null;
}
