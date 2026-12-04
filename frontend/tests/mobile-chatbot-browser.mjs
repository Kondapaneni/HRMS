// Browser tests of the actual built application and a test-only AppShell integration.
// No production traffic, credentials or data; only intercepted HTTP fixtures.
import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';

const { chromium, webkit } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const BASE = 'http://127.0.0.1:4173';
const SIZES = [[320,568],[360,800],[390,844],[430,932],[640,900],[767,1024],[768,1024],[1024,1366],[1280,720],[1920,1080]];
const result = [];
const out = 'mobile-chatbot-results';
await mkdir(out, {recursive:true});
const dimensions = ([width,height]) => ({width,height});
const landscapeBlocked = ([w,h]) => w>h && w<=1024;
const blocked = (role,size) => landscapeBlocked(size) || (role==='admin' && size[0]<=768);
const profile = role => ({id:'10000000-0000-4000-8000-000000000001',email:'browser@example.invalid',role,forcePasswordChange:false,firstName:'Browser',lastName:'Fixture',employeeId:'EMP-1',featureAccess:{},isActive:true});
const report = (engine, role, size, scenario, status, error) => {
  const row = {engine,role,size,scenario,status,...(error?{error:String(error)}:{})};
  result.push(row); console.log(JSON.stringify(row));
};

async function setup(browser, role, size, reducedMotion='no-preference', mobile=size[0]<=1024, standalone=false, appleMobile=false) {
  const context = await browser.newContext({viewport:dimensions(size),hasTouch:true,isMobile:mobile,deviceScaleFactor:1,reducedMotion,serviceWorkers:'block'});
  if (standalone) await context.addInitScript(() => {
    // Exercise the installed-app detection path in both engines. This is
    // not an OS-installed PWA or proof of the device compositor's behavior.
    Object.defineProperty(navigator, 'standalone', { configurable: true, value: true });
  });
  if(appleMobile) await context.addInitScript(()=>Object.defineProperty(navigator,'platform',{configurable:true,value:'MacIntel'}));
  if(appleMobile) await context.addInitScript(()=>Object.defineProperty(navigator,'maxTouchPoints',{configurable:true,value:5}));
  const page = await context.newPage();
  let requestCount=0;
  let pending=null;
  let defer=false;
  const errors=[];
  page.on('pageerror', error=>errors.push(String(error)));
  await page.route('**/*', async route=>{
    const url=new URL(route.request().url());
    if (url.origin!==BASE) return route.abort();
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

const launcher=page=>page.locator('[data-mobile-chat-launcher]');
const desktop=page=>page.locator('[data-desktop-chat-launcher] button');
const panel=page=>page.locator('#employee-chat-panel');
const input=page=>panel(page).getByRole('textbox',{name:'Chat message'});
const close=page=>panel(page).getByRole('button',{name:'Close Assistant'});
async function tap(locator) {
  await locator.waitFor({state:'visible',timeout:15000});
  await locator.scrollIntoViewIfNeeded();
  assert(await locator.evaluate(el=>{
    const r=el.getBoundingClientRect(),hit=document.elementFromPoint(r.left+r.width/2,r.top+r.height/2);
    return hit===el||el.contains(hit);
  }), 'Covered touch target: '+await locator.evaluate(el=>el.getAttribute('aria-label')||el.textContent));
  await locator.tap();
}
async function checkHeader(page,mobile) {
  await (mobile?launcher(page):desktop(page)).waitFor({state:'visible'});
  await (mobile?desktop(page):launcher(page)).waitFor({state:'hidden'});
  if(mobile){
    assert(await launcher(page).evaluate(el=>{
      const r=el.getBoundingClientRect(), h=el.closest('header').getBoundingClientRect();
      return r.width===40&&r.height===40&&r.top>=h.top&&r.bottom<=h.bottom&&r.right<=innerWidth;
    }),'Header assistant not fully contained in header');
    if(page.viewportSize().width<640){
      const signout=page.getByRole('button',{name:'Sign out',exact:true});
      const a=await launcher(page).boundingBox(),b=await signout.boundingBox();
      assert(b&&Math.abs(a.height-b.height)<1&&Math.abs(a.y-b.y)<1&&a.x+a.width<=b.x,'Header assistant must match adjacent sign-out');
    }
  }
}
async function checkPanel(page,mobile) {
  await panel(page).waitFor({state:'visible'});
  await page.waitForFunction(mobile=>{
    const el=document.getElementById('employee-chat-panel'),r=el.getBoundingClientRect(),h=document.querySelector('main header').getBoundingClientRect();
    return r.top>=(mobile?h.bottom:0)&&r.left>=0&&r.right<=innerWidth+1&&r.bottom<=innerHeight+1&&r.height>0&&el.scrollWidth<=el.clientWidth+1&&getComputedStyle(el).position===(mobile?'relative':'fixed');
  },mobile);
  assert(await input(page).evaluate(el=>{
    const r=el.getBoundingClientRect(),hit=document.elementFromPoint(r.x+r.width/2,r.y+r.height/2);
    return hit===el;
  }),'Input not hit-testable');
  if(mobile) await page.locator('#main-scroll-container').waitFor({state:'hidden'});
}
async function checkZoomPolicy(page,standalone){
  const actual=await page.locator('meta[name="viewport"]').getAttribute('content');
  const native=await page.evaluate(()=>document.documentElement.hasAttribute('data-ios-pwa-native-viewport'));
  const apple=await page.evaluate(()=>/iPhone|iPad|iPod/i.test(navigator.userAgent)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1));
  assert.equal(native,standalone&&apple);
  assert(actual.includes('width=device-width')&&actual.includes('initial-scale=1.0')&&actual.includes('viewport-fit='+(native?'contain':'cover')));
  for(const rule of ['minimum-scale=1.0','maximum-scale=1.0','user-scalable=no']){
    assert.equal(actual.includes(rule),standalone,'Unexpected viewport policy: '+actual);
  }
  if(standalone){
    const probe=await page.evaluate(()=>{
      const sample=document.createElement('div');
      sample.innerHTML='<input style="font-size:12px"><textarea style="font-size:12px"></textarea><select style="font-size:12px"><option>Example</option></select><div contenteditable="true" style="font-size:12px">Editor</div>';
      document.body.append(sample);
      const sizes=[...sample.children].map(el=>parseFloat(getComputedStyle(el).fontSize));
      const touch=getComputedStyle(document.body).touchAction;
      sample.remove();
      return {sizes,touch};
    });
    assert(probe.sizes.every(size=>size>=16),'Small editable control may trigger iOS focus zoom: '+JSON.stringify(probe));
    assert(probe.touch.includes('pan-x')&&probe.touch.includes('pan-y')&&!probe.touch.includes('pinch-zoom'),'Unexpected touch-action: '+probe.touch);
  }
}
async function standaloneAuthZoom(engine,browser){
  const context=await browser.newContext({viewport:{width:390,height:844},hasTouch:true,isMobile:true,deviceScaleFactor:1,serviceWorkers:'block'});
  await context.addInitScript(()=>Object.defineProperty(navigator,'standalone',{configurable:true,value:true}));
  const page=await context.newPage();
  await page.route('**/*',async route=>{
    const url=new URL(route.request().url());
    if(url.origin!==BASE)return route.abort();
    if(url.pathname.startsWith('/api/'))return route.fulfill({status:401,json:{error:'Not authenticated'}});
    return route.continue();
  });
  try {
    for(const route of ['/','/login','/forgot-password','/reset-password?token=test-only','/candidate/login']){
      await page.goto(BASE+route,{waitUntil:'domcontentloaded'});
      await page.waitForFunction(()=>document.documentElement.hasAttribute('data-standalone-pwa'));
      await page.locator('.auth-screen').waitFor({state:'visible'});
      await checkZoomPolicy(page,true);
      const editable=page.locator('.auth-screen input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]):visible').first();
      if(await editable.count()){
        assert(await editable.evaluate(el=>parseFloat(getComputedStyle(el).fontSize)>=16),'Auth field smaller than 16px: '+route);
        await editable.tap();
        assert(await editable.evaluate(el=>document.activeElement===el),'Auth field not focusable: '+route);
      }
      await page.setViewportSize({width:844,height:390});
      await checkZoomPolicy(page,true);
      await page.setViewportSize({width:390,height:844});
      await checkZoomPolicy(page,true);
      await page.locator('.auth-screen').waitFor({state:'visible'});
    }
    report(engine,'pwa-auth','390x844 / 844x390','standalone no-zoom policy across auth pages, focus sizing and rotation','passed');
  }catch(e){report(engine,'pwa-auth','390x844','standalone auth viewport policy','failed',e);}
  finally{await context.close();}
}

async function checkStandalone(page,enabled) {
  await page.waitForFunction(enabled=>document.documentElement.hasAttribute('data-standalone-pwa')===enabled,enabled);
  const state=await page.evaluate(()=>{
    const nav=document.querySelector('[data-mobile-nav]');
    return {html:getComputedStyle(document.documentElement).position,body:getComputedStyle(document.body).position,nav:nav?getComputedStyle(nav).position:null,blocked:document.documentElement.hasAttribute('data-rotation-blocked'),inert:document.querySelector('.orientation-workspace')?.inert,oldOverlay:document.querySelector('.orientation-warning')!==null};
  });
  assert.equal(state.html,enabled?'static':'fixed');
  assert.equal(state.body,enabled?'static':'fixed');
  if(enabled && page.viewportSize().width<768 && state.nav)assert.equal(state.nav,'static');
  assert.equal(state.blocked,false);
  assert.equal(state.inert,false);
  assert.equal(state.oldOverlay,false);
  await checkZoomPolicy(page,enabled);
}
async function checkViewportBounds(page) {
  await page.waitForFunction(()=>{
    const root=document.getElementById('root'),shell=document.querySelector('[data-app-shell]'),vv=window.visualViewport;
    if(!root||!shell||!vv)return false;
    const r=root.getBoundingClientRect(),s=shell.getBoundingClientRect(),body=document.body.getBoundingClientRect();
    const h=shell.querySelector('header').getBoundingClientRect();
    const nav=shell.querySelector('[data-mobile-nav]');
    const n=nav?.getBoundingClientRect();
    const pill=nav?.querySelector('ul');
    const p=pill?.getBoundingClientRect();
    const safeTop=parseFloat(getComputedStyle(shell).paddingTop)||0;
    const safeBottom=parseFloat(getComputedStyle(shell).paddingBottom)||0;
    const native=document.documentElement.hasAttribute('data-ios-pwa-native-viewport');
    const valid=!native&&Number.isFinite(vv.height)&&vv.height>0&&Math.abs(vv.scale-1)<0.01&&Math.abs(vv.width-innerWidth)<=2;
    const heights=[innerHeight,document.documentElement.clientHeight,body.height,...(valid?[vv.height]:[])].filter(v=>Number.isFinite(v)&&v>0);
    const available=Math.floor(Math.min(...heights));
    // Bounding boxes alone are insufficient: the prior test allowed a root
    // taller than its clipping ancestor and a bottom pill outside the screen.
    const anchored=Math.abs(r.top-body.top)<=1&&Math.abs(r.top)<=1;
    const fit=Math.abs(r.height-available)<=2&&r.bottom<=Math.min(body.bottom,innerHeight)+1;
    const dockGap=native?17:12;
    const navFit=!n||n.height===0||(p&&Math.abs(n.bottom-(r.bottom-safeBottom))<=2
      && Math.abs(p.bottom-(r.bottom-safeBottom-dockGap))<=1&&p.top>=r.top
      && [...nav.querySelectorAll('a')].every(el=>{
        const x=el.getBoundingClientRect();
        const hit=(y)=>el.contains(document.elementFromPoint(x.left+x.width/2,y));
        return x.bottom<=p.bottom+1&&x.bottom<=body.bottom+1&&hit(x.top+3)&&hit(x.bottom-3);
      }));
    return anchored&&fit&&Math.abs(s.height-r.height)<=2&&h.top>=r.top+safeTop-1&&navFit;
  },null,{timeout:5000});
}
async function standaloneViewportGeometry(engine,browser){
  const s=await setup(browser,'employee',[390,844],'no-preference',true,true);
  const {page}=s;
  try {
    await page.goto(BASE+'/employee/profile',{waitUntil:'domcontentloaded'});
    await checkHeader(page,true);
    await checkViewportBounds(page);
    await page.evaluate(()=>{
      const root=document.documentElement;
      root.style.setProperty('--pwa-safe-top','47px');
      root.style.setProperty('--pwa-safe-bottom','34px');
    });
    await checkViewportBounds(page);
    await page.setViewportSize({width:844,height:390});
    await page.locator('.rotate-device-page').waitFor({state:'visible'});
    await page.setViewportSize({width:390,height:844});
    await page.locator('.rotate-device-page').waitFor({state:'detached'});
    // Native geometry can report a positive document offset, an oversized
    // height, or a stale landscape width. The root must stay anchored and the
    // complete nav pill, including the lower edge of each link, must be tappable.
    for(const sample of [
      {height:844,pageTop:48,offsetTop:48,width:390},
      {height:1000,pageTop:64,offsetTop:64,width:390},
      {height:720,pageTop:48,offsetTop:48,width:390},
      {height:390,pageTop:0,offsetTop:0,width:844},
      {height:844,pageTop:0,offsetTop:0,width:390}
    ]){
      await page.evaluate(sample=>{
        const vv=window.visualViewport;
        for(const [key,value] of Object.entries(sample)){
          Object.defineProperty(vv,key,{configurable:true,get:()=>value});
        }
        vv.dispatchEvent(new Event('resize'));
        vv.dispatchEvent(new Event('scroll'));
      },sample);
      await checkViewportBounds(page);
    }
    await page.evaluate(()=>{
      for(const key of ['height','pageTop','offsetTop','width'])delete window.visualViewport[key];
      window.visualViewport.dispatchEvent(new Event('resize'));
    });
    await checkViewportBounds(page);
    await checkHeader(page,true);
    await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Pay',exact:true}));
    await page.waitForURL('**/employee/payroll');
    await checkViewportBounds(page);
    await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Profile',exact:true}));
    await page.waitForURL('**/employee/profile');
    await tap(launcher(page));
    await checkPanel(page,true);
    assert.deepEqual(s.errors,[]);
    report(engine,'employee-pwa','390x844 / 844x390','safe-area header; clipped ancestor bounds; stale offset and oversized height; complete dock hit targets and real taps','passed');
  }catch(e){
    await page.screenshot({path:out+'/'+engine+'-pwa-geometry.png'}).catch(()=>{});
    report(engine,'employee-pwa','390x844','standalone viewport geometry','failed',e);
  }finally{await s.context.close();}
}

async function iosNativeViewport(engine,browser){
  const s=await setup(browser,'employee',[390,844],'no-preference',true,true,true);
  const {page}=s;
  try{
    await page.goto(BASE+'/employee/profile',{waitUntil:'domcontentloaded'});
    await checkHeader(page,true);
    await checkStandalone(page,true);
    await checkViewportBounds(page);
    assert(await page.evaluate(()=>document.documentElement.hasAttribute('data-ios-pwa-native-viewport')));
    for(let i=0;i<3;i++){
      await page.setViewportSize({width:844,height:390});
      await page.locator('.rotate-device-page').waitFor({state:'visible'});
      await page.setViewportSize({width:390,height:844});
      await page.locator('.rotate-device-page').waitFor({state:'detached'});
      await page.evaluate(()=>{
        // Mimic a stale native visualViewport even when its width matches.
        const vv=window.visualViewport;
        Object.defineProperty(vv,'height',{configurable:true,get:()=>650});
        Object.defineProperty(vv,'pageTop',{configurable:true,get:()=>60});
        Object.defineProperty(vv,'offsetTop',{configurable:true,get:()=>60});
        document.documentElement.style.setProperty('--pwa-safe-top','59px');
        document.documentElement.style.setProperty('--pwa-safe-bottom','34px');
        vv.dispatchEvent(new Event('resize'));
        window.dispatchEvent(new Event('orientationchange'));
      });
      await checkViewportBounds(page);
      assert(await page.evaluate(()=>{
        const root=document.documentElement,shell=document.querySelector('[data-app-shell]');
        const css=getComputedStyle(shell);
        return !root.style.getPropertyValue('--pwa-visible-height')&&
          css.paddingTop==='0px'&&css.paddingBottom==='0px'&&
          document.getElementById('root').getBoundingClientRect().height===document.body.clientHeight;
      }),'iOS must not double-count native safe areas or use stale visual height');
      await page.evaluate(()=>{
        for(const key of ['height','pageTop','offsetTop'])delete window.visualViewport[key];
        window.visualViewport.dispatchEvent(new Event('resize'));
      });
      await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Pay',exact:true}));
      await page.waitForURL('**/employee/payroll');
      await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Profile',exact:true}));
      await page.waitForURL('**/employee/profile');
    }
    await checkHeader(page,true);
    await checkViewportBounds(page);
    await tap(launcher(page));
    await checkPanel(page,true);
    assert.deepEqual(s.errors,[]);
    report(engine,'ios-native-pwa','390x844 / 844x390','native contain policy; repeated rotation; stale visual height and safe-area values ignored; complete dock and header taps','passed');
  }catch(e){
    await page.screenshot({path:out+'/'+engine+'-ios-native-pwa.png'}).catch(()=>{});
    report(engine,'ios-native-pwa','390x844','native safe-area viewport policy','failed',e);
  }finally{await s.context.close();}
}

async function standaloneLifecycle(engine,browser,size) {
  const s=await setup(browser,'employee',size,'no-preference',true,true);
  const {page}=s;
  const warning=page.locator('.rotate-device-page');
  const mobile=size[0]<768;
  try {
    await page.goto(BASE+'/employee/profile',{waitUntil:'domcontentloaded'});
    await checkHeader(page,mobile);
    await checkStandalone(page,true);
    const url=page.url();
    const open=mobile?launcher(page):desktop(page);
    await tap(open);await checkPanel(page,mobile);
    await input(page).fill('PWA draft');
    const rotateTo=size[1]<=1024?[size[1],size[0]]:[1024,768];
    for(let n=0;n<3;n++){
      await page.setViewportSize(dimensions(rotateTo));
      await warning.waitFor({state:'visible'});
      await page.locator('.orientation-workspace[hidden][inert]').waitFor({state:'attached'});
      await panel(page).waitFor({state:'detached'});
      assert(await warning.evaluate(el=>el.contains(document.elementFromPoint(innerWidth/2,innerHeight/2))));
      await page.setViewportSize(dimensions(size));
      await warning.waitFor({state:'detached'});
      await checkStandalone(page,true);
      await checkViewportBounds(page);
      await page.evaluate(()=>{
        window.dispatchEvent(new Event('pageshow'));
        document.dispatchEvent(new Event('visibilitychange'));
        window.visualViewport?.dispatchEvent(new Event('resize'));
        window.dispatchEvent(new Event('orientationchange'));
      });
      await checkHeader(page,mobile);
      assert.equal(page.url(),url);
      await tap(open);await checkPanel(page,mobile);
      assert.equal(await input(page).inputValue(),'PWA draft');
    }
    await tap(close(page));
    await panel(page).waitFor({state:'detached'});
    if(mobile){
      await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Pay',exact:true}));
      await page.waitForURL('**/employee/payroll');
      await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Profile',exact:true}));
      await page.waitForURL('**/employee/profile');
    }
    await tap(page.getByRole('button',{name:'Change theme appearance'}));
    await page.getByText('APPEARANCE',{exact:true}).waitFor({state:'visible'});
    await tap(page.getByRole('button',{name:'Change theme appearance'}));
    if(size[0]<640){
      await tap(page.getByRole('button',{name:'Sign out',exact:true}));
      const dialog=page.getByRole('dialog').filter({hasText:'Sign out of your account?'});
      await dialog.waitFor({state:'visible'});
      await page.setViewportSize(dimensions(rotateTo));
      await warning.waitFor({state:'visible'});
      await dialog.waitFor({state:'hidden'});
      await page.setViewportSize(dimensions(size));
      await warning.waitFor({state:'detached'});
      await dialog.waitFor({state:'visible'});
      await tap(dialog.getByRole('button',{name:'Cancel',exact:true}));
      await dialog.waitFor({state:'detached'});
    }
    await checkStandalone(page,true);
    await checkHeader(page,mobile);
    await tap(open);await checkPanel(page,mobile);
    assert.equal(await input(page).inputValue(),'PWA draft');
    assert.deepEqual(s.errors,[]);
    report(engine,'employee-pwa',size.join('x'),'emulated standalone root and navigation; repeated rotation; lifecycle signals; hit testing; chatbot draft; navigation and dialog recovery','passed');
  }catch(e){
    await page.screenshot({path:out+'/'+engine+'-standalone-'+size.join('x')+'.png'}).catch(()=>{});
    report(engine,'employee-pwa',size.join('x'),'standalone rotation recovery','failed',e);
  }finally{await s.context.close();}
}

async function rotationPage(engine,browser){
  const s=await setup(browser,'employee',[844,390]);
  const {page}=s;
  const warning=page.locator('.rotate-device-page');
  const dialog=page.getByRole('dialog').filter({hasText:'Sign out of your account?'});
  const assertWarning=async()=>{
    await warning.waitFor({state:'visible'});
    assert(await warning.evaluate(el=>{
      const b=el.getBoundingClientRect();
      return getComputedStyle(el).position==='static'&&el.contains(document.elementFromPoint(b.x+b.width/2,b.y+b.height/2));
    }),'Rotation page not exclusive');
    assert.equal(await page.locator('.orientation-warning').count(),0);
  };
  try {
    await page.goto(BASE+'/employee/profile',{waitUntil:'domcontentloaded'});
    await assertWarning();
    const originalURL=page.url();
    // Repeated transitions, including the exact width boundary.
    for(const size of [[1024,768],[1025,768],[390,844],[844,390],[390,844]]){
      await page.setViewportSize(dimensions(size));
      if(landscapeBlocked(size))await assertWarning();
      else{
        await warning.waitFor({state:'hidden'});
        await checkHeader(page,size[0]<768);
      }
      assert.equal(page.url(),originalURL);
    }
    await tap(page.getByRole('button',{name:'Sign out',exact:true}));
    await dialog.waitFor({state:'visible'});
    await page.setViewportSize({width:844,height:390});
    await assertWarning();
    await dialog.waitFor({state:'hidden'});
    await page.setViewportSize({width:390,height:844});
    await warning.waitFor({state:'hidden'});
    await dialog.waitFor({state:'visible'});
    await tap(dialog.getByRole('button',{name:'Cancel',exact:true}));
    await dialog.waitFor({state:'detached'});
    await tap(page.getByRole('button',{name:'Change theme appearance'}));
    await page.getByText('APPEARANCE',{exact:true}).waitFor({state:'visible'});
    await tap(page.getByRole('button',{name:'Change theme appearance'}));
    await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Pay',exact:true}));
    await page.waitForURL('**/employee/payroll');
    await page.goBack();
    await page.waitForURL('**/employee/profile');
    await checkHeader(page,true);
    assert.deepEqual(s.errors,[]);
    report(engine,'employee','844x390 / 1024x768 / 1025x768 / 390x844','initial landscape; exact boundary; repeated rotation; actual logout portal; theme and navigation touch; history preserved','passed');
  }catch(e){
    await page.screenshot({path:out+'/'+engine+'-rotate-page.png'}).catch(()=>{});
    report(engine,'employee','rotation page','exclusive page and portal recovery','failed',e);
  }finally{await s.context.close();}
}
async function adminRestriction(engine,browser){
  const s=await setup(browser,'admin',[390,844]);
  const {page}=s;
  try{
    await page.goto(BASE+'/admin/audit-logs',{waitUntil:'domcontentloaded'});
    await page.locator('.mobile-restriction-overlay').waitFor({state:'visible'});
    await page.setViewportSize({width:844,height:390});
    await page.locator('.rotate-device-page').waitFor({state:'visible'});
    await page.locator('.mobile-restriction-overlay').waitFor({state:'hidden'});
    await page.setViewportSize({width:390,height:844});
    await page.locator('.rotate-device-page').waitFor({state:'hidden'});
    await page.locator('.mobile-restriction-overlay').waitFor({state:'visible'});
    await page.setViewportSize({width:1280,height:720});
    await page.locator('.mobile-restriction-overlay').waitFor({state:'hidden'});
    await tap(page.getByRole('button',{name:'Change theme appearance'}));
    await page.getByText('APPEARANCE',{exact:true}).waitFor({state:'visible'});
    assert.deepEqual(s.errors,[]);
    report(engine,'admin','390x844 / 844x390 / 1280x720','admin restriction retained and desktop touch recovered','passed');
  }catch(e){report(engine,'admin','rotation page','admin restriction','failed',e);}
  finally{await s.context.close();}
}

for(const [engine,browserType] of [['chromium',chromium],['webkit',webkit]]){
  const browser=await browserType.launch();
  try{
    for(const size of SIZES){
      const mobile=size[0]<768,s=await setup(browser,'employee',size,size[0]===390?'reduce':'no-preference');
      const {page}=s;
      try{
        await page.goto(BASE+'/employee/profile',{waitUntil:'domcontentloaded'});
        await checkHeader(page,mobile);
        await checkStandalone(page,false);
        await tap(mobile?launcher(page):desktop(page));
        await checkPanel(page,mobile);
        await page.waitForTimeout(300);
        assert(!await input(page).evaluate(el=>document.activeElement===el),'Unexpected autofocus');
        await input(page).fill('Draft preserved');
        if(mobile){
          await page.setViewportSize({width:size[1],height:size[0]});
          await page.locator('.rotate-device-page').waitFor({state:'visible'});
          await page.locator('.orientation-workspace main header').waitFor({state:'hidden'});
          assert(await page.locator('.rotate-device-page').evaluate(el=>{
            const r=el.getBoundingClientRect(),hit=document.elementFromPoint(innerWidth/2,innerHeight/2);
            return getComputedStyle(el).position==='static'&&r.width>=innerWidth-1&&r.height>=innerHeight-1&&el.contains(hit);
          }),'Rotation page must occupy the viewport without an overlay');
          // Existing body-portalled dialogs must be excluded during the page switch.
          await page.evaluate(()=>{
            const portal=document.createElement('div');portal.id='test-body-portal';
            portal.style.cssText='position:fixed;inset:0;z-index:999999;background:red';
            document.body.append(portal);
          });
          await page.locator('#test-body-portal').waitFor({state:'hidden'});
          await page.locator('#test-body-portal').evaluate(el=>el.remove());
          await panel(page).waitFor({state:'detached'});
          await page.setViewportSize(dimensions(size));
          await page.locator('.rotate-device-page').waitFor({state:'hidden'});
          await page.locator('.orientation-workspace main header').waitFor({state:'visible'});
          assert.equal(await page.locator('.orientation-warning').count(),0,'Legacy overlay must not exist');
          await checkHeader(page,true);
          await tap(launcher(page));await checkPanel(page,true);
          assert.equal(await input(page).inputValue(),'Draft preserved');
          await tap(launcher(page));
        }else{
          await tap(close(page));
        }
        await panel(page).waitFor({state:'detached'});
        await page.locator('#main-scroll-container').waitFor({state:'visible'});
        await checkHeader(page,mobile);
        if(mobile){
          await tap(page.locator('[data-mobile-nav]').getByRole('link',{name:'Pay',exact:true}));
          await page.waitForURL('**/employee/payroll');
          await checkHeader(page,true);
          await tap(launcher(page));await checkPanel(page,true);
          assert.equal(await input(page).inputValue(),'Draft preserved');
          s.hold();
          await tap(panel(page).getByRole('button',{name:'Send message',exact:true}));
          await page.waitForFunction(()=>document.querySelector('#employee-chat-panel input')?.disabled);
          await tap(launcher(page));
          s.release();
          await tap(launcher(page));await checkPanel(page,true);
          await panel(page).getByText('Rotation response preserved',{exact:true}).waitFor({state:'visible'});
          assert.equal(s.requests(),1);
          await tap(close(page));
        }
        assert.deepEqual(s.errors,[]);
        report(engine,'employee',size.join('x'),mobile?'header placement; in-flow chat; rotation; draft; navigation; request preservation':'desktop launcher and panel preserved','passed');
      }catch(e){
        await page.screenshot({path:out+'/'+engine+'-'+size.join('x')+'.png'}).catch(()=>{});
        report(engine,'employee',size.join('x'),'header and panel','failed',e);
      }finally{s.release();await s.context.close();}
    }
    await rotationPage(engine,browser);
    await adminRestriction(engine,browser);
    await standaloneAuthZoom(engine,browser);
    await standaloneViewportGeometry(engine,browser);
    await iosNativeViewport(engine,browser);
    for(const size of [[320,568],[360,800],[390,844],[430,932],[768,1024],[1024,1366]]) await standaloneLifecycle(engine,browser,size);
  }finally{await browser.close();}
}
await writeFile(out+'/results.json',JSON.stringify(result,null,2));
if(result.some(x=>x.status==='failed'))process.exitCode=1;
