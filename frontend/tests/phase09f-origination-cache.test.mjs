import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createQueryClient } from '../src/api/queryClient.js';
import { RETENTION } from '../src/api/cacheBudget.js';
import { invalidateLeadViews, invalidateLoanApplicationViews, invalidateLoanDocumentViews, loanLeadCollectionKey, salesLeadCollectionKey } from '../src/api/originationCache.js';

test('pipeline retention keeps sensitive applications and drafts short', () => {
  const client=createQueryClient();
  try {
    assert.equal(client.getQueryDefaults(['branchOperationsLeads','all','all','All','',1]).gcTime,RETENTION.medium);
    assert.equal(client.getQueryDefaults(['branchOperations','applications','list']).gcTime,RETENTION.short);
    assert.equal(client.getQueryDefaults(['origination','applications','draft-source','Personal Loan','1']).gcTime,0);
    assert.equal(client.getQueryDefaults(loanLeadCollectionKey).gcTime,RETENTION.short);
    assert.equal(client.getQueryDefaults(salesLeadCollectionKey).gcTime,RETENTION.short);
  } finally {client.clear();}
});

test('loan lead changes invalidate loan and branch views, not sales pipeline or unrelated employee data',async()=>{
  const client=createQueryClient();
  const keys=[loanLeadCollectionKey,salesLeadCollectionKey,['leadsDashboard'],['salesDashboard'],['branchOperationsDashboard','all','all'],['branchOperationsLeads','all','all','All','',1],['employee','profile']];
  try {
    for(const key of keys)client.setQueryData(key,[]);
    await invalidateLeadViews(client,'loan');
    for(const i of [0,2,4,5])assert.equal(client.getQueryState(keys[i]).isInvalidated,true);
    for(const i of [1,3,6])assert.equal(client.getQueryState(keys[i]).isInvalidated,false);
    await invalidateLeadViews(client,'sale');
    for(const i of [1,3])assert.equal(client.getQueryState(keys[i]).isInvalidated,true);
  }finally{client.clear();}
});

test('document updates invalidate both application collections, transfers also invalidate derived directories and dashboards',async()=>{
  const client=createQueryClient();
  const keys=[['origination','applications','list'],['branchOperations','applications','list',1,25,'','All','All','newest'],['leadsDashboard'],['branchOperationsDashboard','all','all'],['origination','leads','members','',1],['salesDashboard'],['origination','applications','draft-source','Business Loan','1']];
  try{
    for(const key of keys)client.setQueryData(key,{applications:[]});
    await invalidateLoanDocumentViews(client);
    for(const i of [0,1])assert.equal(client.getQueryState(keys[i]).isInvalidated,true);
    for(const i of [2,3,4,5,6])assert.equal(client.getQueryState(keys[i]).isInvalidated,false);
    await invalidateLoanApplicationViews(client);
    for(const i of [2,3,4])assert.equal(client.getQueryState(keys[i]).isInvalidated,true);
    for(const i of [5,6])assert.equal(client.getQueryState(keys[i]).isInvalidated,false);
  }finally{client.clear();}
});
