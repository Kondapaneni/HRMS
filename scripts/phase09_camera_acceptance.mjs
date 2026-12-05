// Exercise the built attendance camera with fake Chromium media; never use production.
import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
import { writeFileSync } from 'node:fs';

const { chromium } = await import(pathToFileURL(process.env.PLAYWRIGHT_MODULE).href);
const base = 'http://127.0.0.1:4174';
const browser = await chromium.launch({args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream']});
const results = [];
const errors = [];
const profile = {id:'10000000-0000-4000-8000-000000000001',email:'camera@example.invalid',role:'employee',forcePasswordChange:false,firstName:'Camera',lastName:'CI',employeeId:'CI-1',featureAccess:{},isActive:true};
let context;
try {
  context = await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true,permissions:['camera'],serviceWorkers:'block'});
  await context.addInitScript(() => {
    const devices = navigator.mediaDevices;
    const acquire = devices.getUserMedia.bind(devices);
    window.__cameraTest = {allow:false,streams:[]};
    devices.getUserMedia = async options => {
      if (!window.__cameraTest.allow) throw new DOMException('Denied by isolated fixture','NotAllowedError');
      const stream = await acquire({...options,video:true});
      window.__cameraTest.streams.push(stream);
      return stream;
    };
  });
  const page = await context.newPage();
  page.on('pageerror',e=>errors.push(String(e)));
  await page.route('**/*',async route=>{
    const url=new URL(route.request().url());
    if (url.origin!==base) return route.abort();
    if (!url.pathname.startsWith('/api/')) return route.continue();
    if(url.pathname==='/api/me')return route.fulfill({json:profile});
    if(url.pathname==='/api/news')return route.fulfill({json:{news_headlines:[],maintenance_mode:false}});
    if(url.pathname==='/api/employee/profile')return route.fulfill({json:{profile,assets:[],team:null}});
    return route.fulfill({status:404,json:{error:'Not available in isolated camera fixture'}});
  });
  await page.goto(base+'/employee');
  await page.getByRole('link', { name: 'Attendance', exact: true }).filter({ visible: true }).first().waitFor({timeout:30000});
  // Simulate an in-session React Router navigation entry, never a persisted fixture.
  await page.evaluate(() => {
    history.pushState({usr:{action:'check-in',latitude:16.5,longitude:80.6,address:'CI-only fixture'},key:'camera-ci',idx:(history.state?.idx ?? 0)+1},'', '/employee/attendance/camera');
    window.dispatchEvent(new PopStateEvent('popstate', {state:history.state}));
  });
  assert.equal(await page.evaluate(()=>Object.hasOwn(history.state.usr,'latitude')),false);
  await page.getByRole('heading',{name:'Camera Error'}).waitFor({timeout:30000});
  results.push('permission denial rendered');
  await page.evaluate(()=>{window.__cameraTest.allow=true;});
  await page.getByRole('button',{name:'Try Again',exact:true}).click();
  await page.waitForFunction(()=>document.querySelector('video')?.videoWidth>0);
  const capture=page.getByRole('button',{name:'Capture photo'});
  await capture.click({timeout:15000});
  await page.getByAltText('Captured',{exact:true}).waitFor();
  assert(await page.evaluate(()=>window.__cameraTest.streams.length>0&&window.__cameraTest.streams.every(s=>s.getTracks().every(t=>t.readyState==='ended'))));
  results.push('retry and capture; all tracks released');
  await page.getByRole('button',{name:'Retake',exact:true}).click();
  await page.waitForFunction(()=>document.querySelector('video')?.videoWidth>0);
  await capture.click({timeout:15000});
  await page.getByAltText('Captured',{exact:true}).waitFor();
  results.push('retake and second capture');
  await page.getByRole('button',{name:'Retake',exact:true}).click();
  await page.waitForFunction(()=>document.querySelector('video')?.videoWidth>0);
  await page.getByRole('button',{name:'Cancel attendance photo'}).click();
  await page.waitForURL(url=>url.pathname==='/employee');
  await page.waitForFunction(()=>window.__cameraTest.streams.every(s=>s.getTracks().every(t=>t.readyState==='ended')));
  results.push('navigation releases camera tracks');
  assert.deepEqual(errors,[]);
} finally {
  if(context)await context.close();
  await browser.close();
  const result={phase09CameraCases:results,errors};
  writeFileSync(process.argv[2],JSON.stringify(result,null,2)+'\n');
  console.log(JSON.stringify(result));
}
