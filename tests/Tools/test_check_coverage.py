"""Exercise the release gate as a command, including independently collected reports."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest

PROJECT = Path(__file__).resolve().parents[2]
CHECKER = PROJECT / 'scripts/check-coverage.py'
SOURCE = 'src/Feed/AtomicFeedStore.php'
OTHER = 'src/StPiBazarakiIntegration.php'


class CoverageEvidenceTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='stpi-bz-coverage-gate-')
        self.addCleanup(self.temp.cleanup)
        self.directory = Path(self.temp.name)
        self.clover = self.directory / 'unit.xml'
        self.clover.write_text('<coverage><project><file name="/native/plugin/' + SOURCE + '">'
                               '<line num="10" type="stmt" count="0"/>'
                               '<line num="11" type="stmt" count="0"/>'
                               '<line num="12" type="stmt" count="1"/>'
                               '</file></project></coverage>')

    def report(self, name, lines, source=SOURCE, sha=None, status='passed'):
        path = self.directory / name
        path.write_text(json.dumps({'status': status, 'files': {source: {
            'sha256': sha or hashlib.sha256((PROJECT / source).read_bytes()).hexdigest(),
            'lines': lines,
        }}}))
        return path

    def check(self, *reports):
        command = [sys.executable, str(CHECKER), str(self.clover)]
        for report in reports:
            command.extend(['--integration', str(report)])
        return subprocess.run(command, check=False, capture_output=True, text=True)

    def test_independent_reports_merge_by_or_and_duplicate_hits_do_not_inflate(self):
        first = self.report('first.json', {'10': 1, '11': -1, '12': 0})
        second = self.report('second.json', {'10': 0, '11': 1, '12': -2})
        result = self.check(first, second, first)
        self.assertEqual(0, result.returncode, result.stderr)
        report = json.loads(result.stdout)
        self.assertEqual(3, report['covered'])
        self.assertEqual(3, report['statements'])
        self.assertEqual(100.0, report['percent'])
        self.assertEqual(90, report['minimum'])
        self.assertEqual(3, report['integrationArtifacts'])

    def test_missing_hits_keep_the_unchanged_ninety_percent_gate_red(self):
        result = self.check(self.report('partial.json', {'10': 1}))
        self.assertEqual(1, result.returncode)
        report = json.loads(result.stdout)
        self.assertFalse(report['passed'])
        self.assertEqual(90, report['minimum'])
        self.assertEqual(66.67, report['percent'])

    def test_hash_is_checked_even_for_source_absent_from_clover(self):
        result = self.check(self.report('stale.json', {'1': 1}, source=OTHER, sha='0' * 64))
        self.assertNotEqual(0, result.returncode)
        self.assertIn('Integration source mismatch: ' + OTHER, result.stderr)

    def test_each_report_is_validated_even_if_an_earlier_one_would_pass(self):
        good = self.report('good.json', {'10': 1, '11': 1})
        bad = self.report('bad.json', {'10': 1}, sha='0' * 64)
        result = self.check(good, bad)
        self.assertNotEqual(0, result.returncode)
        self.assertIn('Integration source mismatch', result.stderr)

    def test_failed_integration_cannot_contribute_hits(self):
        result = self.check(self.report('failed.json', {'10': 1, '11': 1}, status='failed'))
        self.assertNotEqual(0, result.returncode)
        self.assertIn('Integration evidence did not pass', result.stderr)

    def test_untrusted_source_path_is_rejected(self):
        result = self.check(self.report('outside.json', {'10': 1}, source='src/../composer.json', sha='0' * 64))
        self.assertNotEqual(0, result.returncode)
        self.assertIn('Invalid integration source', result.stderr)

    def test_invalid_line_metadata_is_rejected_instead_of_coerced(self):
        for index, lines in enumerate([{'0': 1}, {'-1': 1}, {'10': '1'}, {'10': True}]):
            with self.subTest(lines=lines):
                result = self.check(self.report(f'invalid-{index}.json', lines))
                self.assertNotEqual(0, result.returncode)
                self.assertIn('Invalid integration line data', result.stderr)


if __name__ == '__main__':
    unittest.main()
