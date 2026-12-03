import test from 'node:test';
import assert from 'node:assert/strict';
import { validateAuthResponse } from '../src/api/authResponse.js';
const cases = [
  [
    "undefined login",
    "/login",
    null,
    false
  ],
  [
    "null login",
    "/login",
    null,
    false
  ],
  [
    "HTML login",
    "/login",
    "<html>error</html>",
    false
  ],
  [
    "error payload",
    "/login",
    {
      "error": "Database connection error"
    },
    false
  ],
  [
    "missing user",
    "/login",
    {
      "sessionEstablished": true
    },
    false
  ],
  [
    "missing flag",
    "/login",
    {
      "sessionEstablished": true,
      "user": {
        "id": "id",
        "email": "x@example.invalid",
        "role": "employee"
      }
    },
    false
  ],
  [
    "missing token",
    "/login",
    {
      "user": {
        "id": "id",
        "email": "x@example.invalid",
        "role": "employee",
        "forcePasswordChange": false
      }
    },
    false
  ],
  [
    "valid login",
    "/login",
    {
      "sessionEstablished": true,
      "user": {
        "id": "id",
        "email": "x@example.invalid",
        "role": "employee",
        "forcePasswordChange": false
      }
    },
    true
  ],
  [
    "MFA challenge",
    "/login",
    {
      "mfaRequired": true,
      "mfaToken": "challenge",
      "email": "x@example.invalid"
    },
    true
  ],
  [
    "invalid MFA",
    "/login",
    {
      "mfaRequired": true
    },
    false
  ],
  [
    "OTP invalid",
    "/auth/otp/verify",
    {},
    false
  ],
  [
    "OTP send",
    "/auth/otp/send",
    {
      "message": "sent"
    },
    true
  ],
  [
    "invalid reset",
    "/reset-password",
    {},
    false
  ],
  [
    "valid reset",
    "/reset-password",
    {
      "message": "reset"
    },
    true
  ],
  [
    "invalid profile",
    "/me",
    {},
    false
  ],
  [
    "valid profile",
    "/me",
    {
      "id": "id",
      "email": "x@example.invalid",
      "role": "employee",
      "forcePasswordChange": false
    },
    true
  ],
  [
    "wrong candidate role",
    "/candidate/login",
    {
      "sessionEstablished": true,
      "user": {
        "id": "id",
        "email": "x@example.invalid",
        "role": "admin",
        "forcePasswordChange": false
      }
    },
    false
  ]
];
for (const [name,url,data,valid] of cases) {
 test(name, () => { if(valid) assert.doesNotThrow(() => validateAuthResponse(url,data)); else assert.throws(() => validateAuthResponse(url,data), /Service temporarily unavailable/); });
}

test('email OTP requires MFA without returning an access token', () => {
 const result=validateAuthResponse('/auth/otp/verify',{mfaRequired:true,mfaToken:'challenge',email:'x@example.invalid'});
 assert.equal(result.mfaRequired,true);
 assert.equal(result.token,undefined);
});
test('email OTP challenge without a challenge token is rejected', () => {
 assert.throws(()=>validateAuthResponse('/auth/otp/verify',{mfaRequired:true,email:'x@example.invalid'}),/Service temporarily unavailable/);
});

test('access tokens must not appear in login responses', () => {
 const user={id:'id',email:'x@example.invalid',role:'employee',forcePasswordChange:false};
 assert.throws(()=>validateAuthResponse('/login',{sessionEstablished:true,token:'legacy',user}));
});
