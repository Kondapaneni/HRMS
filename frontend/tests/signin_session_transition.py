#!/usr/bin/env python3
"""Exercise real built sign-in transitions using only isolated HTTP fixtures."""
from pathlib import Path
import json
from playwright.sync_api import sync_playwright, expect

BASE = 'http://127.0.0.1:4173'
OUT = Path('responsive-results')
OUT.mkdir(exist_ok=True)
results = []

with sync_playwright() as pw:
    browser = pw.chromium.launch(headless=True)
    for method, fail_profile in [('password', False), ('password', True), ('otp-mfa', False), ('otp-mfa', True)]:
        page = browser.new_page(viewport={'width':1280,'height':900}, reduced_motion='reduce')
        errors = []
        page.on('pageerror', lambda error: errors.append(str(error)))
        state = {'signed_in':False,'me_after_signin':0,'logout':0}
        profile = {'id':'signin-fixture','email':'test@example.invalid','role':'admin',
                   'firstName':'Test','lastName':'Admin','forcePasswordChange':False,
                   'sessionCacheScope':'a'*64,'sessionRemainingSeconds':600,'featureAccess':{}}

        def fixture(route):
            url = route.request.url
            if not url.startswith(BASE+'/'):
                route.abort()
                return
            if not url.startswith(BASE+'/api/'):
                route.continue_()
                return
            path = url.split('/api/',1)[1].split('?',1)[0]
            if path == 'me':
                if not state['signed_in']:
                    route.fulfill(status=401,json={'error':'Unauthenticated'})
                else:
                    state['me_after_signin'] += 1
                    # This creates a deterministic gap between sign-in success and
                    # profile completion, exposing a premature login form remount.
                    import time
                    time.sleep(0.5)
                    if fail_profile:
                        route.fulfill(status=503,json={'error':'Profile unavailable'})
                    else:
                        route.fulfill(json=profile)
            elif path in ('login','auth/mfa/verify'):
                state['signed_in'] = True
                route.fulfill(json={'sessionEstablished':True,'user':profile})
            elif path == 'auth/otp/send':
                route.fulfill(json={'message':'Verification code sent.'})
            elif path == 'auth/otp/verify':
                route.fulfill(json={'mfaRequired':True,'mfaToken':'test-challenge','email':profile['email']})
            elif path == 'logout':
                state['signed_in'] = False
                state['logout'] += 1
                route.fulfill(json={'message':'Signed out'})
            elif path == 'news':
                route.fulfill(json={'news_headlines':[],'maintenance_mode':False})
            elif path == 'admin/recruitment/pending-documents-count':
                route.fulfill(json={'count':0})
            else:
                route.fulfill(json={})

        page.route('**/*',fixture)
        try:
            page.goto(BASE+'/login',wait_until='domcontentloaded')
            page.locator('#login-email').wait_for(timeout=20000)
            page.locator('#login-email').fill(profile['email'])
            if method == 'password':
                page.locator('#login-password').fill('test-fixture-password')
                page.get_by_role('button',name='Sign in',exact=True).click()
            else:
                page.get_by_role('button',name='Sign in with email OTP instead').click()
                page.get_by_role('button',name='Send verification code').click()
                digits=page.locator('input[aria-label^="Verification code digit"]')
                expect(digits).to_have_count(6)
                for i in range(6): digits.nth(i).fill(str(i+1))
                page.get_by_role('button',name='Verify & Sign In').click()
                digits=page.locator('input[aria-label^="Security code digit"]')
                expect(digits).to_have_count(6)
                for i in range(6): digits.nth(i).fill(str(i+1))
                page.get_by_role('button',name='Verify & Sign In').click()
            if fail_profile:
                expect(page.get_by_role('alert')).to_contain_text('Service temporarily unavailable.',timeout=20000)
                assert page.url.endswith('/login'),page.url
                assert state['logout'] == 1,state
                if method == 'password':
                    expect(page.locator('#login-email')).to_have_value(profile['email'])
                    expect(page.get_by_role('button',name='Sign in',exact=True)).to_be_enabled()
                else:
                    expect(page.locator('input[aria-label^="Security code digit"]')).to_have_count(6)
            else:
                page.wait_for_url('**/admin',timeout=20000)
                expect(page.locator('.auth-screen')).to_have_count(0,timeout=20000)
                assert state['logout'] == 0,state
            assert state['me_after_signin'] >= 1,state
            assert not errors,errors
            results.append({'method':method,'profile_failure':fail_profile,'result':'passed'})
        finally:
            page.close()
    browser.close()

(OUT/'signin-session-transition.json').write_text(json.dumps(results,indent=2))
print(json.dumps(results,indent=2))
