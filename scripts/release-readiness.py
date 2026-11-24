#!/usr/bin/env python3
import json
from pathlib import Path
root=Path(__file__).resolve().parents[1]
r=json.loads((root/'docs/developer/release-gates.json').read_text())
missing=[key for key,value in r['gates'].items() if value is not True]
print(json.dumps({'productionApproved':r['productionApproved'],'openGates':missing,'ready':not missing and r['productionApproved'] is True},indent=2))
raise SystemExit(0 if not missing and r['productionApproved'] is True else 2)
