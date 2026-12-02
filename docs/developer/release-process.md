# Release process

## Public 0.9.0 preview

Public repository distribution under MIT was explicitly authorized by the manufacturer on 2 December 2026. This replaces the earlier private-only delivery instructions. It does not authorize Bazaraki advertisements, paid services, contracts, account changes, production approval or Store submission.

1. Keep the missing complete XML specification and unverified operator import/update/removal behavior prominent in both READMEs. Describe the actual support response factually and provide https://stefanpilz.ltd for questions.
2. Review current files, all available Git history/branches and public-facing repository records/artifacts for secrets before changing visibility. Never publish full private mail archives, feed keys or authentication data.
3. Set plugin/dev metadata to 0.9.0 and the original-code license to MIT. Retain third-party notices and exact tested compatibility constraints. Do not change runtime IAP/ACL/safety gates to make an open-source demo appear licensed.
4. Reuse existing local tools and an authorized existing test installation. No additional Docker environments, persistent volumes or full Shopware copies are implicitly authorized. Run applicable unit/lint/documentation/package checks; clearly distinguish historical integration/browser/CLI evidence from new checks.
5. Package only runtime, compiled Administration, essential guides, license and notices. Inspect the exact ZIP, check CRC/content/checksum and do not include development environments, dependencies or credentials.
6. Push the prepared content to the default branch, confirm disabled monitoring/manual-only workflows, switch only this repository to public, and publish an explicitly marked v0.9.0 prerelease with the exact ZIP and checksum. Verify visibility and anonymously readable README/license/release/downloads afterward.
7. Preserve sanitized local delivery records and centrally synchronize backlink lists and related status reports according to the workspace preference.

## Future production / Shopware Store release

Resolve the complete operator contract, merchant XML enablement, accepted controlled import/update/removal, taxonomy/brand rights and IAP/Store decisions. Complete the remaining operational/compatibility/security matrices and review measured coverage without exclusions. A public preview, passing local checks or remote CI does not establish those approvals. Remote CI is optional and is not a prerequisite for local operation.

Native full-runtime acceptance remains recorded in the historical reports with the original versions/source hashes. Revalidate exact release archives in an already suitable authorized disposable shop when runtime changes justify it; do not create new infrastructure as an automatic release step.
