#!/usr/bin/env python3
"""Release gate: include all business services; never narrow scope to turn a failed gate green."""
import argparse
import hashlib
import json
import re
import xml.etree.ElementTree as ET
from pathlib import Path

parser = argparse.ArgumentParser()
parser.add_argument('clover')
parser.add_argument('--minimum', type=float, default=90)
parser.add_argument('--integration', action='append', default=[], help='Repeat for each actual integration coverage artifact; hits are merged by OR')
args = parser.parse_args()
project = Path(__file__).resolve().parents[1]
integration = {}
for artifact in args.integration:
    report = json.loads(Path(artifact).read_text())
    if report.get('status', 'passed') != 'passed':
        raise SystemExit('Integration evidence did not pass: ' + artifact)
    for relative, extra in report['files'].items():
        source = (project / relative).resolve()
        # Validate every supplied file, including files absent from Clover. Never trust
        # a stale/unrelated integration artifact merely because it adds no hits.
        if not relative.startswith('src/') or not source.is_relative_to(project / 'src') or source.suffix != '.php' or not source.is_file():
            raise SystemExit('Invalid integration source: ' + relative)
        if hashlib.sha256(source.read_bytes()).hexdigest() != extra['sha256']:
            raise SystemExit('Integration source mismatch: ' + relative)
        merged = integration.setdefault(relative, {})
        for number, hit in extra['lines'].items():
            if not re.fullmatch(r'[1-9][0-9]*', str(number)) or type(hit) is not int:
                raise SystemExit('Invalid integration line data: ' + relative)
            merged[str(number)] = bool(merged.get(str(number), False) or hit > 0)

root = ET.parse(args.clover).getroot()
covered = total = full_covered = full_total = 0
files = []
for file in root.findall('.//file'):
    name = file.attrib['name'].replace('\\', '/')
    if '/src/' not in name:
        continue
    relative = name.rsplit('/src/', 1)[1]
    extra = integration.get('src/' + relative, {})
    lines = [line for line in file.findall('line') if line.attrib.get('type') == 'stmt']
    hit = sum(int(line.attrib.get('count', '0')) > 0 or extra.get(line.attrib['num'], False) for line in lines)
    full_total += len(lines)
    full_covered += hit
    # Entities/definitions/migrations remain in full-runtime metrics. Every business
    # service, API, controller, queue and lifecycle class remains in the 90% gate.
    if relative.startswith(('Core/Content/', 'Migration/')):
        continue
    total += len(lines)
    covered += hit
    files.append({'file': 'src/' + relative, 'covered': hit, 'statements': len(lines)})
percent = 100 * covered / total if total else 0
print(json.dumps({'scope': 'all business services/controllers/queues and plugin lifecycle; excludes DAL boilerplate and schema migration', 'covered': covered, 'statements': total, 'percent': round(percent, 2), 'evidence': 'unit plus actual integration' if args.integration else 'unit only', 'integrationArtifacts': len(args.integration), 'fullRuntime': {'covered': full_covered, 'statements': full_total, 'percent': round(100 * full_covered / full_total, 2) if full_total else 0}, 'minimum': args.minimum, 'passed': bool(total and percent >= args.minimum), 'files': files}, indent=2))
raise SystemExit(0 if total and percent >= args.minimum else 1)
