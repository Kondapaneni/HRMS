# Phase 09 — Code quality and architecture

Base: Phase 08 squash merge 9ebadaa2e4e527c2f2ffeef6858d8abd01fee902.
Scope: QUAL-001, QUAL-003, QUAL-004, QUAL-005. Preserve role and branch scope, approved UI, authentication, onboarding and installed PWA interaction. No production data or infrastructure changes.

## Initial candidate fixes

- Correct branch leads cache invalidation after lead creation; the actual directory key starts with branchOperationsLeads.
- Update matching branch application cache entries (including paginated keys) on successful read-state mutation, then retain existing invalidation.
- Remove three unused imports in AddLeadSidebar and correct Composer description without changing dependency/package identity.
- Add a full ESLint diagnostic gate on the Phase 09 branch and pull requests; publish per-rule and per-file evidence. The gate deliberately fails on lint errors; warnings are reported. No rule suppression or blanket exclusions.

## Outstanding
- Collect actual lint baseline and remediate all confirmed findings. Warnings policy and required branch protection checks are separate from workflow existence.
- Refactor large routes incrementally with API contract tests. PHPStan and coding standard checks are not yet implemented.
- Replace fabricated dashboard percentages with defensible metrics; do not infer historical status transitions from current lead status. Verify zero baselines, timezone semantics and pipeline statuses.
- Audit date formatting call sites before removing global Date overrides. Investigate why old service workers are removed before changing installed PWA behavior.
- Full regression testing and manual/production acceptance remain pending.

Status: candidate changes only; no claim that Phase 09 is complete.

## Dashboard candidate

Replaced fabricated growth percentages in loan, sales and branch dashboards with actual database counts. Existing all-time active and converted counts remain, with branch sales Won and sales proposal/negotiation statuses now aligned with sales semantics. Status comparisons use current status of leads grouped by creation month; these are **not** reconstructed past status snapshots or conversion events. No complete lead transition history has been verified. Undefined percentage for a positive count against zero is shown as a dash; both-zero returns zero. All six responsive dashboards use a shared trend component and explicit creation-month descriptions. PostgreSQL lead timestamps are timestamptz, so use one AT TIME ZONE Asia/Kolkata conversion and IST date boundaries consistently for count and chart queries. Six real-route checks added to the existing disposable database suite. Candidate only, CI required.

## Lint baseline and rule correctness

First executed gate (d362fde; run 47324729128): 278 files, 181 affected, 722 errors and 31 warnings; generated Workbox dev-dist bundle alone reported 30 errors and 4 warnings. The report includes generated files and false positive JSX usage classifications. Exclude only build outputs (dist, dev-dist, dist-ssr), not application source. Add a small JSX identifier reference rule that recognizes actual bound component references, reports undefined tags and leaves core unused-variable/undefined-variable rules enabled. Eight positive/negative lint rule checks added; gate prints priority findings with locations. Recompute baseline after validation; do not count a change in scanner configuration as a source bug fix. No lint blanket disables.

The JSX-rule probe at c93c440 failed because the native ESLint 10 no-undef rule already recognizes JSX tags, causing a duplicate diagnostic. Removed the redundant custom rule. The eight probes now verify native behavior without modifying rule severity. The claim of widespread JSX false positives is withdrawn until source evidence supports it. Generated output exclusions and scoped Node/worker globals are retained.

## PWA lifecycle candidate

Inspected the manifest, Vite config, current pass-through worker, historical dev-dist Workbox worker and update overlay. No new caching worker is registered; keep existing online-first installed-app policy. Limit legacy startup unregistration to known root-scope worker script URLs and keep unrelated worker registrations. Limit update cache deletion to exact legacy Workbox root-scope precache/runtime names; await bounded cleanup before reload. Preserve the approved viewport, dock and no-zoom files, version overlay layout and existing assessment suppression. Added three Node lifecycle tests and triggered the existing Chromium/WebKit mobile workflow for this change. Unknown legacy cache names and real installed iOS/Android behaviour remain unverified.

## Priority source findings

Corrected baseline b8734dd (run 47325497101): eight native JSX lint probes passed; 277 scanned files, 179 affected, 690 errors and 27 warnings. Four undefined toast references in mobile expenses and one immutability/declaration-order error in bulk payroll. Added toast import. Defined payroll fetch callback before its effect, declared dependencies explicitly and abort previous filter requests. Fixed payroll month naming overflow and selected/future-month checks using explicit IST business calendar parts; added reusable calendar utilities and tests in two different local time zones. Global Date prototype overrides remain until remaining call sites are audited. Generation refresh and further payroll logic require regression verification. Remaining 561 unused-variable and 104 refs/set-state-in-effect diagnostics require source-level review, not rule suppression.

## First-pass import remediation

The completed d4fd467 lint artifact (run 47325945603, artifact 15837262755) recorded 685 errors and 26 warnings. It contained the ESLint findings and source positions. Matched 446 unused import bindings in 168 source files to actual import declarations; removed only those bindings in 11 incremental commits. Preserve other imports and retain bare imports for local modules whose initialization side effects are not established. No lint rule disabled. No JSX body, handler, API, or production data change intended in this import-only batch. New lint and regression evidence is required before accepting these changes. Remaining unused non-import declarations, React effects/refs/dependencies, other lint rules, backend architecture and global date override removal still require remediation.

## Second remediation batch

Verified import-only candidate 06989ea reduced the audit from 685 errors / 26 warnings to 239 errors / 26 warnings; all five existing regression workflows passed. Remediation uses the exact JSON report from run 47328071534, artifact 15837563231. Removed remaining unused catch/parameter and declaration bindings where safe, preserving real API requests, state setters and query prefetch behavior. Removed dead computed values and handlers; documented intentional best-effort empty catch blocks and corrected regex escapes, lexical switch scope and redundant initial assignments. Removing unused field prop bindings does not add previously absent field validation or blur behavior; those are separate contract checks. Replaced render-time initial-loading refs in six attendance/holiday/report pages with their existing query initial-loading flags and retained placeholderData behavior. Read assessment-grid DOM dimensions only in the existing event-driven dimension updater; keep assessment submission ref guards in callbacks while render uses submitting state. Adjust out-of-range pagination before rendering stale pages, only when the settled response supports the adjustment; preserve filters and page size. Added independent CI browser regression job running the existing seven roster and 90 specialized list/dashboard acceptance actions in isolated fixtures. All second-batch changes await new CI evidence; no claim all findings are resolved.

## Third remediation batch

Baseline 210a674 (run 47330570888, artifact 15838857910): 46 errors, 22 warnings; all 97 isolated directory/dashboard checks and five existing regression workflows passed. Third candidate replaces redundant selection and image-state effects with derived values, stabilizes permission, filter, template and memo dependencies, synchronizes changed source snapshots before rendering editable profile, settings, assessment and application forms, combines leave eligibility conditions, and closes the mobile drawer on route changes. Theme persistence stays outside render. Existing API contracts and route guards are unchanged. Snapshot reconciliation preserves the existing behavior of reinitializing drafts when fetched source records change; conflict-aware draft preservation is a separate concern. Actual lint counts, full regression results and manual UI acceptance remain pending; remaining effects and mixed component exports must be reviewed. No suppressions, changes to main, or production data edits.

## Fourth remediation batch

Verified 0322377: 22 errors / 8 warnings, no parser errors; all five established workflows and the separate 97-action directory/dashboard job passed. Address the remaining 16 state-effect findings, eight dependency warnings and six mixed exports in candidate changes. Replace redundant chatbot/lead/activity resets with explicit input reconciliation, move attendance elapsed seconds to a clock-driven calculation, use query-managed payroll roster and loan draft loading with filter-specific keys, and cancel stale camera requests by generation ID (stop a late-arriving stream). Split auth/theme providers, chart tokens, route-home helper, and private image hook/printing helper into dedicated modules while retaining extensionless barrel exports. Retain Phase 08 measurement compatibility with both historical and current auth provider filenames. Conditional loan-field clearing retains existing behavior and declares complete effect dependencies. Draft lookup is still based on the existing list endpoint and is scoped to the matching lead/type/status; no database or API schema changes. Need targeted loan create/edit/submit, payroll generation, camera, geolocation, theme and chatbot verification; physical device acceptance is not claimed. No blanket rule suppression. Latest lint counts and build are not yet verified.
