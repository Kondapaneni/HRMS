# Phase 08 performance — baseline and comparison protocol

Baseline is immutable main commit `d33eb7c9a99a2095cea4a11fb76c842314317395` (owner confirmed PWA works).
Original audit source: AUDIT_REPORT.md at 8136ba4b842a3bea378db9537fe6249430cf3cd8. Scope PERF-001, 003, 004, 006, 008.
No production fixtures, service changes, database writes or load tests. Preserve PWA, OTP/MFA, auth, permissions and prior audit protections.

## Already verified on baseline

CI 47300551394, successful validate job: JS 4,607.76 kB (gzip 1,169.56 kB), CSS 154.78 kB (gzip 25.00 kB); Vite build 1.75s. These are CI build logs, not end-user load time. Current source: refetchOnMount 'always', auth minDelay 1200ms, admin pending-documents polling 5000ms, original KaryaHR logo 131706 bytes. Session pooler 5432 enforced when configured; native prepares and restricted login required. Do not switch to transaction pooling or weaken TLS to improve latency. Original audit historical measurements are not substituted for the current baseline.

## Reproducible baseline

Run .github/workflows/phase08-performance.yml using immutable checkout. Measure Vite static import graph plus full bundle bytes/gzip, logo, eager imports, query policy and wildcard/DDL candidate locations. Browser script uses controlled local fixture responses and three fresh contexts per route; capture time to auth screen/workspace, actual requested scripts, API calls, 16-second pending-document polling sample and SPA profile revisit when links available. No production access. Local fixture timings do not measure remote API/DB latency or actual slow-network behavior. Retain artifacts and repeat same procedure on candidate with identical environment; compare medians, API request counts and bytes. Missing/failed metrics must be explicitly reported, not treated as zero.

## Implementation gates

- PERF-001: route splitting with in-shell Suspense, guarded chunk error recovery; measure initial static and actual route-loaded bytes; preserve original logo/icon. Do not introduce a new loading overlay.
- PERF-003: review freshness and invalidation per query family before changing defaults; verify no cross-user cache exposure and mutations remain fresh.
- PERF-004: remove unnecessary auth delay only in accordance with approved splash policy; reduce badge polling, pause in background, maintain focus/invalidation updates. Service worker lifecycle remains Phase 09 unless needed for correctness.
- PERF-006: inventory explicit SQL projection and list contracts, paginate safely without truncating existing workflows; prove identical business results and reduced payload/query count. Isolated PostgreSQL benchmark and API fixture tests required.
- PERF-008: verify configured pooler mode without printing credentials; maintain native prepares, TLS and role security; measure isolated connection/worker pressure and response latency at 1/5/10/25/50 concurrency before choosing resource limits. No production stress, paid services or unsafe persistent connections. Live managed infrastructure measurements and physical manual acceptance remain outstanding.

## Status

Baseline CI 47303182727 passed. Measured static JS 4,607,768 bytes, gzip level 9 1,158,264 bytes, 87 eager page imports, 19 wildcard pattern matches; local median startup ~1.81s for each fixture route, 1 profile revisit request, 3 badge requests in 16s. Implementation now staged: 88 lazy page/layout imports, reviewed 60s profile cache with invalidation and focus refresh, 60s badge polling with background polling disabled and mutation invalidation, explicit schema projections, narrowed internal payroll/chatbot/assessment selections, and combined DB session setup. Assessment result SQL aliases now match the response keys; chatbot UUID manager/branch joins match the recorded schema. Other API response fields remain unchanged. Explicit projections retaining all columns are a contract hardening step, not a claimed reduction in transferred bytes. The original 1200ms splash delay and branding asset remain unchanged; unrelated query families retain previous cache policy. The comparison workflow rebuilds before and after on the same runner and gates bundle reduction, query matches and observed profile/polling behavior. No merge until comparative tests and regressions complete. Full API pagination redesign, complete 60-case acceptance, native PWA and live managed-service benchmarks are not yet verified.


## Isolated database comparison

The existing disposable PostgreSQL CI job now executes a Phase 08 benchmark after schema and native-prepare checks. It extracts the actual narrow payroll/chatbot projections, compares them to full-column equivalents over rolled-back synthetic rows, checks every retained field for equality, and measures median query/fetch time and serialized row bytes. Chatbot baseline comparators normalize the legacy text-cast joins to the UUID schema; they are not measurements of the original invalid join. It also checks all five unchanged session settings and compares the exact seven-statement legacy initialization to the current two-statement sequence under 1, 5, 10, 25 and 50 concurrent local connections. P50/P95 setup latency, errors, sampled simultaneous connections and PHP allocated memory are reported. These are local connection-only measurements, not production HTTP load or managed Supavisor capacity. No infrastructure plan, pooler mode, worker limits or production records have been modified.


## Comparison runner correction

Run 47305248490 failed its profile cache assertion: the candidate build had a smaller entry chunk and 60-second badge polling in source, but browser results recorded identical downloaded script bytes, profile revisit requests and badge polling counts for both builds. Both previews used port 4173 and the npm wrapper could leave its Vite child alive. The benchmark now starts Vite directly, uses distinct ports (4173 baseline, 4174 candidate), checks that each server stays alive, validates the served version JSON against the measured build and checks the actual entry filenames in every browser trace. No performance threshold or application behavior was relaxed. Previous browser comparisons are invalid and must be replaced by the corrected run. Database benchmark and other validation workflows at 1bbfcb2 passed.


## Follow-up after successful run 47306325459

The corrected comparison at a8fc6d3 measured 88.3% smaller entry JS, 17.37% faster local login, 83.75% fewer decoded script bytes on employee profile, 86.07% fewer on admin audit logs, 1→0 profile revisit calls and 3→0 badge calls in 16 seconds. Employee/admin median cold-route times were 13.27%/13.10% slower; total JS grew 1.82%. 42 mobile/PWA cases passed. DB benchmark 47306334448 retained zero errors at 1/5/10/25/50 local concurrent connections and all session safeguards; P95 latency was mixed. These were not production tests.

Follow-up implementation starts role-appropriate layout and destination-page code imports in parallel after the validated /me response while the existing splash remains visible; no private API prefetch or permission change. Main portal routes are mapped, specialized loan/sales/branch routes retain normal lazy loading. The candidate comparison now fails if either employee or admin median route-ready time exceeds baseline by more than 150ms (a local variability budget, not a production SLA). Employee directory now requests 25-row pages, accurate totals, stable ordering and search reset; test-only 63-row browser fixture verifies first/second/last pages, previous, search, zero results and clearing. Shared bounded pagination enforces 100 maximum rows on reviewed standard list endpoints (existing employee selector maximum 1000 retained for compatibility). Other list UIs that previously displayed only their first backend page still require workflow-specific review. Employee training/assessment nav and pages share cache keys, with short freshness and explicit attempt/progress invalidation; unreviewed families retain prior behavior. No production data or PWA geometry changed. Completion remains dependent on final regression results and outstanding workflow/infrastructure scope.


## Cold route regression follow-up

Run 47309030086 passed all seven roster browser cases and reduced entry bytes 88.19%, but failed the unchanged 150ms cold-route budget: employee +178.85ms and admin +203.38ms. The original prewarm reused browser module fetches but React.lazy still initially observed an asynchronous promise on first render. The new shared import loader supplies an immediately resolving thenable for a successfully prewarmed module, while keeping the normal pending promise and error behavior for unloaded modules. Added a React render regression asserting that completed warm-up renders content without a Suspense fallback, and verifies shared in-flight work and retry after optional warm-up failure. This addresses a plausible cause of the residual timing overhead; the browser comparison must verify the actual effect. No change to the gate, splash duration, route authorization, or PWA layout.


## Latest verified benchmark (aab620b / 47311968895)

Initial JS 4,607,768 → 544,321 bytes (-88.19%); gzip 1,158,266 → 171,397 (-85.20%); all-chunk JS +1.97%. Local median login 1809.27 → 1433.73ms; employee profile 1813.84 → 1508.62ms; admin audit 1797.31 → 1474.23ms; prior cold-route regression resolved with unchanged 150ms gate. Profile revisit requests 1→0; badge requests over 16s 3→0. 42/42 PWA cases, 7/7 employee directory cases, all five workflows passed. Isolated database benchmark 47311976090: payroll 12.905→0.732ms, admin chatbot 13.913→1.181ms, employee chatbot 0.209→0.192ms; session setup 7→2 SQL statements; zero errors up to 50 direct local connections, P95 mixed and at 50 94.472→104.294ms. No managed connection capacity claim. Render baseline recent sample (08:42–09:42 UTC Dec 4): latest memory 44,019,710 bytes (~42 MiB), max 69,926,910 bytes (~66.7 MiB), limit 512 MiB, CPU limit 0.15 core; HTTP count and latency series unavailable. No plan changes.

## Expanded pagination and data retrieval

Added 25-row pages and server-side search/filter to question bank, assessment management/results, admin training, recruitment jobs/pipeline, candidate jobs and candidate application history (desktop and mobile). Server aggregate counts prevent first-page statistics being mistaken for complete totals. Candidate job application status and application aggregates are scoped to the authenticated user. Recruitment embeds minimal per-application candidate name/contact/experience and pending document count, removing three separate first-page lookups. Dashboard requests only its four displayed recent items and uses total counts. Select-all flows for assessment creation, training assignment, payroll and dropdowns intentionally fetch complete lists in bounded batches; this preserves selection semantics instead of silently dropping later records. They are not constant-memory list views; the new helper rejects inconsistent totals or duplicates and supports cancellation where wired. Existing authorization middleware remains in place. The new isolated Slim route regression suite issues real test sessions, exercises actual route SQL against the restored schema, checks stable pagination and aggregates, and verifies candidate isolation and denied admin access. Fixtures are rolled back. These new commits are not yet validated by completed CI; no merge. Specialized modules, full production workload, all 60 original acceptance cases and physical PWA testing are not claimed complete.

## Verified expanded pagination (0eeb817)

All five workflows passed: HRMS push 47314751405, HRMS PR 47314758989, responsive authentication 47314758977, mobile/PWA 47314758866 and before/after performance 47314751243. The actual isolated Slim/PostgreSQL route suite passed 56 assertions, and the roster browser suite passed seven cases. Latest comparison: initial JS 4,607,768 → 544,473 bytes (-88.18%), gzip 1,158,265 → 171,466 (-85.20%), total JS +2.05%; median local login 1668.68 → 1390.28ms, employee profile 1665.47 → 1434.24ms, admin audit 1662.93 → 1415.69ms. Profile revisit 1→0 requests; badge polling 3→0 requests in 16 seconds. Local connection setup still has zero errors at 1/5/10/25/50 concurrency; P95 at 50 increased 163.523→186.934ms, so no claim of improved connection latency or production capacity.

## Specialized workspace follow-up

Loan leads directory (desktop/mobile) now requests 25-row server pages with shared responsive query state, server search/status counts and stable ordering. Legacy unpaged consumers are preserved for member grouping/detail workflows. Added isolated route assertions for pagination, full counts, search, filters, access denial and legacy compatibility. These new changes require CI verification. Remaining: loan member grouping, sales leads, origination/branch application lists (currently client-side pagination over full result sets), branch leads, specialized dashboard payload and cache review. Original 60-case acceptance matrix and production/physical PWA checks remain incomplete. No production changes or merge.

## Member directory continuation

Loan lead commit 689113c passed all five workflows. Member catalogue now pages unique converted borrower phones before loading loans for each selected group; owner-only directory visibility and legacy API behavior are retained. Desktop/mobile share query state, and the member directory no longer prefetches all loan applications. Added isolated member route checks. Pending new CI validation.

Sales directory: opt-in 25-row API paging, owner-scoped search and status counts, shared desktop/mobile state; legacy sales consumers retain their original full-list behavior. Added isolated route assertions. CI pending.

Branch leads: 25-row server paging with existing branch scope, masked contact fields, filters and aggregate counts; desktop/mobile share filter and page state. Branch dashboard: four count queries consolidated into one aggregate while keeping chart and recent-record contracts. Branch-specific integration and UI checks pending. No production changes.
