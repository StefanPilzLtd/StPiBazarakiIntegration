# Release process

1. Resolve the operator contract, taxonomy rights, brand rules, controlled unpublished import and actual merchant eligibility. Implement only verified transport fields; retain contract tests and local/remote distinction.
2. Complete missing local functions and all known security/UX gaps. Confirm official Shopware wildcard purchases, expiry, upgrades and downgrades. Never buy a real test subscription.
3. Create the explicitly requested private manufacturer repository with authenticated GitHub CLI. The installed GitHub connector can inspect the account but does not expose repository creation. Local CLI currently lacks authentication; no remote or CI status is fabricated.
4. Run quality, unit, integration, browser, lifecycle, compatibility, dependency, secret, performance and Store CLI checks. Review real coverage; do not suppress uncovered critical paths or claim a 90% target without a measured report.
5. Build compiled Administration and `make package`. Inspect ZIP paths, metadata and all runtime files. Preserve the checksum. No tests, `.env`, licence fixtures, storefront bundle, merchant data or credentials belong in the archive.
6. Install **that exact ZIP** into a new database/shop, then repeat configuration, free validation, feed safety, ACL, IAP denial, browser and uninstall/keep-data/full-cleanup tests. A source installation is insufficient.
7. Approve final commercial licence, prices and supported versions. Validate account-specific text/image constraints and any STP agreement. Create only an unpublished Store draft while blockers remain; do not upload unfinished functionality as production-ready.
8. After successful remote CI, protect main with required quality/integration statuses, review checks and no force/deletion. Merge only fully tested work. Prepare a signed/reviewed release tag and private GitHub draft release. Public Store/release publication and price activation require explicit approval.

The present artifact is for private evaluation. Archive install success, when recorded, is not proof of a Bazaraki import, operator partnership or Store compliance approval.

The `evaluation-package` workflow uploads review artifacts only; it does not create a public GitHub Release or submit to the Store. `scripts/release-readiness.py` deliberately exits 2 while gates remain open. `scripts/check-coverage.py` enforces the requested 90% target across all business services/controllers/queues and plugin lifecycle, excluding only DAL boilerplate and the schema migration. Full-runtime coverage is still published; no service is removed from the business scope to manufacture a passing result.

A final archive must run `scripts/test-archive-lifecycle.sh` in a separate fresh installation whose database is exactly `bazaraki_archive`, with the explicit disposable marker and acknowledgement. It checks extracted-source execution, activation, deactivation, keep-data uninstall/reinstall and full cleanup/reinstall. Never point this script at a merchant installation. Local evaluation packaging is permitted while release gates remain open; it is not a production release.

Coverage combines PHPUnit statement hits with an actual Xdebug run of the native DAL integration. Integration files carry source SHA-256 values; mismatched sources fail the merge. The independent CI coverage job consumes both artifacts and keeps the 90% business target. Neither HTTP nor official account coverage is inferred from those numbers.
