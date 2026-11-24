#!/bin/sh
# Execute only with an authenticated manufacturer GitHub CLI. User explicitly requested this private repository.
set -eu
cd "$(dirname "$0")/.."
gh auth status
gh repo create StefanPilzLtd/StPiBazarakiIntegration --private --description 'Native Shopware Bazaraki listing integration — private development' --source=. --remote=origin --push
gh repo view StefanPilzLtd/StPiBazarakiIntegration --json visibility --jq '.visibility' | python3 -c 'import sys; assert sys.stdin.read().strip()=="PRIVATE"'
