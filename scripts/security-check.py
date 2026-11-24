#!/usr/bin/env python3
"""Bounded checks supplement gitleaks/dependency audit; never claim a penetration test."""
import re,zipfile
from pathlib import Path
root=Path(__file__).resolve().parents[1]
patterns={
 'private-key':re.compile(rb'-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----'),
 'github-token':re.compile(rb'\b(?:ghp_|github_pat_)[A-Za-z0-9_]{30,}'),
 'aws-access-key':re.compile(rb'\bAKIA[A-Z0-9]{16}\b'),
 'signed-claim':re.compile(rb'\beyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\b'),
}
errors=[];scanned=0
for path in [*list((root/'src').rglob('*')),root/'composer.json']:
 if not path.is_file():continue
 scanned+=1;data=path.read_bytes()
 for name,pattern in patterns.items():
  if pattern.search(data):errors.append(str(path.relative_to(root))+': '+name)
for archive in (root/'artifacts').glob('*.zip') if (root/'artifacts').exists() else []:
 with zipfile.ZipFile(archive) as z:
  for name in z.namelist():
   if any(part in {'tests','dev','node_modules','.env','auth.json','.git'} for part in Path(name).parts):errors.append('Forbidden archive path: '+name)
   for kind,pattern in patterns.items():
    if pattern.search(z.read(name)):errors.append('Archive secret pattern: '+kind)
if errors:raise SystemExit('\n'.join(errors))
print(f'Runtime secret-pattern and archive-content checks passed ({scanned} source files). Not a complete security audit.')
