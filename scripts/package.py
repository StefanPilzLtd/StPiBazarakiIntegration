#!/usr/bin/env python3
import hashlib,json,zipfile
from pathlib import Path
root=Path(__file__).resolve().parents[1]
meta=json.loads((root/'composer.json').read_text())
if any(p.is_file() for p in (root/'src/Storefront').rglob('*')):raise SystemExit('Unexpected Core Storefront build metadata: use scripts/build-admin.sh')
required=['composer.json','src/StPiBazarakiIntegration.php','src/Resources/config/plugin.png']
for file in required:
 if not (root/file).is_file():raise SystemExit('Missing package input: '+file)
if not list((root/'src/Resources/public/administration').rglob('*.js')):raise SystemExit('Administration build missing')
out=root/'artifacts';out.mkdir(exist_ok=True)
archive=out/f'StPiBazarakiIntegration-{meta["version"]}.zip'
files=[*sorted((root/'src').rglob('*')),*[root/p for p in ['composer.json','README.md','README.de.md','CHANGELOG.md','LICENSE','THIRD-PARTY-NOTICES.md','docs/security/privacy.md']],*sorted((root/'docs/merchant').rglob('guide.md')),*[root/p for p in ['docs/developer/xml-contract-profile.md','docs/developer/listing-rules.md','docs/api/capabilities.md']]]
with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED,9) as zip:
 for file in files:
  if not file.is_file():continue
  relative=file.relative_to(root)
  if any(p in {'node_modules','vendor','.git','.env'} for p in relative.parts):raise SystemExit('Forbidden package input: '+str(relative))
  info=zipfile.ZipInfo('StPiBazarakiIntegration/'+relative.as_posix(),date_time=(2026,1,1,0,0,0));info.compress_type=zipfile.ZIP_DEFLATED;info.external_attr=0o100644<<16
  zip.writestr(info,file.read_bytes())
digest=hashlib.sha256(archive.read_bytes()).hexdigest();archive.with_suffix('.zip.sha256').write_text(digest+'  '+archive.name+'\n')
with zipfile.ZipFile(archive) as zip:
 if zip.testzip() is not None:raise SystemExit('Archive CRC failure')
 if any('/tests/' in f or '/dev/' in f or '/.env' in f for f in zip.namelist()):raise SystemExit('Forbidden release contents')
print(str(archive));print('SHA-256 '+digest);print('Public 0.9.0 preview artifact: operator XML/import, IAP and Store approval remain unconfirmed.')
