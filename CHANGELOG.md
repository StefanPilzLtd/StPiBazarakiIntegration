# Changelog

## 1.0.0 — unreleased

Initial independent native integration implementation. No public release or Store approval. Public feed transport is held pending the complete official Bazaraki contract and a controlled import. See the release report for actual tests and remaining gates.

- Native account/location editing and granular role controls; editors clear stale records and lock saves after load failures.
- Private Flysystem artifacts with a transactional database pointer, cross-feed locking, verified read snapshots and scheduled orphan cleanup.
- Safe CSV streaming, bounded image temporary files and defensive uninstall dependency checks.
- Reproducible CLI 0.21.0 validation, YAML service/routes and generated DE/EN/EL Store resources for local evaluation.
- Native 500-product export batches with binary UUID cursors, bounded ID selection and ID-only detail hydration; avoids repeated exact counts and growing offsets.
- Native Messenger background validation/generation, durable progress and cancellation, fenced recovery and atomic feed/job completion; responsive Administration with safe queued/resume behavior.
