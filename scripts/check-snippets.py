#!/usr/bin/env python3
import json,re
from pathlib import Path
root=Path(__file__).resolve().parents[1]/'src/Resources/app/administration/src/module/stpi-bazaraki'
def keys(value,prefix=''):
 result=set()
 for key,item in value.items():
  path=prefix+'.'+key if prefix else key
  if isinstance(item,dict):result.update(keys(item,path))
  else:
   if not isinstance(item,str) or not item.strip():raise SystemExit('Empty snippet: '+path)
   result.add(path)
 return result
sets=[keys(json.loads((root/'snippet'/f'{locale}.json').read_text())) for locale in ['de-DE','en-GB','el-GR']]
if not all(s==sets[0] for s in sets):raise SystemExit('Snippet keys differ across locales')
print(f'{len(sets[0])} translated snippet keys in each of three locales')
