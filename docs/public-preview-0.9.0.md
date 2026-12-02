# Public preview 0.9.0 — 2 December 2026

The manufacturer requested public repository distribution for reuse, selected MIT and authorized version 0.9.0. The English/German root READMEs describe installation, supported versions, configuration, actual features, missing complete XML documentation and the technical questions left unresolved by the support response. They direct enquiries to https://stefanpilz.ltd. No production, Shopware Store or Bazaraki approval is implied.

## Scope of this change

- Relabel the earlier unpublished 1.0.0 candidate as public 0.9.0; this is not a tested downgrade path.
- MIT license for original code/documentation, consistent Composer/npm/SBOM metadata and retained third-party notices.
- Complete README in both languages included in the plugin ZIP alongside compiled Administration, essential guides and notices.
- Remove the scheduled source-monitor workflow; the existing GitHub monitor remains disabled. Quality CI is manual-only. Remote CI is optional for local use/operation.
- Preserve runtime XML/IAP/ACL/last-valid-feed checks. No new runtime PHP logic or Administration JavaScript is introduced.

## Checks executed for 0.9.0

382 Unit tests / 1,259 assertions passed using the already present PHP 8.4 runtime and Shopware autoloader. ESLint passed; 329 translation keys match across DE/EN/EL; seven coverage-tool integrity tests passed. Composer metadata validates, with the expected general advisories about an explicit package version and exact Shopware constraints. Exact constraints intentionally retain only the tested target.

The ZIP passed CRC, version/license/README checks and a check that all relative README file links point to packaged files. It contains no test/development environments, dependencies or credentials. All available Git refs/history and the current Git-visible source were scanned for secrets without findings. The repository's remotely exposed records/logs/artifacts are reviewed before the visibility switch. Exact new package metrics: [machine-readable record](testing/evidence/public-preview-0.9.0.json).

No new container, persistent test volume or complete Shopware installation was created. No database/browser integration or full Store-CLI run was performed for this version/documentation/package change. The earlier complete runtime acceptance and coverage remain historical evidence under their original labels/hashes, not a fresh 0.9.0 integration/production claim. The previous 100k benchmark likewise belongs to its recorded source snapshot.

## Remaining limitations

A complete verified Bazaraki XML contract, project-specific business/XML enablement, accepted real import/update/removal and operator rights remain unconfirmed. The operator reply confirms eligible-business XML and says there is no platform/partner API; it did not supply the detailed contract or test procedure requested. A configurable merchant profile and synthetic tests cannot establish operator acceptance. Official IAP/Store and broader operational/compatibility acceptance are separate future work.

## Verified public delivery

Repository: [StefanPilzLtd/StPiBazarakiIntegration](https://github.com/StefanPilzLtd/StPiBazarakiIntegration), visibility **public**, default branch **main**. Original-code license is detected by GitHub as **MIT**. English/German README, LICENSE and Composer metadata were fetched without authentication and matched the local files. The rendered public repository page links to https://stefanpilz.ltd.

Public prerelease: [v0.9.0](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/releases/tag/v0.9.0), published from commit `b07349a86c25da41fc09ca76f2e9c7696c37cf91`. ZIP and checksum were downloaded anonymously; both match the local files and server-side digests. ZIP: **104 files**, **753,181 bytes**, SHA-256 `0d05a7d84942e5391c89154a1ee1abc9c26a9c7f91f88a97b6ff181b76391fd8`. It remains explicitly marked as a preview.

The original monitor's GitHub state is now **deleted** because its workflow file was removed. It has not been reactivated. Quality workflow has manual dispatch only; no automatic workflow was created for the release source commit. The previous unpublished 1.0.0 candidate is not the public release.

Pre-publication secret review covered all 27 available-ref commits through the release source, current Git-visible files, nine issue/PR records and associated comments, 27 workflow runs/22 log files and two artifact archives. No secret findings were returned. No full private correspondence archive, confirmation token or authenticated download link is added to the public delivery record.
