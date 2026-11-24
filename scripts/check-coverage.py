#!/usr/bin/env python3
"""Release gate: include all business services; never narrow scope to turn a failed gate green."""
import argparse,json,hashlib,xml.etree.ElementTree as ET
from pathlib import Path
p=argparse.ArgumentParser();p.add_argument('clover');p.add_argument('--minimum',type=float,default=90);p.add_argument('--integration');a=p.parse_args()
integration=json.loads(Path(a.integration).read_text())['files'] if a.integration else {}
project=Path(__file__).resolve().parents[1]
root=ET.parse(a.clover).getroot();covered=total=full_covered=full_total=0;files=[]
for f in root.findall('.//file'):
 name=f.attrib['name'].replace('\\','/')
 if '/src/' not in name:continue
 relative=name.rsplit('/src/',1)[1]
 extra=integration.get('src/'+relative,{})
 if extra and hashlib.sha256((project/'src'/relative).read_bytes()).hexdigest()!=extra['sha256']:raise SystemExit('Integration source mismatch: '+relative)
 lines=[l for l in f.findall('line') if l.attrib.get('type')=='stmt']
 hit=sum(int(l.attrib.get('count','0'))>0 or int(extra.get('lines',{}).get(l.attrib['num'],0))>0 for l in lines)
 full_total+=len(lines);full_covered+=hit
 # Entities/definitions/migrations are still covered by full-runtime metrics. The business gate includes every service, API, controller, queue and lifecycle class.
 if relative.startswith(('Core/Content/','Migration/')):continue
 total+=len(lines);covered+=hit
 files.append({'file':'src/'+relative,'covered':hit,'statements':len(lines)})
percent=100*covered/total if total else 0
print(json.dumps({'scope':'all business services/controllers/queues and plugin lifecycle; excludes DAL boilerplate and schema migration','covered':covered,'statements':total,'percent':round(percent,2),'evidence':'unit plus actual integration' if a.integration else 'unit only','fullRuntime':{'covered':full_covered,'statements':full_total,'percent':round(100*full_covered/full_total,2) if full_total else 0},'minimum':a.minimum,'passed':bool(total and percent>=a.minimum),'files':files},indent=2))
raise SystemExit(0 if total and percent>=a.minimum else 1)
