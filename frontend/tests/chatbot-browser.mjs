// Browser tests of the actual built application and a test-only AppShell integration.
// No production traffic, credentials or data; only intercepted HTTP fixtures.
import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';

const { chromium, webkit } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const BASE = 'http://127.0.0.1:4173';
const FIXTURE = 'http://127.0.0.1:4174';
const SIZES = [[320,568],[360,800],[390,844],[430,932],[844,390],[768,1024],[1024,768],[1024,1366],[1366,1024],[1280,720],[1366,768],[1920,1080],[2560,1440]];
const result = [];
const out = 'chatbot-results';
await mkdir(out, {recursive:true});
const dimensions = ([width,height]) => ({width,height});
const landscapeBlocked = ([w,h]) => w>h && w<=1024;
const blocked = (role,size) => landscapeBlocked(size) || (role==='admin' && size[0]<=768);
const profile = role => ({id:'10000000-0000-4000-8000-000000000001',email:'browser@example.invalid',role,forcePasswordChange:false,firstName:'Browser',lastName:'Fixture',employeeId:'EMP-1',featureAccess:{},isActive:true});
const report = (engine, role, size, scenario, status, error) => {
  const row = {engine,role,size,scenario,status,...(error?{error:String(error)}:{})};
  result.push(row); console.log(JSON.stringify(row));
};

async function setup(browser, role, size, reducedMotion='no-preference', mobile=size[0]<=1024) {
  const context = await browser.newContext({viewport:dimensions(size),hasTouch:true,isMobile:mobile,deviceScaleFactor:1,reducedMotion,serviceWorkers:'block'});
  const page = await context.newPage();
  let requestCount=0;
  let pending=null;
  let defer=false;
  const errors=[];
  page.on('pageerror', error=>errors.push(String(error)));
  await page.route('**/*', async route=>{
    const url=new URL(route.request().url());
    if (url.origin!==BASE && url.origin!==FIXTURE) return route.abort();
    if (!url.pathname.startsWith('/api/')) return route.continue();
    const path=url.pathname.slice(5);
    if (path===role+'/chatbot/query') {
      requestCount++;
      if (defer) await new Promise(resolve=>{pending=resolve;});
      return route.fulfill({json:{response:'Rotation response preserved',suggested_actions:[]}});
    }
    const data={
      me:profile(role), news:{news_headlines:[],maintenance_mode:false},
      'employee/profile':{profile:profile(role),assets:[],team:null},
      'employee/payroll':{payslips:[]},'mfa/status':{authorized:false},
      'admin/audit-logs':{data:[],idMap:{},pagination:{page:1,total:0,totalPages:0,limit:15}},
      'admin/recruitment/pending-documents-count':{count:0},
      'user/theme':{success:true},
    };
    if (path in data) return route.fulfill({json:data[path]});
    if (['employee/assessments','employee/training/videos'].includes(path)) return route.fulfill({json:[]});
    return route.fulfill({status:404,json:{error:'Not available in browser fixture'}});
  });
  return {page,context,errors,hold:()=>{defer=true;},release:()=>{defer=false;pending?.();pending=null;},requests:()=>requestCount};
}

const fab = (page,role) => page.getByRole('button',{name:role==='admin'?'Open Admin HR Assistant':'Open HR Assistant',exact:true});
const panel = (page,role) => page.locator('#'+role+'-chat-panel');
const close = (page,role) => panel(page,role).getByRole('button',{name:'Close Assistant',exact:true});
const composer = (page,role) => panel(page,role).getByRole('textbox',{name:'Chat message'});
const theme = page => page.getByRole('button',{name:'Change theme appearance'});
async function tap(locator) {
  await locator.waitFor({state:'visible',timeout:15000});
  await locator.scrollIntoViewIfNeeded();
  // Browser hit-testing, independently of Playwright's actionability checks.
  assert(await locator.evaluate(el=>{
    const r=el.getBoundingClientRect(), hit=document.elementFromPoint(r.left+r.width/2,r.top+r.height/2);
    return !!hit && (el===hit||el.contains(hit));
  }), 'Touch target is covered: '+await locator.evaluate(el=>el.getAttribute('aria-label')||el.textContent));
  await locator.tap({timeout:10000});
}
async function checkPanel(page,role) {
  await panel(page,role).waitFor({state:'visible'});
  await page.waitForFunction(role=>{
    const p=document.getElementById(role+'-chat-panel'),v=window.visualViewport;
    if (!p) return false;
    const b=p.getBoundingClientRect(), x=v?.offsetLeft||0,y=v?.offsetTop||0,w=v?.width||innerWidth,h=v?.height||innerHeight;
    return b.left>=x-2&&b.top>=y-2&&b.right<=x+w+2&&b.bottom<=y+h+2&&b.width>0&&b.height>0&&p.scrollWidth<=p.clientWidth+2;
  },role,{timeout:5000});
  assert(await close(page,role).evaluate(el=>{
    const r=el.getBoundingClientRect();return el.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));
  }), 'Close button not hit-testable');
}
async function rotate(page,role,size,open=false) {
  await page.setViewportSize(dimensions(size));
  if (blocked(role,size)) {
    await page.locator(landscapeBlocked(size)?'.orientation-warning':'.mobile-restriction-overlay').waitFor({state:'visible'});
    await page.locator('.chatbot-viewport').waitFor({state:'hidden'});
    // CSS blocks the panel synchronously; React's media-query subscriber then
    // removes it. Check immediate hit-testing and eventual DOM removal separately.
    assert(await page.evaluate(()=>!document.elementFromPoint(innerWidth/2,innerHeight/2)?.closest('.chatbot-viewport')), 'restricted chatbot intercepted touch');
    await panel(page,role).waitFor({state:'detached',timeout:5000});
    assert.equal(await panel(page,role).count(),0,'restricted panel still mounted');
  } else {
    await page.locator('.orientation-warning').waitFor({state:'hidden'});
    if (open) await checkPanel(page,role);
    else await fab(page,role).waitFor({state:'visible'});
  }
}
async function verifyClosed(page,role,point) {
  assert.equal(await panel(page,role).count(),0,'closed panel still mounted');
  if(point) assert(await page.evaluate(({x,y})=>!document.elementFromPoint(x,y)?.closest('.chatbot-panel,.chatbot-suggestions'),point),'invisible chat layer intercepted hit');
  await tap(theme(page));
  await page.getByText('APPEARANCE',{exact:true}).waitFor({state:'visible'});
  await tap(theme(page));
}
async function roundTrip(page,role,size,open=false) {
  await rotate(page,role,[size[1],size[0]],open);
  await rotate(page,role,size,open);
}
async function scenarioMatrix(engine,browser) {
  for (const role of ['employee','admin']) for (const requested of SIZES) {
    const name=requested.join('x');
    const s=await setup(browser,role,requested,(requested[0]===390?'reduce':'no-preference'));
    const {page}=s;
    try {
      await page.goto(BASE+(role==='admin'?'/admin/audit-logs':'/employee/profile'),{waitUntil:'domcontentloaded'});
      await page.locator('.chatbot-viewport').waitFor({state:'attached',timeout:30000});
      // Initially blocked sizes must preserve the original product restrictions.
      await rotate(page,role,requested);
      const size=blocked(role,requested)?(role==='admin'?[1280,720]:[390,844]):requested;
      await rotate(page,role,size);
      await roundTrip(page,role,size);
      await verifyClosed(page,role);
      await tap(fab(page,role));
      await checkPanel(page,role);
      // No delayed focus (wait beyond the old 250 ms timer).
      await page.waitForTimeout(350);
      assert(!await composer(page,role).evaluate(el=>document.activeElement===el),'unexpected keyboard focus');
      await composer(page,role).fill('Unsent rotation draft');
      await roundTrip(page,role,size,true);
      assert.equal(await composer(page,role).inputValue(),'Unsent rotation draft');
      // Repeated and rapid transitions, including landscape restriction.
      for(let i=0;i<2;i++){await page.setViewportSize(dimensions([size[1],size[0]]));await page.setViewportSize(dimensions(size));}
      await checkPanel(page,role);
      assert.equal(await composer(page,role).inputValue(),'Unsent rotation draft');
      const b=await panel(page,role).boundingBox();
      await tap(close(page,role));
      await verifyClosed(page,role,{x:b.x+b.width/2,y:b.y+b.height/2});
      for(let i=0;i<2;i++){await tap(fab(page,role));await tap(close(page,role));assert.equal(await panel(page,role).count(),0);}
      // Close immediately before rotation, then tap a real app control.
      await tap(fab(page,role));await tap(close(page,role));
      await roundTrip(page,role,size);await verifyClosed(page,role);
      if(role==='employee'&&size[0]<768){
        await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Pay',exact:true}));
        await page.waitForURL('**/employee/payroll');
        await page.goBack();await page.waitForURL('**/employee/profile');
        await fab(page,role).waitFor({state:'visible'});
        await page.goForward();await page.waitForURL('**/employee/payroll');
        await fab(page,role).waitFor({state:'visible'});
      }
      assert.deepEqual(s.errors,[]);
      report(engine,role,name,'closed/open/rapid rotation; draft; close hit-test; repeated toggle; app touch; restrictions; mobile navigation/history when applicable','passed');
    }catch(error){
      await page.screenshot({path:out+'/'+engine+'-'+role+'-'+name+'.png'}).catch(()=>{});
      report(engine,role,name,'viewport matrix','failed',error);
    }finally{s.release();await s.context.close();}
  }
}
async function keyboardAndRequest(engine,browser,role){
  const size=role==='admin'?[1280,720]:[390,844];
  const s=await setup(browser,role,size,'reduce');
  const {page}=s;
  try {
    await page.goto(BASE+(role==='admin'?'/admin/audit-logs':'/employee/profile'));
    await tap(fab(page,role));await checkPanel(page,role);
    await tap(composer(page,role));await composer(page,role).fill('Keyboard draft');
    // Desktop automation cannot open a real system keyboard. Emulate the
    // VisualViewport metrics/events it produces, retaining real DOM hit-testing.
    await page.evaluate(()=>{
      const v=window.visualViewport;
      if(!v) throw Error('VisualViewport unavailable');
      Object.defineProperty(v,'height',{configurable:true,value:280});
      v.dispatchEvent(new Event('resize'));
    });
    await page.waitForFunction(()=>document.querySelector('.chatbot-viewport')?.hasAttribute('data-keyboard'));
    await checkPanel(page,role);
    assert(await composer(page,role).evaluate(el=>document.activeElement===el),'keyboard resize unexpectedly blurred input');
    await page.evaluate(()=>{delete window.visualViewport.height;window.visualViewport.dispatchEvent(new Event('resize'));});
    await page.waitForFunction(()=>!document.querySelector('.chatbot-viewport')?.hasAttribute('data-keyboard'));
    await page.evaluate(()=>window.dispatchEvent(new Event('orientationchange')));
    await roundTrip(page,role,size,true);
    assert.equal(await composer(page,role).inputValue(),'Keyboard draft');
    assert(!await composer(page,role).evaluate(el=>document.activeElement===el),'rotation focused composer');
    s.hold();
    await tap(panel(page,role).getByRole('button',{name:'Send message',exact:true}));
    await page.waitForFunction(role=>document.querySelector('#'+role+'-chat-panel input')?.disabled,role);
    await rotate(page,role,role==='admin'?[390,844]:[844,390],true);
    s.release();
    await rotate(page,role,size,true);
    await panel(page,role).getByText('Rotation response preserved',{exact:true}).waitFor({state:'visible'});
    assert.equal(s.requests(),1,'request duplicated by rotation');
    await tap(close(page,role));await verifyClosed(page,role);
    assert.deepEqual(s.errors,[]);
    report(engine,role,size.join('x'),'simulated keyboard viewport, reduced motion, preserved single in-flight request','passed');
  } catch(error) { report(engine,role,size.join('x'),'keyboard/request','failed',error); }
  finally{s.release();await s.context.close();}
}
async function shellDrawer(engine,browser,mobile=true){
  const s=await setup(browser,'employee',[390,844],'no-preference',mobile);
  const scrollMode=engine==='chromium'?'native touch swipe':mobile?'mobile WebKit DOM scroll (native swipe unavailable)':'desktop WebKit wheel';
  const {page}=s;
  let stage='fixture initialization';
  try{
    await page.goto(FIXTURE+'/tests/chatbot-fixture.html',{waitUntil:'domcontentloaded'});
    await tap(fab(page,'employee'));
    await composer(page,'employee').fill('Drawer draft');
    await tap(close(page,'employee'));
    stage='drawer open';
    const toggle=page.getByRole('button',{name:'Toggle navigation menu'});
    await tap(toggle);
    await page.locator('[data-mobile-drawer]').waitFor({state:'visible'});
    await page.locator('.chatbot-viewport').waitFor({state:'hidden'});
    stage='rotate with drawer open';
    await rotate(page,'employee',[844,390]);
    await page.locator('[data-mobile-drawer]').waitFor({state:'detached',timeout:5000});
    await rotate(page,'employee',[390,844]);
    assert.equal(await page.locator('[data-mobile-drawer]').count(),0,'drawer retained a stale layer');
    stage='shell touch recovery';
    const action=page.locator('[data-test="shell-action"]');
    await tap(action);assert.match(await action.innerText(),/Shell taps: 1/);
    // Chromium supports native CDP touch swipes. Mobile WebKit supports
    // native touch taps, but Playwright cannot send swipes or wheel input there.
    // Verify its real DOM scroll recovery, plus native wheel in a separate
    // desktop WebKit context at the same dimensions. Do not report a swipe.
    stage='scroll recovery';
    const scroll=page.locator('#main-scroll-container');
    const box=await scroll.boundingBox();
    if(engine==='chromium'){
      const client=await s.context.newCDPSession(page);
      const x=Math.round(box.x+box.width/2), y=Math.round(box.y+Math.min(box.height-40,360));
      await client.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x,y}]});
      for(let i=1;i<=6;i++){await client.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x,y:y-i*40}]});await page.waitForTimeout(30);}
      await client.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await client.detach();
    }else if(mobile){
      await scroll.evaluate(el=>el.scrollBy({top:350,behavior:'instant'}));
    }else{
      await page.mouse.move(box.x+box.width/2,box.y+box.height/2);
      await page.mouse.wheel(0,350);
    }
    await page.waitForFunction(()=>document.getElementById('main-scroll-container').scrollTop>30);
    // Momentum scrolling can legitimately consume a tap to stop the fling.
    // Require the scroll position to settle before testing a new activation.
    await page.evaluate(async()=>{
      const el=document.getElementById('main-scroll-container');
      let last=el.scrollTop, stable=0;
      for(let i=0;i<100 && stable<6;i++){
        await new Promise(resolve=>setTimeout(resolve,50));
        const next=el.scrollTop;
        stable=Math.abs(next-last)<0.5?stable+1:0;
        last=next;
      }
      if(stable<6) throw Error('Scroll did not settle');
    });
    stage='post-scroll chatbot reopening';
    await tap(fab(page,'employee'));
    await checkPanel(page,'employee');
    assert.equal(await composer(page,'employee').inputValue(),'Drawer draft');
    await tap(close(page,'employee'));
    assert.deepEqual(s.errors,[]);
    report(engine,'employee','390x844','real AppShell test fixture: drawer, touch action, '+scrollMode+', preserved draft','passed');
  }catch(error){
    await page.screenshot({path:out+'/'+engine+(mobile?'-mobile':'-desktop')+'-drawer-failure.png'}).catch(()=>{});
    report(engine,'employee','390x844','shell drawer ('+scrollMode+'): '+stage,'failed',error);
  }
  finally{s.release();await s.context.close();}
}
for(const [engine,type] of [['chromium',chromium],['webkit',webkit]]){
  const browser=await type.launch();
  try{await scenarioMatrix(engine,browser);await keyboardAndRequest(engine,browser,'employee');await keyboardAndRequest(engine,browser,'admin');await shellDrawer(engine,browser);if(engine==='webkit')await shellDrawer(engine,browser,false);}
  finally{await browser.close();}
}
await writeFile(out+'/results.json',JSON.stringify(result,null,2));
if(result.some(row=>row.status==='failed')) process.exitCode=1;
