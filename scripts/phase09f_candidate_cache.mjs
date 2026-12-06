// Built-app navigation request counts; all API traffic stays in isolated CI.
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
import { writeFileSync } from 'node:fs';
const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const base = 'http://127.0.0.1:4174';
const browser = await chromium.launch();
const results = [];
const profile = { id:'10000000-0000-4000-8000-000000000002', email:'candidate@example.invalid', role:'candidate', forcePasswordChange:false, firstName:'Cache', lastName:'Fixture', featureAccess:{}, isActive:true };
try {
  for (const viewport of [{width:1280,height:900},{width:390,height:844}]) {
    let activeProfile = {...profile,sessionCacheScope:'a'.repeat(64),sessionRemainingSeconds:600};
    let activePhone = '9876543210';
    const context = await browser.newContext({viewport,serviceWorkers:'block',reducedMotion:'reduce',isMobile:viewport.width<768,hasTouch:viewport.width<768});
    const deviceMemory = viewport.width < 768 ? 2 : 8;
    await context.addInitScript(memory => Object.defineProperty(navigator, 'deviceMemory', { configurable:true, get:()=>memory }), deviceMemory);
    const page = await context.newPage();
    const requests=[],errors=[];
    const result={viewport,deviceMemory,requests,errors,checks:[]};
    results.push(result);
    page.on('pageerror',error=>errors.push(String(error)));
    await page.route('**/*',async route=>{
      const url=new URL(route.request().url());
      if(url.origin!==base)return route.abort();
      if(!url.pathname.startsWith('/api/'))return route.continue();
      const key=url.pathname.slice(5);
      requests.push(key);
      const fixtures={
        me:activeProfile,
        news:{news_headlines:[],maintenance_mode:false},
        'candidate/profile':{profile:{id:'ci-candidate',user_id:profile.id,phone:activePhone,address:'CI address',current_title:'Engineer',experience:'1-3 years',resume_url:[]}},
        'candidate/applications':{applications:[],total:0,stats:{shortlisted:0}},
        'candidate/jobs':{jobs:[],total:0,departments:[]},
        'mfa/status':{authorized:false},
        'user/theme':{success:true}
      };
      return key in fixtures?route.fulfill({json:fixtures[key]}):route.fulfill({status:404,json:{error:'Unavailable in isolated fixture'}});
    });
    const visibleText=pattern=>page.getByText(pattern).and(page.locator(':visible')).first();
    const count=()=>requests.filter(key=>key==='candidate/profile').length;
    const navigate=async path=>{
      await page.locator('a[href="'+path+'"]:visible').first().click();
      await page.waitForURL(url=>url.pathname===path);
    };
    try {
      await page.goto(base+'/candidate/dashboard',{waitUntil:'domcontentloaded'});
      await visibleText(/No (?:job )?applications submitted yet/).waitFor({timeout:20000});
      assert.equal(count(),1,'dashboard and layout share initial profile request');
      result.checks.push('dashboard + layout: one profile request');
      await navigate('/candidate/jobs');
      await visibleText(/No published jobs (found|match)/).waitFor({timeout:15000});
      assert.equal(count(),1,'jobs reuses profile');
      result.checks.push('jobs: reused profile');
      await navigate('/candidate/profile');
      const phone=page.locator('input[name="phone"]:visible').first();
      await phone.waitFor({timeout:15000});
      await page.waitForFunction(()=>Array.from(document.querySelectorAll('input[name="phone"]')).some(el=>el.value==='9876543210'));
      assert.equal(count(),1,'profile reuses same data');
      result.checks.push('profile: reused data');
      await navigate('/candidate/dashboard');
      await visibleText(/No (?:job )?applications submitted yet/).waitFor({timeout:15000});
      assert.equal(count(),1,'return navigation must not fetch fresh profile again');
      assert.deepEqual(errors,[]);
      result.checks.push('dashboard return: still one profile request');
      // A real same-origin second tab publishes the non-sensitive change marker.
      const other = await context.newPage();
      try {
        await other.goto(base+'/version.json');
        activeProfile = {...activeProfile,id:'10000000-0000-4000-8000-000000000003',email:'second@example.invalid',firstName:'Second',sessionCacheScope:'b'.repeat(64)};
        activePhone='9123456780';
        await other.evaluate(()=>localStorage.setItem('karyahr:session-change','ci-account-switch'));
        await page.waitForFunction(()=>document.body.innerText.includes('Second'),{},{timeout:20000});
        await navigate('/candidate/profile');
        await page.waitForFunction(()=>Array.from(document.querySelectorAll('input[name="phone"]')).some(el=>el.value==='9123456780'));
        assert.equal(await page.locator('input[name="phone"]:visible').first().inputValue(),'9123456780');
        assert.ok(count()>=2,'replacement session must fetch its own profile');
        assert.equal(await page.evaluate(()=>localStorage.getItem('REACT_QUERY_OFFLINE_CACHE')),null);
        result.checks.push('cross-tab account replacement: fresh profile, no persisted query data');
      } finally { await other.close(); }
    } catch(error) {
      result.failure=String(error);
      throw error;
    } finally { await context.close(); }
  }
} finally {
  await browser.close();
  writeFileSync(process.argv[2],JSON.stringify(results,null,2)+'\n');
  console.log(JSON.stringify(results));
}
