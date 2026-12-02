# Changelog

## 0.9.0 — public preview — 2 December 2026

- Publish the existing implementation for community evaluation under the MIT license.
- Add complete English/German READMEs with installation, configuration, limitations and contact at https://stefanpilz.ltd.
- Explain that the complete Bazaraki XML specification and real operator import/update/removal acceptance are missing; the support response did not resolve the technical questions.
- Remove scheduled source monitoring and make quality CI manual-only.
- Relabel the earlier unpublished 1.0.0 candidate as the public 0.9.0 preview; no downgrade path or production/Store approval is asserted. Historical entries and test results below retain their original labels.

## 1.0.0 candidate completion — 25 November 2026

- Add per-feed merchant XML format editing, structure preview and hash-bound explicit confirmation, required merchant review and delivery activation.
- Add deterministic category/location pricing and text rules, native product inheritance and complete price/template controls.
- Enforce strict server-side field permissions, including removal and nested rule changes; fix existing MappingEntity updates.
- Verify 382 Unit tests, 245 native assertions, 223 admin browser checks, native entitlement restoration, 68 Storefront checks and the exact 100-file ZIP lifecycle.
- Measure 94.84% business and 92.99% total-runtime coverage with the unchanged 90% gate; complete Store CLI has no findings or tool failures.
- Create the requested private repository and pin the tested development images. Remote CI remains blocked by account billing; operator import, official IAP and Store approvals are still outstanding.

## 1.0.0 — unreleased

Initial independent native integration implementation. No public release or Store approval. Confirmed merchant-provided profiles can generate and deliver XML; a complete default Bazaraki schema and controlled operator acceptance remain unconfirmed. See the release report for actual tests and remaining gates.

- Native account/location editing and granular role controls; editors clear stale records and lock saves after load failures.
- Private Flysystem artifacts with a transactional database pointer, cross-feed locking, verified read snapshots and scheduled orphan cleanup.
- Safe CSV streaming, bounded image temporary files and defensive uninstall dependency checks.
- Reproducible CLI 0.21.0 validation, YAML service/routes and generated DE/EN/EL Store resources for local evaluation.
- Native 500-product export batches with binary UUID cursors, bounded ID selection and ID-only detail hydration; avoids repeated exact counts and growing offsets.
- Native Messenger background validation/generation, durable progress and cancellation, fenced recovery and atomic feed/job completion; responsive Administration with safe queued/resume behavior.
