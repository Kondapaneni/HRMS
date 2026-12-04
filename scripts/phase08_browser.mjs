// Deterministic local browser fixtures; no real accounts, requests or records.
import { pathToFileURL } from 'node:url';
const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { performance } from 'node:perf_hooks';
const base=process.env.PHASE08_BASE_URL;
assert(['http://127.0.0.1:4173','http://127.0.0.1:4174'].includes(base),'Expected isolated preview URL');
const build=JSON.parse(readFileSync(process.env.PHASE08_BUILD_JSON,'utf8'));
const version=await (await fetch(base+'/version.json',{cache:'no-store'})).json();
assert.deepEqual(version,build.buildVersion,'Wrong preview server/build identity');
assert(build.commit.startsWith(version.commit),'Preview commit does not match measured checkout');
const expectedEntries=build.entryScripts.map(p=>'/'+p);
assert(expectedEntries.length>0,'No entry scripts');
const result=[];
const profile=role=>({id:'10000000-0000-4000-8000-000000000001',email:'phase08@example.invalid',role,forcePasswordChange:false,firstName:'Phase08',lastName:'Fixture',employeeId:'CI-1',featureAccess:{},isActive:true});
const browser=await chromium.launch();
async function run(role,path){
  const context=await browser.newContext({viewport:{width:1280,height:900},serviceWorkers:'block',reducedMotion:'reduce'});
  const page=await context.newPage();
  const calls={};
  const errors=[];
  page.on('pageerror',e=>errors.push(String(e)));
  await page.route('**/*',async route=>{
    const req=route.request(),url=new URL(req.url());
    if(url.origin!==base)return route.abort();
    if(!url.pathname.startsWith('/api/'))return route.continue();
    const key=url.pathname.slice(5);
    calls[key]=(calls[key]||0)+1;
    if(key==='me'&&role==='anonymous')return route.fulfill({status:401,json:{error:'Not authenticated'}});
    const data={me:profile(role),news:{news_headlines:[],maintenance_mode:false},'employee/profile':{profile:profile(role),assets:[],team:null},'employee/payroll':{payslips:[]},'mfa/status':{authorized:false},'admin/audit-logs':{data:[],idMap:{},pagination:{page:1,total:0,totalPages:0,limit:15}},'admin/recruitment/pending-documents-count':{count:0},'user/theme':{success:true}};
    if(key in data)return route.fulfill({json:data[key]});
    return route.fulfill({status:404,json:{error:'Unavailable in test fixture'}});
  });
  try{
    const started=performance.now();
    await page.goto(base+path,{waitUntil:'domcontentloaded'});
    const ready=role==='anonymous'?page.locator('.auth-screen'):page.locator('[data-app-shell]');
    await ready.waitFor({state:'visible',timeout:30000});
    if(role==='employee')await page.waitForFunction(()=>document.querySelector('#main-scroll-container')?.textContent.includes('Phase08'),null,{timeout:15000});
    const readyMs=performance.now()-started;
    if(role==='admin')await page.getByText('No audit logs found',{exact:true}).waitFor({state:'visible',timeout:15000});
    const routeReadyMs=performance.now()-started;
    // Allow initial route module and API response processing to settle.
    await page.waitForTimeout(500);
    const resources=await page.evaluate(()=>performance.getEntriesByType('resource').filter(x=>new URL(x.name).origin===location.origin&&new URL(x.name).pathname.endsWith('.js')).map(x=>({name:new URL(x.name).pathname,encodedBodySize:x.encodedBodySize,decodedBodySize:x.decodedBodySize,transferSize:x.transferSize})));
    assert(expectedEntries.every(name=>resources.some(r=>r.name===name)),'Browser did not request expected build entry');
    const entry={role,path,servedCommit:version.commit,readyMs,routeReadyMs,initialApiRequests:{...calls},scriptResources:resources,scriptDecodedBytes:resources.reduce((n,x)=>n+x.decodedBodySize,0),scriptEncodedBytes:resources.reduce((n,x)=>n+x.encodedBodySize,0)};
    if(role==='employee'){
      const before=calls['employee/profile']||0;
      // AppShell navigation is a real SPA link, not a new document.
      const payroll=page.locator('[data-app-shell] a[href="/employee/payroll"]:visible').first();
      const profileLink=page.locator('[data-app-shell] a[href="/employee/profile"]:visible').first();
      assert(await payroll.count()&&await profileLink.count(),'Profile revisit links missing');
      {
        await payroll.click();await page.waitForURL('**/employee/payroll');await page.getByText('Payroll & salary records',{exact:true}).waitFor({state:'visible',timeout:15000});await page.waitForTimeout(500);
        await profileLink.click();await page.waitForURL('**/employee/profile');await page.waitForFunction(()=>document.querySelector('#main-scroll-container')?.textContent.includes('Phase08'));await page.waitForTimeout(500);
        entry.profileReturnRequests=(calls['employee/profile']||0)-before;
      }
    }
    if(role==='admin'){
      const before=calls['admin/recruitment/pending-documents-count']||0;
      await page.waitForTimeout(16000);
      entry.pendingDocumentRequestsIn16s=(calls['admin/recruitment/pending-documents-count']||0)-before;
    }
    entry.totalApiRequests=calls;
    assert.deepEqual(errors,[]);
    result.push(entry);
  }finally{await context.close();}
}
try{
  for(let repeat=0;repeat<3;repeat++){
    await run('anonymous','/login');
    await run('employee','/employee/profile');
    await run('admin','/admin/audit-logs');
  }
  writeFileSync(process.argv[2],JSON.stringify(result,null,2)+'\n');
  console.log(JSON.stringify(result));
}finally{await browser.close();}
