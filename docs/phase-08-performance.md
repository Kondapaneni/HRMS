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

Baseline collection started. No application implementation changes yet. Before/after comparisons and 60-case acceptance matrix are not completed. No merge until comparison and regression results are reviewed.
