#!/usr/bin/env python3
"""Monitor only explicitly allowed official documentation; never collects advertisements."""
import argparse,hashlib,json,re,subprocess,urllib.request
from datetime import datetime,timezone
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
SOURCES=[
 'https://www.bazaraki.com/business-xml-guide/',
 'https://pro.bazaraki.com/',
 'https://www.bazaraki.com/about/rules/',
 'https://developer.shopware.com/docs/guides/plugins/plugins/in-app-purchases.html',
 'https://developer.shopware.com/docs/concepts/framework/in-app-purchases.html',
 'https://developer.shopware.com/docs/guides/development/testing/store/quality-guidelines.html',
 'https://api.github.com/repos/shopware/shopware/releases/latest',
 'https://www.php.net/releases/index.php?json&version=8.4',
 'https://symfony.com/releases/7.4.json',
]
parser=argparse.ArgumentParser();parser.add_argument('--record',action='store_true');parser.add_argument('--issues',action='store_true');args=parser.parse_args()
baseline=ROOT/'docs/api/monitor-baseline.json';old=json.loads(baseline.read_text()) if baseline.exists() else {};current={};changed=[]
for url in SOURCES:
 try:
  request=urllib.request.Request(url,headers={'User-Agent':'StPiBazarakiIntegration-DocumentationMonitor/1.0'})
  with urllib.request.urlopen(request,timeout=25) as response:
   data=response.read(2_000_001)
   if len(data)>2_000_000:raise ValueError('Documentation size limit exceeded')
   text=data.decode('utf-8','replace')
   text=re.sub(r'<(script|style)\b.*?</\1>','',text,flags=re.S|re.I)
   text=re.sub(r'<[^>]*>',' ',text);text=re.sub(r'\s+',' ',text).strip()
   current[url]={'status':response.status,'sha256':hashlib.sha256(text.encode()).hexdigest()}
 except Exception as error:
  current[url]={'status':'unavailable','errorType':type(error).__name__}
 if old.get(url)!=current[url]:changed.append(url)
if args.record:
 baseline.write_text(json.dumps(current,indent=2)+'\n');print('Recorded official documentation observations; no production behavior changed.')
else:
 for url in changed:
  marker='stpi-doc-'+hashlib.sha256((url+json.dumps(current[url],sort_keys=True)).encode()).hexdigest()[:24]
  print('Documentation review required:',url,current[url])
  if args.issues:
   existing=subprocess.run(['gh','issue','list','--state','all','--search',marker,'--json','number'],check=True,capture_output=True,text=True)
   if json.loads(existing.stdout):continue
   body=f'Official source changed or became unavailable.\n\nSource: {url}\nObservation: {json.dumps(current[url])}\nChecked: {datetime.now(timezone.utc).isoformat()}\n\nReview the contract, rights and affected tests manually. No feed, price, licence or production configuration has been changed.\n\nMarker: {marker}'
   subprocess.run(['gh','issue','create','--title','Review official integration documentation change','--body',body],check=True)
 if not changed:print('No changes relative to the reviewed observations.')
