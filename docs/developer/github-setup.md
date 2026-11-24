# Private GitHub setup — prepared, not applied

Intended repository: `StefanPilzLtd/StPiBazarakiIntegration`. The connected GitHub profile identifies the requested owner, but its available capabilities cannot create a repository. Local `gh` has no authenticated account. No remote has been created, pushed or protected. Do not send access tokens in chat.

After manufacturer-owned CLI authentication is available, `scripts/publish-private-repository.sh` creates and verifies a private repository and pushes the local source. Then `scripts/configure-private-github.sh` applies the reviewed JSON protection to `main` and reads the result back. Any platform/account limitation must be reported from the real response. Never silently switch visibility to public.

Prepared policy requires current successful `php-and-admin-quality`, `integration-tests` and `business-coverage`, a pull request, resolved conversations, linear history, no force pushes/deletion, and applies checks to administrators. Zero mandatory approvals allows a sole maintainer to work without inventing a second reviewer. Raise it to one after the manufacturer assigns an independent reviewer. Local code coverage currently fails the release target; protection must not hide that failure or bypass it. The policy is not active until the real API read-back succeeds.

No GitHub Release is created automatically. The evaluation-package workflow produces an internal artifact only. A final version tag, public release, Store submission and price activation remain separately gated. Monitoring creates technical issues only after this private repository and workflow are actually active.
