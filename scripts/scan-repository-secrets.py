#!/usr/bin/env python3
"""Scan exactly Git-visible files, excluding ignored downloaded dependencies and private fixtures."""
import os,subprocess,tempfile,shutil
from pathlib import Path
root=Path(__file__).resolve().parents[1]
paths=subprocess.check_output(['git','ls-files','--cached','--others','--exclude-standard','-z'],cwd=root).split(b'\0')
report=root/'artifacts/gitleaks.json';report.parent.mkdir(exist_ok=True)
with tempfile.TemporaryDirectory(prefix='bazaraki-source-scan-') as tmp:
 for raw in set(paths):
  if not raw:continue
  relative=Path(os.fsdecode(raw));source=root/relative
  if not source.is_file():continue
  if source.is_symlink() or '..' in relative.parts:raise SystemExit('Unexpected source symlink/path')
  target=Path(tmp)/relative;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(source,target)
 command=[os.environ.get('GITLEAKS_BIN','gitleaks'),'dir',tmp,'--no-banner','--redact','--report-format','json','--report-path',str(report)]
 raise SystemExit(subprocess.run(command,cwd=root).returncode)
