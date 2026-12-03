# Phase 06 — Application security and privacy

Implementation branch based on main a64cd17. Automated validation required before merge; manual application acceptance remains Phase 10.

| Task | Implemented controls / scope |
|---|---|
| 06.01 SEC-021 | HttpOnly Secure SameSite=Strict host cookie, cookie-only access, CSRF origin/custom-header check, legacy token and query storage removed, mobile lead/member IDs replace cached PII. Existing users must sign in again. |
| 06.02 SEC-007 | Explicit origin allowlist; production HTTPS; security response headers, CSP for HTML, no-store API responses. Inline boot scripts externalized. |
| 06.03 SEC-013 | Payroll feature required to view/update salary, promote and read payslips; delegated HR editing preserves restricted salary. Assignment and server deadline enforced on assessment save/submit; 5-second network grace; late submit grades saved answers. |
| 06.04 SEC-014 | Valid finite coordinates and distance checked server-side for enabled employees' check-in/out; company-wide configured fences because schema has no branch assignment. Existing intermediate field-work punches remain allowed. Browser GPS cannot prove physical presence. Existing normalized account/IP rate limiting preserved. |
| 06.05 SEC-015 | Removed generic arbitrary HTML mail endpoint; application status updates generate escaped server-owned messages to the associated candidate. |
| 06.06 SEC-022 | Email preview components isolated in sandboxed frames with blocked active content and external requests. |
| 06.07 SEC-024 | Generic internal API error responses, limited safe validation messages, exception class-only logs. |
| 06.08 QUAL-007 | Backend masks branch oversight lead phone/address; authorized operational owners retain contact data needed for work. |
| 06.09 | Strip console/debugger statements in production compilation; avoid logging raw API exceptions. |
| 06.10 | Offline signature/structure checks, known test marker rejection, active PDF and Word content restrictions. Not a full malware engine: no full antivirus service deployed. Compressed/obfuscated malware may evade screening. Residual risk requires decision before claiming complete malware protection. |
| 06.11 | Preserve current role/feature allowlists, enforce cookie-only authentication and salary feature boundaries; existing authorization regression suite retained. Not a comprehensive penetration test. |

No paid service, schema mutation, Android or tracker introduced. Phase 05 accepted by owner: main CI 47154982370 passed; Render deployment and old key deletion confirmed by owner; historical Git data cleanup waived, residual exposure remains. Phase 06 tests are automated fixtures, not live employee records. Deployment and browser workflow validation are deferred.
