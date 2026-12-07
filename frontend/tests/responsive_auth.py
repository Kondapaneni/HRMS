#!/usr/bin/env python3
"""Browser regression of the built frontend, using isolated HTTP fixtures only.
No real credentials, production requests, email delivery or database writes.
"""
import json
from pathlib import Path
from playwright.sync_api import sync_playwright, expect

DEVICES = [(320,568),(360,800),(390,844),(430,932),(844,390),(768,1024),(1024,768),(1024,1366),(1366,1024),(1280,720),(1366,768),(1920,1080),(2560,1440)]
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
    page.locator('.kh-entry-hero img').evaluate_all('(imgs)=>Promise.all(imgs.map(img=>img.decode()))')

def geometry(page):
    return page.evaluate("""() => {
      const e=document.querySelector('.auth-screen');
      const b=s=>document.querySelector(s).getBoundingClientRect();
      const f=b('.auth-form-region'),p=b('.kh-entry-hero'),a=b('.kh-artwork'),stack=b('.auth-form-stack');
      const inside=(child,parent)=>child.left>=parent.left-1&&child.top>=parent.top-1&&child.right<=parent.right+1&&child.bottom<=parent.bottom+1;
      const inputs=['#login-email','#login-password','button[type="submit"]'].map(b);
      return {width:innerWidth,height:innerHeight,x:e.scrollWidth-e.clientWidth,y:e.scrollHeight-e.clientHeight,
        formVisible:inside(stack,{left:0,top:0,right:innerWidth,bottom:innerHeight}),
        separated:f.right<=p.left+1||p.right<=f.left+1||f.bottom<=p.top+1||p.bottom<=f.top+1,
        artInside:inside(a,p)&&a.width>0&&a.height>0,
        artRatio:Math.abs(a.width/a.height-456/382)<.03,
        controls:inputs.every(r=>r.height>=43&&inside(r,f)),
        assets:Array.from(document.querySelectorAll('.kh-entry-hero img')).every(img=>img.complete&&img.naturalWidth>0&&img.getBoundingClientRect().width>0),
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
            expect(page.locator('.kh-login-brand')).to_contain_text('KaryaHR')
            expect(page.locator('.kh-people-message h2')).to_contain_text('Work is about')
            expect(page.get_by_role('link',name='Forgot password?')).to_have_attribute('href','/forgot-password')
            expect(page.locator('.kh-art-layer img')).to_have_count(10)
            m=geometry(page)
            assert m['width']==w and m['height']==h and m['x']<=1 and m['y']<=1 and all(m[k] for k in ('formVisible','separated','artInside','artRatio','controls','assets')),m
            # Larger desktop controls, but no overflow at any normal test size.
            if w>=761 and h>=680:
                assert page.locator('#login-email').bounding_box()['height']>=57
                expected_width=464 if 761<=w<=1024 and h>w and h>=900 else 432
                assert abs(page.locator('.auth-form-stack').bounding_box()['width']-expected_width)<=1
            elif w<=760 and h>w and h>=740:
                assert page.locator('#login-email').bounding_box()['height']>=49
            page.screenshot(path=str(OUT/f'{w}x{h}-login.png'))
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
            results.append({'viewport':f'{w}x{h}','result':'passed','scope':'reference artwork, geometry, password toggle, validation, fixture OTP/MFA/backup/error, short viewport, page errors'})
        except Exception as e:
            page.screenshot(path=str(OUT/f'{w}x{h}-failure.png'))
            results.append({'viewport':f'{w}x{h}','result':'failed','error':str(e),'pageErrors':errors})
        finally:
            page.close()

    # Check real startup and the 2.5-second splash animation.
    for w,h,motion in [(1200,800,'no-preference'),(390,844,'reduce'),(834,1194,'reduce')]:
        page=new_page(browser,w,h,motion)
        page.add_init_script("""(() => {
          const timing = window.__splashTiming = {};
          const observer = new MutationObserver(() => {
            const splash = document.querySelector('.splash-viewport');
            if (splash && timing.start === undefined) timing.start = performance.now();
            if (!splash && timing.start !== undefined && timing.end === undefined) {
              timing.end = performance.now();
              observer.disconnect();
            }
          });
          observer.observe(document, { childList:true, subtree:true });
        })();""")
        try:
            page.goto(BASE+'/login',wait_until='domcontentloaded')
            splash=page.locator('.splash-viewport')
            expect(splash).to_be_visible(timeout=15000)
            expect(splash.locator('.logo-mark')).to_have_count(1)
            if motion=='reduce':
                expect(splash.locator('.employee-badge')).to_have_count(0)
                expect(splash.locator('.wordmark-text')).to_be_visible()
                page.screenshot(path=str(OUT/f'{w}x{h}-splash.png'))
            else:
                expect(splash.locator('.employee-badge')).to_have_count(1)
                page.screenshot(path=str(OUT/f'{w}x{h}-splash.png'))
            expect(page.locator('#login-email')).to_be_visible(timeout=20000)
            timing=page.evaluate('window.__splashTiming')
            assert timing is not None and 'start' in timing and 'end' in timing, timing
            assert timing['end']-timing['start']>=2400,timing
            page.locator('.kh-entry-hero img').evaluate_all('(imgs)=>Promise.all(imgs.map(img=>img.decode()))')
            if motion=='no-preference':
                expect(page.locator('.kh-people-message h2')).to_have_css('opacity','1',timeout=5000)
                expect(page.locator('.auth-form-stack')).to_have_css('opacity','1',timeout=5000)
            else:
                assert page.locator('.auth-form-stack').evaluate("(el)=>getComputedStyle(el).animationName")=='none'
            results.append({'viewport':f'{w}x{h} {motion} splash','result':'passed'})
        except Exception as e:
            results.append({'viewport':f'{w}x{h} {motion} splash','result':'failed','error':str(e)})
        finally:
            page.close()

    page=new_page(browser,390,844)
    try:
        open_login(page)
        page.locator('#login-email').fill('rotation@example.invalid')
        page.set_viewport_size({'width':844,'height':390})
        expect(page.locator('.auth-screen')).to_be_visible()
        expect(page.locator('#login-email')).to_have_value('rotation@example.invalid')
        assert page.locator('.orientation-warning').count()==0
        assert page.locator('.rotate-device-page').count()==0
        m=geometry(page)
        assert m['x']<=1 and m['y']<=1 and m['formVisible'] and m['separated'],m
        results.append({'viewport':'reduced motion / rotation','result':'passed'})
    except Exception as e:
        results.append({'viewport':'reduced motion / rotation','result':'failed','error':str(e)})
    finally:
        page.close()

    # Secondary authentication now shares the current login's source artwork,
    # colours and responsive shell. System notices still use the legacy carousel.
    for path in ['/forgot-password', '/reset-password?token=test-only',
                 '/reset-password?invite=1&token=test-only', '/candidate/login',
                 '/candidate/activate']:
        for w,h in [(390,844),(844,390),(1280,720)]:
            page=new_page(browser,w,h)
            try:
                page.goto(BASE+path,wait_until='domcontentloaded')
                screen=page.locator('.auth-screen--entry')
                expect(screen).to_be_visible(timeout=20000)
                expect(screen.locator('.kh-login-brand')).to_contain_text('KaryaHR')
                expect(screen.locator('.kh-art-layer img')).to_have_count(10)
                expect(screen.locator('.auth-brand-panel')).to_have_count(0)
                form=screen.locator('.auth-form-region')
                expect(form.get_by_role('link',name='Back to sign in')).to_have_count(0)
                expect(form.locator('img[src="/logo.png"]')).to_have_count(0)
                if path.startswith('/reset-password'):
                    expect(form.get_by_role('link',name='Sign in',exact=True)).to_have_attribute('href','/login')
                    expect(form.get_by_role('link',name='Sign in',exact=True).locator('svg')).to_have_count(1)
                if path == '/candidate/login':
                    expect(form.get_by_role('link',name='Staff or employee? Sign in to Workspace').locator('svg')).to_have_count(1)
                    expect(form.get_by_role('button',name='Login',exact=True).locator('svg')).to_have_count(1)
                    form.get_by_role('button',name='Create an account').click()
                    expect(form.get_by_role('heading',name='Create account')).to_be_visible()
                    expect(form.locator('img[src="/logo.png"]')).to_have_count(0)
                if path == '/candidate/activate':
                    expect(form.get_by_role('button',name='Return to sign in').locator('svg')).to_have_count(1)
                if path == '/forgot-password':
                    expect(form.get_by_role('link',name='Sign in',exact=True)).to_have_attribute('href','/')
                    expect(form.get_by_role('link',name='Sign in',exact=True).locator('svg')).to_have_count(1)
                expect(screen).to_have_css('background-color','rgb(247, 250, 246)')
                assert screen.evaluate('(el)=>el.scrollWidth<=el.clientWidth+1')
                submit=screen.locator('button[type="submit"]')
                if submit.count():
                    expect(submit).to_have_css('background-color','rgb(64, 101, 84)')
                results.append({'viewport':f'{path} {w}x{h}','result':'passed','scope':'shared entry design, palette, responsive overflow'})
            except Exception as e:
                results.append({'viewport':f'{path} {w}x{h}','result':'failed','error':str(e)})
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
