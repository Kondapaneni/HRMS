// Built-app low-memory report test with isolated API fixtures only.
import assert from 'node:assert/strict';
import {pathToFileURL} from 'node:url';
import {writeFileSync} from 'node:fs';
const {chromium}=await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const base='http://127.0.0.1:4174';
const browser=await chromium.launch();
const context=await browser.newContext({viewport:{width:1280,height:900},serviceWorkers:'block',reducedMotion:'reduce'});
await context.addInitScript(()=>Object.defineProperty(navigator,'deviceMemory',{configurable:true,get:()=>2}));
const page=await context.newPage();
const errors=[],checks=[],months=[];
page.on('pageerror',error=>errors.push(String(error)));
let release;
let gate=new Promise(resolve=>{release=resolve;});
let shouldFail=false;
await page.route('**/*',async route=>{
  const url=new URL(route.request().url());
  if(url.origin!==base)return route.abort();
  if(!url.pathname.startsWith('/api/'))return route.continue();
  const path=url.pathname.slice(5);
  if(path==='admin/reports/attendance'){
    months.push(url.searchParams.get('month'));
    await gate;
    return shouldFail?route.fulfill({status:503,json:{error:'Temporary isolated test failure'}}):route.fulfill({json:{data:[]}});
  }
  const fixtures={
    me:{id:'10000000-0000-4000-8000-000000000000',email:'reports@example.invalid',role:'admin',forcePasswordChange:false,firstName:'Reports',lastName:'Fixture',featureAccess:{},isActive:true,sessionCacheScope:'a'.repeat(64),sessionRemainingSeconds:600},
    news:{news_headlines:[],maintenance_mode:false},
    'admin/recruitment/pending-documents-count':{count:0},
    'admin/reports/employees':{data:[{Department:'Test department',Position:'Test role'}]},
    'admin/reports/payroll':{data:[]}
  };
  return path in fixtures?route.fulfill({json:fixtures[path]}):route.fulfill({status:404,json:{error:'Unavailable in isolated test'}});
});
try{
  await page.goto(base+'/admin/reports',{waitUntil:'domcontentloaded'});
  const header=page.getByRole('heading',{name:'Reports and analytics',exact:true});
  const employeeChart=page.getByText('Employees by department',{exact:true});
  const loading=page.getByText('Loading attendance report...',{exact:true});
  const payroll=page.getByText(/No payroll data found for/);
  await loading.waitFor({timeout:20000});
  await employeeChart.waitFor({timeout:15000});
  await payroll.waitFor({timeout:15000});
  assert(await header.isVisible());
  checks.push('initial missing attendance data does not block other report sections');
  const input=page.locator('input[title="Select month for attendance"]');
  const firstMonth=await input.inputValue();
  release();
  await page.getByText('No attendance data found for '+firstMonth,{exact:true}).waitFor();
  const nextMonth=firstMonth==='2026-01'?'2026-02':'2026-01';
  gate=new Promise(resolve=>{release=resolve;});
  await input.fill(nextMonth);
  await loading.waitFor({timeout:15000});
  assert(await header.isVisible()&&await employeeChart.isVisible()&&await payroll.isVisible());
  assert.equal(await page.getByText('No attendance data found for '+firstMonth,{exact:true}).count(),0);
  checks.push('changing month preserves page and other charts without showing another month data');
  shouldFail=true;
  release();
  await page.getByText('Unable to load attendance report.',{exact:true}).waitFor({timeout:15000});
  assert(await employeeChart.isVisible()&&await payroll.isVisible());
  checks.push('failed report does not hide other data or display false empty results');
  shouldFail=false;
  await page.getByRole('button',{name:'Retry attendance report'}).click();
  await page.getByText('No attendance data found for '+nextMonth,{exact:true}).waitFor();
  checks.push('section retry recovers without page navigation');
  await input.fill(firstMonth);
  await page.getByText('No attendance data found for '+firstMonth,{exact:true}).waitFor();
  assert(await employeeChart.isVisible());
  checks.push('return to previously loaded month renders correct data');
  assert.deepEqual(errors,[]);
}finally{
  release();
  writeFileSync(process.argv[2],JSON.stringify({deviceMemory:2,checks,months,errors},null,2)+'\n');
  console.log(JSON.stringify({deviceMemory:2,checks,months,errors}));
  await context.close();
  await browser.close();
}
