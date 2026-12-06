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
    const avatarPath = id => '/api/media/avatars/candidate/'+id+'/'+ 'c'.repeat(48);
    const avatarBytes = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGO0aTrBwMDAxMDAwMDAAAAR5gGKpnyMsQAAAABJRU5ErkJggg==','base64');
    let activeProfile = {...profile,avatar:avatarPath(profile.id),sessionCacheScope:'a'.repeat(64),sessionRemainingSeconds:600};
    let activePhone = '9876543210';
    let profileGate;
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
      if (url.pathname===activeProfile.avatar) return route.fulfill({contentType:'image/png',headers:{'Cache-Control':'private, no-store'},body:avatarBytes});
      if (key==='candidate/profile' && profileGate) await profileGate;
      const fixtures={
        me:activeProfile,
        news:{news_headlines:[],maintenance_mode:false},
        'candidate/profile':{profile:{id:'ci-candidate',user_id:profile.id,phone:activePhone,address:'CI address',current_title:'Engineer',experience:'1-3 years',resume_url:[],avatar_url:activeProfile.avatar}},
        'candidate/applications':{applications:[],total:0,stats:{shortlisted:0}},
        'candidate/jobs':{jobs:[],total:0,departments:[]},
        'mfa/status':{authorized:false},
        'user/theme':{success:true}
      };
      return key in fixtures?route.fulfill({json:fixtures[key]}):route.fulfill({status:404,json:{error:'Unavailable in isolated fixture'}});
    });
    const visibleText=pattern=>page.getByText(pattern).and(page.locator(':visible')).first();
    const count=()=>requests.filter(key=>key==='candidate/profile').length;
    const avatarCount=()=>requests.filter(key=>key.startsWith('media/avatars/')).length;
    const waitForAvatar=()=>page.waitForFunction(()=>Array.from(document.querySelectorAll('img[alt="Candidate Profile"]')).some(img=>img.complete&&img.naturalWidth>0),{},{timeout:15000});
    const waitForImageDisk=scope=>page.waitForFunction(async expected=>new Promise(resolve=>{
      const request=indexedDB.open('karyahr-private-images-v1',1);
      request.onupgradeneeded=()=>request.transaction.abort();
      request.onerror=()=>resolve(false);
      request.onsuccess=()=>{
        const db=request.result;
        const tx=db.transaction('images','readonly');
        const read=tx.objectStore('images').getAll();
        read.onsuccess=()=>resolve(read.result.length===1&&read.result[0].scope===expected&&read.result[0].blob.size>0);
        read.onerror=()=>resolve(false);
        tx.oncomplete=()=>db.close();
      };
    }),scope,{timeout:15000});
    const navigate=async path=>{
      await page.locator('a[href="'+path+'"]:visible').first().click();
      await page.waitForURL(url=>url.pathname===path);
    };
    try {
      await page.goto(base+'/candidate/dashboard',{waitUntil:'domcontentloaded'});
      await visibleText(/No (?:job )?applications submitted yet/).waitFor({timeout:20000});
      assert.ok(count()>=1,'initial profile fetched');
      result.checks.push('dashboard + layout: profile loaded');
      await navigate('/candidate/jobs');
      await visibleText(/No published jobs (found|match)/).waitFor({timeout:15000});
      result.checks.push('jobs: loaded with shared profile');
      await navigate('/candidate/profile');
      const phone=page.locator('input[name="phone"]:visible').first();
      await phone.waitFor({timeout:15000});
      await page.waitForFunction(()=>Array.from(document.querySelectorAll('input[name="phone"]')).some(el=>el.value==='9876543210'));
      await waitForAvatar();
      assert.equal(avatarCount(),1,'first avatar read is shared');
      await waitForImageDisk('a'.repeat(64));
      result.checks.push('profile: shared data and authenticated avatar cached');
      await navigate('/candidate/dashboard');
      await visibleText(/No (?:job )?applications submitted yet/).waitFor({timeout:15000});
      assert.deepEqual(errors,[]);
      result.checks.push('dashboard return: rendered successfully');
      await page.waitForFunction(()=>localStorage.getItem('karyahr:react-query-cache')?.includes('9876543210'),{},{timeout:15000});
      const isProfileRequest = request => new URL(request.url()).pathname === '/api/candidate/profile' && request.method() === 'GET';
      // Finish the pre-reload mount refresh, so the blocked request below
      // belongs to the newly loaded document rather than the previous route.
      await Promise.all([
        page.waitForResponse(response=>isProfileRequest(response.request()) && response.ok(),{timeout:15000}),
        navigate('/candidate/profile'),
      ]);
      await page.waitForFunction(()=>Array.from(document.querySelectorAll('input[name="phone"]')).some(el=>el.value==='9876543210'));
      await waitForAvatar();
      assert.equal(avatarCount(),1,'returning to profile does not download avatar again');
      let releaseProfile;
      activePhone='9876543211';
      profileGate=new Promise(resolve=>{releaseProfile=resolve;});
      try {
        // Restoration can render before the observer's network request starts.
        // Wait for the actual request, keeping its response blocked, then
        // verify that the saved value is displayed without the new response.
        await Promise.all([
          page.waitForRequest(isProfileRequest,{timeout:20000}),
          page.reload({waitUntil:'domcontentloaded'}),
        ]);
        await page.waitForFunction(()=>Array.from(document.querySelectorAll('input[name="phone"]')).some(el=>el.value==='9876543210'),{},{timeout:20000});
        assert.equal(await page.locator('input[name="phone"]:visible').first().inputValue(),'9876543210');
        await waitForAvatar();
        assert.equal(avatarCount(),1,'verified reload restores avatar bytes from IndexedDB');
        result.checks.push('reload restores persistent profile and avatar while API refresh is blocked');
      } finally { releaseProfile(); profileGate=undefined; }
      await page.waitForFunction(()=>Array.from(document.querySelectorAll('input[name="phone"]')).some(el=>el.value==='9876543211'),{},{timeout:15000});
      result.checks.push('background refresh replaces restored data with updated profile');
      // A real same-origin second tab publishes the non-sensitive change marker.
      const other = await context.newPage();
      try {
        await other.goto(base+'/version.json');
        activeProfile = {...activeProfile,id:'10000000-0000-4000-8000-000000000003',email:'second@example.invalid',firstName:'Second',sessionCacheScope:'b'.repeat(64)};
        activeProfile.avatar=avatarPath(activeProfile.id);
        activePhone='9123456780';
        await other.evaluate(()=>localStorage.setItem('karyahr:session-change','ci-account-switch'));
        await page.waitForFunction(()=>document.body.innerText.includes('Second'),{},{timeout:20000});
        await navigate('/candidate/profile');
        await page.waitForFunction(()=>Array.from(document.querySelectorAll('input[name="phone"]')).some(el=>el.value==='9123456780'));
        assert.equal(await page.locator('input[name="phone"]:visible').first().inputValue(),'9123456780');
        assert.ok(count()>=2,'replacement session must fetch its own profile');
        assert.equal(await page.evaluate(()=>localStorage.getItem('REACT_QUERY_OFFLINE_CACHE')),null);
        await page.waitForFunction(()=>{const saved=JSON.parse(localStorage.getItem('karyahr:react-query-cache')||'null');return saved?.buster==='b'.repeat(64)&&JSON.stringify(saved).includes('9123456780')&&!JSON.stringify(saved).includes('9876543210')&&!JSON.stringify(saved).includes('9876543211');},{},{timeout:15000});
        await waitForAvatar();
        assert.equal(avatarCount(),2,'replacement account downloads its own avatar');
        await waitForImageDisk('b'.repeat(64));
        result.checks.push('cross-tab account replacement: only the verified new session query and image snapshots remain');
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
