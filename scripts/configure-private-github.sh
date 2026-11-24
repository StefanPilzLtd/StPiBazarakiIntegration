#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
gh auth status
gh repo view StefanPilzLtd/StPiBazarakiIntegration --json visibility --jq .visibility | python3 -c 'import sys; assert sys.stdin.read().strip()=="PRIVATE", "Refusing to configure a non-private repository"'
gh api --method PUT repos/StefanPilzLtd/StPiBazarakiIntegration/branches/main/protection --input .github/branch-protection.json >/dev/null
gh api repos/StefanPilzLtd/StPiBazarakiIntegration/branches/main/protection --jq '{strict: .required_status_checks.strict, checks: .required_status_checks.contexts, admins: .enforce_admins.enabled}'
