# Phase 05 — Critical security and data exposure

Date: 2026-12-03. Status: implementation staged, **not fully complete**. No CI or manual application testing has been triggered during the phase. Baseline: main 110e528c6886d34a4d8ba230a62b2b4171dd4469, with all Phase 04 private-file changes in PR #135 (head 1c4a19c6a41466d3b1a9a731763f9515cf970bb9). Phase 05 work is staged separately to avoid premature automatic CI and deployment.

| Step | Finding | Implementation / evidence | Remaining |
|---|---|---|---|
| 05.01 | SEC-020 | Removed client-side developer bypass and enforce maintenance on authenticated non-admin business APIs. Identity, sign-out and mandatory password changes remain available. | CI and later browser acceptance. Historic commit remains intact. |
| 05.02 | SEC-001 | Admin pending-document count and branch list now use authorized PHP endpoints; removed direct browser SDK helper and obsolete raw video storage uploader. Read-only live catalog checks: zero accessible public application relations for anon, authenticated and service_role, zero storage.objects RLS policies. All eleven buckets were private at the Phase 04 check. | Full-tree static regression and build must pass in final CI. |
| 05.03 | SEC-002 | Synchronized active email worker version 6 exactly; checked live execute grants for three worker RPCs: service_role yes, anon/authenticated no. | Verify source deployment policy in CI; actual email delivery in Phase 10. |
| 05.04 | SEC-010 | Explicit allowlist uses the eleven actual database feature columns. Unknown columns and failed permission lookups deny access. | Automated regression checks staged, not run. |
| 05.05 | SEC-004 | Removed both external Gemini HTTP calls, including disabled TLS verification and external transfer of sensitive HR records and message history. Existing local rule engines remain available. | Free-form Gemini responses no longer available; intentional privacy decision. Local rule behavior requires final testing. |
| 05.06 | SEC-005 | Removed tracked chat SQL backup from active tree, added ignore and Docker context exclusions. The reviewed historical backup had no obvious JWT, Google key, private-key or DB URI patterns; this is not a complete Git-history secret scan. | Historical personal data and old committed artifacts remain in Git history. A coordinated history rewrite and credential-rotation assessment are required; no force push or rotation performed. |
| 05.07 | SEC-016 | Employee and admin map endpoints return only the designated browser key; equal browser/private keys are rejected; server geocoding credential remains server-only. | Previously exposed private key must be rotated and browser key restricted to Maps JavaScript API and approved HTTPS referrers in Google Cloud. Provider settings cannot be verified through available connections. |
| 05.08 | SEC-023 | Pinned axios 1.21.1 and react-router-dom 7.18.7; lockfile also updates follow-redirects 1.16.3, form-data 4.0.6, react-router 7.18.7 and set-cookie-parser 2.7.3. Identical package integrity/dependency metadata cross-checked between independent public lockfiles; upstream release manifests reviewed. Full npm and Composer audit gates and deterministic builds staged. | The registry is inaccessible from this environment; npm ci and audit have not run. Final CI must validate package integrity, resolution and current advisories. |

No new production data, paid service, history rewrite, new deployment, or manual workflow test was created. The current live application is unchanged by this staging work.

## Gate

Do not merge Phase 05 into main or trigger GitHub Actions until the outstanding implementation items are resolved. When ready, verify the staged lockfile through a trusted npm registry, complete credential rotation and provider restrictions, review historical exposure, run GitHub Actions once all changes are staged, and record results. Manual workflow acceptance is deferred to Phase 10.

Phase 06 is not started.
