// Keep mutation dependencies explicit. No query is allowed to cross the
// authenticated session or the distinct loan/sales/branch query namespaces.
export const loanLeadCollectionKey = ['origination', 'leads', 'all'];
export const salesLeadCollectionKey = ['sales', 'leads', 'all'];

const branchViews = [['branchOperationsDashboard'], ['branchOperationsLeads']];
const applicationViews = [
  ['origination', 'applications', 'list'],
  ['branchOperations', 'applications', 'list'],
];

function invalidate(client, keys) {
  return Promise.all(keys.map(queryKey => client.invalidateQueries({ queryKey })));
}

export function invalidateLeadViews(client, pipeline) {
  if (pipeline !== 'loan' && pipeline !== 'sale') throw new Error('Unknown pipeline');
  return invalidate(client, [
    pipeline === 'loan' ? ['origination', 'leads'] : ['sales', 'leads'],
    pipeline === 'loan' ? ['leadsDashboard'] : ['salesDashboard'],
    ...branchViews,
  ]);
}

export function invalidateLoanApplicationViews(client) {
  return invalidate(client, [
    ...applicationViews, ['leadsDashboard'], ['origination', 'leads'], ...branchViews,
  ]);
}

export function invalidateLoanDocumentViews(client) {
  return invalidate(client, applicationViews);
}
