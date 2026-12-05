// Candidate-only responsive directory acceptance. All traffic is intercepted locally.
import {pathToFileURL} from 'node:url';
import {writeFileSync} from 'node:fs';
import assert from 'node:assert/strict';
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const base='http://127.0.0.1:4174';
const browser=await chromium.launch();
const cases=[];
const routes=[
  ['/employee/loans/origination/leads','leads/list','leads',25],
  ['/employee/loans/origination/members','members','members',25],
  ['/employee/sales/origination/leads','sales/leads','leads',25],
  ['/employee/branch-operations/leads','branch-operations/leads','leads',25],
  ['/employee/loans/origination/applications','loans/applications','applications',10],
  ['/employee/branch-operations/loans-applications','branch-operations/applications','applications',10],
];
const profile={id:'10000000-0000-4000-8000-000000000000',email:'phase08@example.invalid',role:'employee',forcePasswordChange:false,firstName:'Phase08',lastName:'Fixture',featureAccess:{canLoanOrigination:true,canSalesOrigination:true,canBranchOperations:true},isActive:true};
const branch={id:'branch-ci',name:'CI Branch'};
const label=n=>'CI-Prospect-'+String(n).padStart(3,'0');
const records=Array.from({length:63},(_,i)=>{
  const n=i+1,id='10000000-0000-4000-8000-'+String(n).padStart(12,'0');
  const name=label(n),phone=String(n).padStart(10,'0');
  return {id,lead_id:id,name,phone,address:'CI address',loan_type:'Personal Loan',product_type:'Personal Loan',status:'Converted',created_at:'2026-01-01T00:00:00Z',branch:branch.id,creator_name:'CI Officer',pipeline_name:'Loans',is_sale:false,loans:[{id,loan_type:'Personal Loan',status:'Converted'}],application_id:'CI-LA-'+n,applicant_name:name,phone_number:phone,form_data:{applicant_name:name,phone_number:phone,loan_amount:1000},documents:{},audit_logs:[],stage_history:[],is_new:false};
});
const counts={All:63,New:0,Created:0,'Follow Up':0,Converted:63,'Not Interested':0,'Under Review':0,Approved:63,Rejected:0,Draft:0,loans:63,sales:0};
async function run(spec,viewport){
  const [path,endpoint,field,limit]=spec;
  const context=await browser.newContext({viewport,serviceWorkers:'block',reducedMotion:'reduce',isMobile:viewport.width<768,hasTouch:viewport.width<768});
  await context.addInitScript(memory => Object.defineProperty(navigator, 'deviceMemory', { configurable:true, get:()=>memory }), viewport.width<768?2:8);
  const page=await context.newPage();
  const errors=[],requests=[];
  page.on('pageerror',e=>errors.push(String(e)));
  await page.route('**/*',async route=>{
    const url=new URL(route.request().url());
    if(url.origin!==base)return route.abort();
    if(!url.pathname.startsWith('/api/'))return route.continue();
    const key=url.pathname.slice(5);
    if(key===endpoint){
      const actualLimit=Number(url.searchParams.get('limit')),offset=Number(url.searchParams.get('offset')),search=url.searchParams.get('search')||'';
      requests.push({actualLimit,offset,search});
      if(actualLimit!==limit||!Number.isInteger(offset)||offset<0)return route.fulfill({status:400,json:{error:'Unexpected unbounded directory request'}});
      const matched=records.filter(x=>x.name.toLowerCase().includes(search.toLowerCase()));
      const rows=matched.slice(offset,offset+limit).map(x=>field==='applications'?{...x,status:'Approved'}:x);
      return route.fulfill({json:{success:true,[field]:rows,total:matched.length,branch,creators:[],counts,stats:field==='applications'?{totalCount:63,approvedCount:63,inReviewCount:0,draftCount:0}:counts}});
    }
    const data={me:profile,news:{news_headlines:[],maintenance_mode:false},'employee/profile':{profile,assets:[],team:null},'employee/assessments':{assessments:[]},'employee/training/videos':{videos:[]},'mfa/status':{authorized:false},'user/theme':{success:true},branches:{branches:[]}};
    if(key in data)return route.fulfill({json:data[key]});
    return route.fulfill({status:404,json:{error:'Unavailable in isolated fixture'}});
  });
  const result=[];
  try{
    const visibleName=n=>page.getByText(label(n),{exact:true}).and(page.locator(':visible')).first();
    const next=page.getByRole('button',{name:'Next page',exact:true});
    const prev=page.getByRole('button',{name:'Previous page',exact:true});
    await page.goto(base+path,{waitUntil:'domcontentloaded'});
    await visibleName(1).waitFor({timeout:20000});
    assert(await prev.isDisabled());assert(await next.isEnabled());result.push('first page');
    await next.click();await visibleName(limit+1).waitFor({timeout:15000});
    assert(!(await visibleName(1).isVisible()));result.push('next page');
    // Cross the longest search debounce interval, without changing the search.
    // A stale mount timer must not navigate back to page one.
    await page.waitForTimeout(350);
    assert(await visibleName(limit+1).isVisible(), 'Page two was reset without a search change');
    assert(await prev.isEnabled(), 'Previous page must remain enabled after debounce interval');
    assert(requests.some(x=>x.offset===limit&&x.search===''));
    result.push('page two remains stable after search debounce');
    await prev.click();await visibleName(1).waitFor({timeout:15000});result.push('previous page');
    await next.click();await visibleName(limit+1).waitFor({timeout:15000});
    const search=page.locator('#main-scroll-container input:visible').first();
    await search.fill(label(63));await visibleName(63).waitFor({timeout:15000});
    assert(requests.some(x=>x.search===label(63)&&x.offset===0));assert(await next.isDisabled());result.push('search beyond original first 50');
    await search.fill('no matching prospect');
    await page.getByText('0 records',{exact:true}).and(page.locator(':visible')).first().waitFor({timeout:15000});
    assert(await next.isDisabled());result.push('empty result');
    await search.fill('');await visibleName(1).waitFor({timeout:15000});
    assert.deepEqual(errors,[]);assert(requests.every(x=>x.actualLimit===limit));
    result.push('clear search restores first page');
    cases.push({path,viewport,result,requests,errors});
  }catch(error){
    const failure={path,viewport,result,requests,errors,error:String(error),pagination:await page.locator('[aria-label="List pagination"]:visible').allTextContents()};
    cases.push(failure);
    console.error(JSON.stringify({phase09DirectoryFailure:failure}));
    writeFileSync(process.argv[2],JSON.stringify({phase08SpecializedCases:cases,failure},null,2)+'\n');
    throw error;
  }finally{await context.close();}
}
async function runDashboard(path,endpoint,viewport,limit){
  const context=await browser.newContext({viewport,serviceWorkers:'block',reducedMotion:'reduce',isMobile:viewport.width<768,hasTouch:viewport.width<768});
  await context.addInitScript(memory => Object.defineProperty(navigator, 'deviceMemory', { configurable:true, get:()=>memory }), viewport.width<768?2:8);
  const page=await context.newPage(),errors=[],requests=[];
  page.on('pageerror',e=>errors.push(String(e)));
  await page.route('**/*',async route=>{
    const url=new URL(route.request().url());
    if(url.origin!==base)return route.abort();
    if(!url.pathname.startsWith('/api/'))return route.continue();
    const key=url.pathname.slice(5);
    requests.push(key);
    if(key===endpoint)return route.fulfill({json:{branch,creators:[],recentLeads:records.slice(0,limit),recentApplications:[],stats:{total_leads_month:63,active_opportunities:30,converted_leads:33,percent_change_total:0,percent_change_active:0,percent_change_converted:0},dailyData:[],monthlyData:[]}});
    const data={me:profile,news:{news_headlines:[],maintenance_mode:false},'employee/profile':{profile,assets:[],team:null},'employee/assessments':{assessments:[]},'employee/training/videos':{videos:[]},'mfa/status':{authorized:false},'user/theme':{success:true},branches:{branches:[]}};
    if(key in data)return route.fulfill({json:data[key]});
    return route.fulfill({status:404,json:{error:'Unavailable in isolated fixture'}});
  });
  try{
    await page.goto(base+path,{waitUntil:'domcontentloaded'});
    const visibleName=n=>page.getByText(label(n),{exact:true}).and(page.locator(':visible')).first();
    await visibleName(1).waitFor({timeout:20000});
    await visibleName(limit).waitFor({timeout:15000});
    assert(!(await visibleName(limit+1).isVisible()));
    assert.equal(requests.filter(x=>x===endpoint).length,1,'Dashboard should share a single responsive request');
    assert(!requests.some(x=>['leads/list','sales/leads','branch-operations/leads','loans/applications','branch-operations/applications'].includes(x)),'Dashboard must not fetch a full directory');
    assert.deepEqual(errors,[]);
    cases.push({path,viewport,result:['bounded recent records','one shared dashboard request','no full directory request'],requests,errors});
  }finally{await context.close();}
}
try{
  for(const spec of routes)for(const viewport of [{width:1280,height:900},{width:390,height:844}])await run(spec,viewport);
  for(const [path,endpoint,limit] of [['/employee/loans/origination','leads/dashboard',5],['/employee/sales/origination','sales/dashboard',5],['/employee/branch-operations/dashboard','branch-operations/dashboard',10]])for(const viewport of [{width:1280,height:900},{width:390,height:844}])await runDashboard(path,endpoint,viewport,limit);
  const report={phase08SpecializedCases:cases,count:cases.reduce((n,x)=>n+x.result.length,0)};
  writeFileSync(process.argv[2],JSON.stringify(report,null,2)+'\n');console.log(JSON.stringify(report));
}finally{await browser.close();}
