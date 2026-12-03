# Storage security — Phase 04 (implementation complete on PR #135; live acceptance pending)

## Verified bucket configuration

All 11 buckets remain private. Supabase Storage API updateBucket was used, rather than directly changing Storage object metadata.

| Bucket | Size (MiB) | MIME allowlist |
| --- | ---: | --- |
| attendance | 5 | image/jpeg, image/png, image/webp |
| avatars | 5 | image/jpeg, image/png, image/webp |
| candidate_documents | 5 | application/pdf |
| expenses | 5 | application/pdf, image/jpeg, image/png, image/webp |
| holidays | 5 | image/jpeg, image/png, image/webp |
| job_descriptions | 5 | application/pdf |
| loan_documents | 10 | application/pdf, image/jpeg, image/png, image/webp |
| loan_signatures | 2 | image/jpeg, image/png, image/webp |
| offer_letters | 5 | application/pdf |
| resumes | 5 | application/pdf, application/msword, application/vnd.openxmlformats-officedocument.wordprocessingml.document |
| training_videos | 50 | video/mp4, video/quicktime, video/webm |

The temporary Storage API configuration function now always returns 410, requires the platform JWT gate, and its database authorization RPC and nonce were removed. There is no public bucket or anonymous storage policy.

## Candidate documents

PHP verifies the application's access token and record ownership or recruitment access. Candidate PDFs use a 5 MiB upload cap, detected MIME, PDF signature and EOF marker, owner-prefixed random immutable object keys, and SHA-256 transfer integrity. Raw object keys are not exposed in candidate document responses. The PHP backend issues a short-lived single-use operation-bound capability, stores only its hash, and invokes the candidate-files Edge Function over HTTPS. Only service_role can consume the capability RPC; direct table access is not granted to that role. The Edge Function is fixed to candidate_documents, not a general object proxy. PHP returns PDF bytes only for a permitted document ID and sets no-store. The legacy candidate document public URL returns 404.

The browser sends multipart data to the authenticated backend and retrieves private files through authenticated API requests. The admin UI downloads files rather than linking to a public URL. The previous file is deleted only after replacement metadata commits. Failed or uncertain cleanup can leave an inaccessible private orphan, which must be reconciled. PDF header, EOF and MIME tests do not replace malware scanning or content disarm. Isolated regression tests and transactional ticket tests are provided; authenticated live upload, preview, replacement and deletion still require testing.

## Holiday, expense and attendance files

Holiday and expense file routes use single-use, bucket-bound capabilities. Holiday images are readable only by active employees/administrators, with archived images requiring attendance feature access. Expense receipts require record ownership or the existing expense-management permission. Both workflows use multipart uploads, server-side image decoding and re-encoding as WebP, size and dimension caps, and private no-store retrieval. PDFs are screened structurally, not antivirus-scanned. Attendance photos are submitted with the existing authenticated punch request and saved as immutable owner-bound keys. The admin map retrieves photos using record-level authorization and reporting hierarchy checks. The existing joining-date attendance changes, Android removal and background tracker removal remain in place.

The daily bounded orphan-cleanup job (maximum 10 objects per invocation) now covers all eleven categories of canonical immutable object keys older than 24 hours; referenced files are excluded. It queues deletion through the supported Storage API, never direct deletion from storage.objects. Empty-bucket verification does not prove actual deletion success. No direct anonymous upload is permitted.

## Remaining production acceptance

Run real authorized browser upload, retrieval, replacement and deletion tests for each workflow; verify the scheduled cleanup on actual orphan objects; verify camera attendance from supported mobile browsers; confirm offer email delivery and video playback under free-tier resource limits. Malware scanning/content disarm is not implemented and is not replaced by structural checks. Do not make buckets public or weaken RLS to bypass a failure.

The one-time configuration migrations are historical; the retired function is a disabled stub. Restore bucket limits through the supported Storage API or dashboard, not by re-enabling the expired authorization. No paid services or production sample objects were added.

## Job-description continuation (based on main 110e528c6886d34a4d8ba230a62b2b4171dd4469)

The staged implementation uses the existing private-media ticket system for PDF-only job descriptions (5 MiB). Job creation uploads a multipart attachment through the authenticated recruitment route; client-provided file URLs are rejected. Candidate and employee downloads are restricted to published jobs; recruitment staff can download authorized job descriptions by job ID. Raw object keys are omitted from job responses. The legacy public job-description proxy returns 404. Orphan cleanup includes unreferenced immutable job-description PDF keys older than 24 hours. Database and function prerequisites were applied in Supabase; full browser/live upload and download, actual cleanup, and malware scanning remain unverified. The other six workflows are documented in the continuation below.

## Offer-letter continuation

Offer letters use a candidate-bound immutable PDF key on the application record. The authenticated recruitment route uploads the PDF, then atomically records the offer, updates the application to Hired, inserts timeline history, and queues the notification for the candidate derived from that record. Candidate downloads check identity, ownership and eligible application status. The original public proxy is disabled. Both desktop and mobile candidate pages expose the authenticated download. Unreferenced offer keys are included in scoped cleanup. The PDF is generated by authorized HR; structural PDF screening is not antivirus inspection. Live issuance, mail delivery, and download still need verification.

## Resume continuation

Candidate resumes now have owner-bound immutable keys and individual database records. Only three active resumes and one primary resume are allowed per account. Application submission checks that the job is published and the selected resume is active and owned by the candidate, then stores a composite foreign key. Removing a resume from the profile retains an already-submitted attachment. Candidate and recruitment downloads are authenticated and record-scoped, including desktop/mobile UI; old public links are disabled. PDF, DOC and DOCX are structurally screened, DOCX expansion is bounded and macro/embedded-object entries are rejected; this is not antivirus screening, especially for legacy DOC. Cleanup preserves active and submitted resumes. Live browser workflows and actual cleanup remain to be verified.

## Training and avatar continuation

Training videos use the private training_videos bucket, 50 MiB limits and MP4/MOV/WebM structural checks. Admin uploads and assigned-employee downloads are authenticated; videos are retrieved as private in-memory blobs for playback. Playback and memory use require live measurement. Employee and candidate avatars are re-encoded as WebP; record ownership and feature permissions apply to changes and candidate viewing. Active employee avatars are visible within the authenticated employee directory; inactive profiles require HR access or self-access. Old public avatar and video links are disabled.

## Phase 04 continuation — all eleven storage categories

Based on main 110e528c6886d34a4d8ba230a62b2b4171dd4469 (PR #134). All seven remaining workflows have been migrated in application code to authenticated, record-scoped storage access. No public storage URLs or browser-side storage writes are required for these workflows. Loan photos retain the existing five applicable applicant/co-applicant/guarantor slots (JPEG, PNG or WebP; 10 MiB), and signatures are validated images (2 MiB). Signed transfer requires all applicable photos and an assigned branch, records the server-generated timeline and signature together, and prevents another branch from reading files. Replacements/deletions are reconciled by the existing 24-hour orphan-cleanup job. Legacy loan file proxies return 404. Authenticated photo preview and printing use in-memory image URLs, not public links.

Deployment acceptance still requires live browser tests for real authorized users, file upload/download and cleanup verification, and video playback/resource measurement. Structural file validation is not an antivirus guarantee. No production sample employee, candidate or loan records were inserted. Database migrations and the compatible Edge Function were applied ahead of app deployment. Do not treat CI alone as proof of production acceptance.
