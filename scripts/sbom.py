#!/usr/bin/env python3
import json,uuid
from pathlib import Path
root=Path(__file__).resolve().parents[1];meta=json.loads((root/'composer.json').read_text());components=[]
components.append({'type':'application','name':'StPiBazarakiIntegration','version':meta['version'],'purl':'pkg:composer/'+meta['name']+'@'+meta['version'],'licenses':[{'license':{'name':'proprietary draft'}}]})
lock=root/'dev/tools/composer.lock'
if lock.exists():
 for package in json.loads(lock.read_text()).get('packages',[]):
  components.append({'type':'library','name':package['name'],'version':package['version'],'scope':'excluded','purl':'pkg:composer/'+package['name']+'@'+package['version'],'licenses':[{'license':{'name':x}} for x in package.get('license',[])]})
for name,version in meta['require'].items():
 if name.startswith('shopware/'):
  components.append({'type':'framework','name':name,'version':version,'scope':'required','purl':'pkg:composer/'+name+'@'+version,'properties':[{'name':'stpi:delivery','value':'provided by merchant Shopware installation, not bundled'}]})
sbom={'bomFormat':'CycloneDX','specVersion':'1.6','version':1,'components':components}
path=root/'docs/security/sbom.cdx.json';path.write_text(json.dumps(sbom,indent=2)+'\n');print('SBOM:',len(components),'components; developer tools are not runtime-bundled.')
