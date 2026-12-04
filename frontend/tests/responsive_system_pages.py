#!/usr/bin/env python3
"""Built-application checks; isolated local responses, no production data."""
import json
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

BASE = 'http://127.0.0.1:4173'
SIZES = [(320,568),(360,800),(390,844),(430,932),(844,390),(768,1024),(1024,768),(1024,1366),(1366,1024),(1280,720),(1366,768),(1920,1080),(2560,1440)]
TITLES = {'401':'Sign in required','403':'Access denied','404':'Page not found','500':'Something went wrong','503':'Service unavailable'}
OUT = Path('responsive-results/system-pages')
OUT.mkdir(parents=True, exist_ok=True)
results = []

def fixture(route, maintenance):
    url = route.request.url
    if not url.startswith(BASE+'/'):
        if url.startswith(('https://fonts.googleapis.com/','https://fonts.gstatic.com/')):
            return route.continue_()
        return route.abort()
    if not url.startswith(BASE+'/api/'):
        return route.continue_()
    path = url.split('?',1)[0].split('/api/',1)[-1]
    if not maintenance:
        return route.fulfill(status=401 if path=='me' else 404,json={'error':'Test fixture'})
    profile = {'id':'10000000-0000-4000-8000-000000000001','email':'browser@example.invalid','role':'employee','forcePasswordChange':False,'firstName':'Browser','lastName':'Fixture','employeeId':'EMP-1','featureAccess':{},'isActive':True}
    data = {'me':profile,'news':{'news_headlines':[],'maintenance_mode':True,'maintenance_message':'KaryaHR is undergoing scheduled maintenance. Please check back shortly.'},'employee/profile':{'profile':profile,'assets':[],'team':None},'mfa/status':{'authorized':False},'user/theme':{'success':True}}
    return route.fulfill(json=data[path]) if path in data else route.fulfill(status=404,json={'error':'Test fixture'})

def record(name, size, test):
    try:
        test()
        results.append({'screen':name,'size':size,'result':'passed'})
    except Exception as exc:
        results.append({'screen':name,'size':size,'result':'failed','error':str(exc)})

def geometry(page, root, action):
    expect(action).to_be_visible()
    box = root.evaluate("""el => {
      const r=el.getBoundingClientRect();
      return {width:innerWidth,height:innerHeight, x:el.scrollWidth-el.clientWidth,
        y:el.scrollHeight-el.clientHeight,left:r.left,right:r.right,top:r.top,bottom:r.bottom};
    }""")
    assert box['x']<=1 and box['y']<=1, box
    assert box['left']>=-1 and box['top']>=-1 and box['right']<=box['width']+1 and box['bottom']<=box['height']+1,box
    assert action.evaluate("""el => {
      const r=el.getBoundingClientRect(), hit=document.elementFromPoint(r.x+r.width/2,r.y+r.height/2);
      return r.width>0 && r.height>=43 && el.contains(hit);
    }"""), 'Action is clipped or covered'

def status_test(page, status, title, size):
    page.goto(BASE+'/'+status,wait_until='domcontentloaded')
    notice=page.locator(f'[data-system-status="{status}"]')
    expect(notice.get_by_role('heading',name=title,exact=True)).to_be_visible(timeout=15000)
    page.evaluate('document.fonts.ready')
    screen=page.locator('.auth-screen--system')
    action=notice.locator('.system-action')
    geometry(page,screen,action)
    expect(screen.locator('.auth-brand-panel')).to_be_visible()
    for slide in ['Smart Attendance','Payroll Engine','Workforce Hub']:
        screen.get_by_role('button',name='Go to '+slide,exact=True).click()
        expect(screen.locator('.auth-floating-heading h3')).to_have_text(slide)
        geometry(page,screen,action)
    page.screenshot(path=str(OUT/f'{status}-{size[0]}x{size[1]}.png'))
    if status in ('401','403','404'):
        action.click()
        expect(page.locator('#login-email')).to_be_visible(timeout=15000)

def offline_test(page, context, size):
    page.goto(BASE+'/login',wait_until='domcontentloaded')
    expect(page.locator('#login-email')).to_be_visible(timeout=15000)
    context.set_offline(True)
    notice=page.locator('[data-system-status="offline"]')
    expect(notice).to_be_visible(timeout=10000)
    action=notice.locator('.system-action')
    geometry(page,page.locator('.system-overlay .auth-screen--system'),action)
    action.click()
    expect(action).to_have_text('Checking connection...')
    expect(action).to_have_text('Try again',timeout=3000)
    page.screenshot(path=str(OUT/f'offline-{size[0]}x{size[1]}.png'))
    context.set_offline(False)
    expect(notice).to_have_count(0,timeout=10000)
    page.locator('#login-email').click()
    expect(page.locator('#login-email')).to_be_focused()

def maintenance_test(page,size):
    page.goto(BASE+'/employee',wait_until='domcontentloaded')
    dialog=page.get_by_role('dialog',name='Scheduled maintenance')
    expect(dialog).to_be_visible(timeout=20000)
    action=dialog.get_by_role('button',name='Check again / Refresh')
    geometry(page,page.locator('.system-maintenance-overlay'),action)
    page.screenshot(path=str(OUT/f'maintenance-{size[0]}x{size[1]}.png'))
    with page.expect_navigation(wait_until='domcontentloaded'):
        action.click()
    expect(dialog).to_be_visible(timeout=20000)

with sync_playwright() as pw:
    browser=pw.chromium.launch()
    for size in SIZES:
        context=browser.new_context(viewport=dict(width=size[0],height=size[1]),has_touch=True,color_scheme='light',reduced_motion='reduce',service_workers='block')
        page=context.new_page()
        page.route('**/*',lambda route: fixture(route,False))
        try:
            for status,title in TITLES.items():
                record(status,size,lambda:status_test(page,status,title,size))
            record('offline',size,lambda:offline_test(page,context,size))
        finally:
            context.close()
        # The established orientation gate intentionally takes priority over
        # internal employee routes on restricted landscape screens.
        if size[0]>size[1] and size[0]<=1024:
            continue
        context=browser.new_context(viewport=dict(width=size[0],height=size[1]),has_touch=True,color_scheme='light',reduced_motion='reduce',service_workers='block')
        page=context.new_page()
        page.route('**/*',lambda route:fixture(route,True))
        try:
            record('maintenance',size,lambda:maintenance_test(page,size))
        finally:
            context.close()
    browser.close()

(OUT/'results.json').write_text(json.dumps(results,indent=2))
for row in results:
    print(json.dumps(row))
if any(row['result']=='failed' for row in results):
    raise SystemExit(1)
