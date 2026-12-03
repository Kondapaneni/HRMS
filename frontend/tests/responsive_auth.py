#!/usr/bin/env python3
"""Browser regression of the built frontend, using isolated HTTP fixtures only.
No real credentials, production requests, email delivery or database writes.
"""
import json
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

DEVICES = [(320,568),(360,800),(390,844),(430,932),(844,390),(768,1024),(1024,768),(1024,1366),(1366,1024),(1280,720),(1366,768),(1920,1080),(2560,1440)]
SLIDES = ['Workforce Hub','Smart Attendance','Payroll Engine']
BASE = 'http://127.0.0.1:4173'
OUT = Path('responsive-results')
OUT.mkdir(exist_ok=True)
results = []

def route_api(route):
    request = route.request
    path = request.url.split('?',1)[0].split('/api/',1)[-1]
    if path == 'me':
        route.fulfill(status=401,json={'error':'Unauthenticated'})
    elif path == 'auth/otp/send':
        route.fulfill(status=200,json={'message':'Verification code sent.'})
    elif path == 'auth/otp/verify':
        route.fulfill(status=200,json={'mfaRequired':True,'mfaToken':'test-challenge','email':'test@example.invalid'})
    elif path == 'auth/mfa/verify':
        route.fulfill(status=400,json={'error':'Invalid verification code.'})
    elif path == 'login':
        route.fulfill(status=401,json={'error':'Incorrect credentials.'})
    else:
        route.fulfill(status=404,json={'error':'Unexpected test endpoint'})

def new_page(browser, w, h, motion='reduce'):
    page = browser.new_page(viewport={'width':w,'height':h}, reduced_motion=motion, color_scheme='light')
    # Only local requests and static font assets are allowed.
    page.route('**/*', lambda route: route_api(route) if route.request.url.startswith(BASE+'/api/') else route.continue_() if route.request.url.startswith(BASE+'/') or route.request.url.startswith(('https://fonts.googleapis.com/','https://fonts.gstatic.com/')) else route.abort())
    return page

def open_login(page):
    page.goto(BASE+'/login',wait_until='domcontentloaded')
    page.locator('#login-email').wait_for(timeout=20000)
    page.evaluate('document.fonts.ready')
    page.locator('.auth-brand-label img').evaluate('(img)=>img.decode()')

def geometry(page):
    return page.evaluate("""() => {
      const e=document.querySelector('.auth-screen');
      const b=s=>document.querySelector(s).getBoundingClientRect();
      const f=b('.auth-form-region'),p=b('.auth-brand-panel'),a=b('.auth-character'),c=b('.auth-floating-card'),d=b('.auth-carousel-pagination');
      return {width:innerWidth,height:innerHeight,x:e.scrollWidth-e.clientWidth,y:e.scrollHeight-e.clientHeight,
        formVisible:f.left>=-1&&f.top>=-1&&f.right<=innerWidth+1&&f.bottom<=innerHeight+1,
        separated:f.right<=p.left+1||p.right<=f.left+1||f.bottom<=p.top+1||p.bottom<=f.top+1,
        overlap:c.right>a.left&&c.left<a.right&&c.bottom>a.top&&c.top<a.bottom,
        cardInside:c.left>=p.left-1&&c.right<=p.right+1&&c.top>=p.top-1&&c.bottom<=p.bottom+1,
        smaller:c.width<a.width, centered:Math.abs((d.left+d.right-p.left-p.right)/2)<2,
        panel:[p.width,p.height], form:[f.width,f.height]};
    }""")

with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True)
    for w,h in DEVICES:
        page=new_page(browser,w,h)
        errors=[]
        page.on('pageerror',lambda error:errors.append(str(error)))
        try:
            open_login(page)
            sizes=[]
            for n,name in enumerate(SLIDES,1):
                page.get_by_role('button',name='Go to '+name,exact=True).click()
                expect(page.locator('.auth-floating-heading h3')).to_have_text(name)
                m=geometry(page)
                assert m['width']==w and m['height']==h and m['x']<=1 and m['y']<=1 and all(m[k] for k in ('formVisible','separated','overlap','cardInside','smaller','centered')),m
                sizes.append(m['panel'])
                page.screenshot(path=str(OUT/f'{w}x{h}-slide-{n}.png'))
            assert all(all(abs(a-b)<1 for a,b in zip(sizes[0],size)) for size in sizes[1:]),sizes
            password=page.locator('#login-password')
            expect(password).to_have_attribute('type','password')
            page.get_by_role('button',name='Show password').click()
            expect(password).to_have_attribute('type','text')
            page.get_by_role('button',name='Hide password').click()
            expect(password).to_have_attribute('type','password')
            page.locator('#login-email').fill('invalid-email')
            assert not page.locator('#login-email').evaluate('(el)=>el.validity.valid')
            page.locator('#login-email').fill('test@example.invalid')
            password.fill('invalid-test-password')
            page.get_by_role('button',name='Sign in',exact=True).click()
            expect(page.get_by_role('alert')).to_contain_text('Incorrect credentials.')
            page.get_by_role('button',name='Sign in with email OTP instead').click()
            expect(page.locator('#otp-email')).to_be_visible()
            page.get_by_role('button',name='Send verification code').click()
            expect(page.get_by_role('status')).to_contain_text('Verification code sent.')
            digits=page.locator('input[aria-label^="Verification code digit"]')
            expect(digits).to_have_count(6)
            digits.nth(1).focus()
            digits.nth(1).press('Backspace')
            expect(digits.nth(0)).to_be_focused()
            for i in range(6): digits.nth(i).fill(str(i+1))
            page.get_by_role('button',name='Verify & Sign In').click()
            expect(page.locator('input[aria-label^="Security code digit"]')).to_have_count(6)
            page.get_by_role('button',name='Lost access to Authenticator? Use a backup code').click()
            expect(page.get_by_placeholder('e.g. 4B8A-9F2C')).to_be_visible()
            page.get_by_placeholder('e.g. 4B8A-9F2C').fill('TEST-0000')
            page.get_by_role('button',name='Verify & Sign In').click()
            expect(page.get_by_role('alert')).to_contain_text('Invalid verification code.')
            open_login(page)
            page.set_viewport_size({'width':w,'height':max(220,min(h,320))})
            page.locator('#login-password').focus()
            page.locator('#login-password').scroll_into_view_if_needed()
            box=page.locator('#login-password').bounding_box()
            assert box and box['y']>=-1 and box['y']+box['height']<=page.viewport_size['height']+1,box
            page.set_viewport_size({'width':w,'height':h})
            assert not errors,errors
            results.append({'viewport':f'{w}x{h}','result':'passed','scope':'three slides, geometry, password toggle, validation, fixture OTP/MFA/backup/error, short viewport, page errors'})
        except Exception as e:
            page.screenshot(path=str(OUT/f'{w}x{h}-failure.png'))
            results.append({'viewport':f'{w}x{h}','result':'failed','error':str(e),'pageErrors':errors})
        finally:
            page.close()

    # Autoplay in normal motion, pause while hovered/focused, reduced-motion manual navigation.
    page=new_page(browser,1280,720,'no-preference')
    try:
        open_login(page)
        expect(page.locator('.auth-floating-heading h3')).to_have_text('Smart Attendance',timeout=7500)
        page.locator('.auth-brand-panel').hover()
        current=page.locator('.auth-floating-heading h3').inner_text()
        page.wait_for_timeout(5300)
        expect(page.locator('.auth-floating-heading h3')).to_have_text(current)
        page.get_by_role('button',name='Go to Payroll Engine').focus()
        page.get_by_role('button',name='Go to Payroll Engine').press('Enter')
        page.mouse.move(0,0)
        page.wait_for_timeout(5300)
        expect(page.locator('.auth-floating-heading h3')).to_have_text('Payroll Engine')
        results.append({'viewport':'autoplay/hover/focus','result':'passed'})
    except Exception as e:
        results.append({'viewport':'autoplay/hover/focus','result':'failed','error':str(e)})
    finally:
        page.close()
    page=new_page(browser,390,844)
    try:
        open_login(page)
        page.wait_for_timeout(5300)
        expect(page.locator('.auth-floating-heading h3')).to_have_text('Workforce Hub')
        page.get_by_role('button',name='Go to Smart Attendance').click()
        expect(page.locator('.auth-floating-heading h3')).to_have_text('Smart Attendance')
        # Rotation without leaving route.
        page.set_viewport_size({'width':844,'height':390})
        expect(page.locator('.auth-screen')).to_be_visible()
        assert page.locator('.orientation-warning').count()==0
        assert page.locator('.rotate-device-page').count()==0
        assert geometry(page)['y']<=1,geometry(page)
        results.append({'viewport':'reduced motion / rotation','result':'passed'})
    except Exception as e:
        results.append({'viewport':'reduced motion / rotation','result':'failed','error':str(e)})
    finally:
        page.close()

    for path in ['/forgot-password','/reset-password?token=test-only','/reset-password?invite=1&token=test-only','/candidate/login']:
        page=new_page(browser,320,568)
        try:
            page.goto(BASE+path,wait_until='domcontentloaded')
            page.locator('.auth-screen').wait_for(timeout=20000)
            assert page.locator('.auth-screen').evaluate('(el)=>el.scrollWidth<=el.clientWidth+1')
            page.screenshot(path=str(OUT/(path.split('?')[0].replace('/','-')+('-invite' if 'invite=1' in path else '')+'.png')))
            results.append({'viewport':path,'result':'passed','scope':'responsive shell/no horizontal overflow; no live auth'})
        except Exception as e:
            results.append({'viewport':path,'result':'failed','error':str(e)})
        finally:
            page.close()
    browser.close()
(OUT/'results.json').write_text(json.dumps(results,indent=2))
print(json.dumps(results,indent=2))
raise SystemExit(0 if all(x['result']=='passed' for x in results) else 1)
