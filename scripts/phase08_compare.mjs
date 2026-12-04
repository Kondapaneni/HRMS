import assert from 'node:assert/strict';
import {readFileSync,writeFileSync} from 'node:fs';
import {join} from 'node:path';
const dir=process.argv[2]||'phase08-results';
const load=name=>JSON.parse(readFileSync(join(dir,name),'utf8'));
const before=load('before-build.json'),after=load('after-build.json');
const b=load('before-browser.json'),a=load('after-browser.json');
assert.notEqual(before.commit,after.commit,'Before and after must differ');
for(const [rows,build] of [[b,before],[a,after]]){
  assert(rows.every(r=>r.servedCommit===build.buildVersion.commit&&build.commit.startsWith(r.servedCommit)),'Browser measurements must match the built commit');
  assert(rows.every(r=>build.entryScripts.every(p=>r.scriptResources.some(s=>s.name==='/'+p))),'Browser measurements must contain correct entry scripts');
}
const median=values=>{assert(values.length>0&&values.every(Number.isFinite),'Missing sample');return [...values].sort((x,y)=>x-y)[Math.floor(values.length/2)];};
const metrics={};
function compare(key,oldValue,newValue){assert(Number.isFinite(oldValue)&&Number.isFinite(newValue),key+' unavailable');metrics[key]={before:oldValue,after:newValue,reductionPct:oldValue?Math.round((1-newValue/oldValue)*10000)/100:null};}
compare('initialJsRawBytes',before.initialJavaScript.rawBytes,after.initialJavaScript.rawBytes);
compare('initialJsGzipBytes',before.initialJavaScript.gzipBytes,after.initialJavaScript.gzipBytes);
compare('totalJsRawBytes',before.totalJavaScript.rawBytes,after.totalJavaScript.rawBytes);
compare('eagerPageImports',before.eagerPageImports,after.eagerPageImports);
compare('wildcardPatternMatches',before.wildcardCount,after.wildcardCount);
compare('adminPollingIntervalMs',before.adminPollingMs,after.adminPollingMs);
compare('authMinimumDelayMs',before.authMinimumDelayMs,after.authMinimumDelayMs);
for(const role of ['anonymous','employee','admin']){
  const br=b.filter(x=>x.role===role),ar=a.filter(x=>x.role===role);
  assert.equal(br.length,3);assert.equal(ar.length,3);
  for(const k of ['readyMs','routeReadyMs','scriptDecodedBytes']){
    compare(role+'_'+k,median(br.map(x=>x[k])),median(ar.map(x=>x[k])));
  }
}
const revisits=x=>x.filter(r=>r.role==='employee').map(r=>r.profileReturnRequests);
const polling=x=>x.filter(r=>r.role==='admin').map(r=>r.pendingDocumentRequestsIn16s);
compare('profileReturnRequests',median(revisits(b)),median(revisits(a)));
compare('pendingDocumentRequestsIn16s',median(polling(b)),median(polling(a)));
const report={before:before.commit,after:after.commit,metrics,notes:['Medians of three local fixture runs. Not production latency.','A negative reduction percentage denotes growth, not a benefit.','Total JS includes all lazy chunks; initial static JS and actual route bytes are different measurements.','The existing 1200ms startup delay and original logo are intentionally preserved.','Cold route timing gate allows 150ms local runner variability; actual results remain visible.']};
writeFileSync(join(dir,'comparison.json'),JSON.stringify(report,null,2)+'\n');
console.log(JSON.stringify(report));
assert(after.initialJavaScript.rawBytes<before.initialJavaScript.rawBytes*0.5,'Static entry JS should shrink by at least 50%');
for (const role of ['employee','admin']) {
  const timing=metrics[role+'_routeReadyMs'];
  assert(timing.after<=timing.before+150,role+' cold route median regressed by more than 150ms');
}
assert(after.wildcardCount===0,'Remaining audited wildcard SQL');
assert(after.logoBytes===before.logoBytes,'Original branding asset changed');
assert(after.authMinimumDelayMs===before.authMinimumDelayMs,'Approved startup pacing changed');
assert(after.profileCacheOptIn&&revisits(a).every(n=>n===0),'Profile cache regression');
assert(polling(a).every(n=>n===0),'Unexpected 16-second badge polling');
