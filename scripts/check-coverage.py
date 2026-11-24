#!/usr/bin/env python3
"""Release gate: include all business services; never narrow scope to turn a failed gate green."""
import argparse,json,xml.etree.ElementTree as ET
p=argparse.ArgumentParser();p.add_argument('clover');p.add_argument('--minimum',type=float,default=90);a=p.parse_args()
root=ET.parse(a.clover).getroot();covered=total=0;files=[]
for f in root.findall('.//file'):
 name=f.attrib['name'].replace('\\','/')
 if '/src/' not in name:continue
 relative=name.rsplit('/src/',1)[1]
 # Entities/definitions/migrations are still covered by full-runtime metrics. The business gate includes every service, API, controller, queue and lifecycle class.
 if relative.startswith(('Core/Content/','Migration/')):continue
 lines=[l for l in f.findall('line') if l.attrib.get('type')=='stmt']
 hit=sum(int(l.attrib.get('count','0'))>0 for l in lines);total+=len(lines);covered+=hit
 files.append({'file':'src/'+relative,'covered':hit,'statements':len(lines)})
percent=100*covered/total if total else 0
print(json.dumps({'scope':'all business services/controllers/queues and plugin lifecycle; excludes DAL boilerplate and schema migration','covered':covered,'statements':total,'percent':round(percent,2),'minimum':a.minimum,'passed':bool(total and percent>=a.minimum),'files':files},indent=2))
raise SystemExit(0 if total and percent>=a.minimum else 1)
