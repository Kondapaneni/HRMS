# Owner-controlled Git history remediation

The repository was public at the review. The active branch removes the known backup, log and scratch files and excludes them from future commits/builds. Historic copies are still reachable. The current report copy redacts the retired maintenance credential; the original commit remains historical evidence until coordinated remediation. Do not publish any detected credential values.

1. Make the repository private if permitted; review access and any forks. Freeze writes while the rewrite is prepared. Check branch protections and coordinate with Render to prevent deployments of an old revision using new credentials.
2. Revoke any confirmed exposed credentials at their issuing provider. For Maps, the new restricted keys have been prepared; the old exposed geocoding key must be revoked before declaring the finding closed. Avoid deploying new keys into the uncorrected application.
3. Run the read-only history inventory in the final CI. Inspect all findings, including historical artifact paths and any skipped binary/large objects; use an established secret scanner as a complement. Rotate credentials where confirmed; do not assume a clean pattern scan proves absence.
4. In a fresh owner-controlled mirror clone, use git-filter-repo (sensitive-data-removal mode) to remove the verified sensitive paths and any renamed copies, and replace confirmed sensitive literals without deleting legitimate source files. Known paths: chat_backup/, scratch_queries.txt, server.log. Review the rewrite report and compare final trees before publication; do not squash or delete legitimate development history merely to hide these findings.
5. Coordinate the ref update across every affected branch and tag. Do not re-merge old history. Review pull-request refs, forks, clones, build artifacts and cached views; contact GitHub Support for eligible irrecoverable sensitive data. Re-clone or safely rebase collaborators' work; verify Render access if visibility changes.
6. Re-run a full scan after the rewrite and record evidence. The owner-controlled rewrite, visibility change, provider revocation and GitHub Support work are not performed by the read-only CI.

Official reference: https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/removing-sensitive-data-from-a-repository

Do not force-push a history rewrite from a normal application build.
