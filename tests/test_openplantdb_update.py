"""Atomic publication tests; no network or optional Python packages required."""
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('openplantdb_update', Path(__file__).resolve().parents[1] / 'scripts/update_openplantdb.py')
updater = importlib.util.module_from_spec(spec)
spec.loader.exec_module(updater)


def plant(slug='tomato', name='Tomato'):
    return dict(slug=slug, common_name=name, scientific_name='Solanum lycopersicum', category='vegetable',
                subcategory='fruiting', season='warm', usda_zones=dict(min=3, max=11),
                directions='Plant after local frost.', spacing_in=dict(min=24, max=36),
                germination_soil_temp_f=dict(min=70, max=85), sources=['Test fixture'])


class SnapshotTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = Path(self.temp.name)
        self.source = self.root / 'plants.json'
        self.destination = self.root / 'cache'

    def tearDown(self):
        self.temp.cleanup()

    def build(self, rows):
        self.source.write_text(json.dumps(rows, ensure_ascii=False))
        return updater.build_snapshot(self.source, self.destination, 'a' * 40)

    def test_seek_positions_and_utf8(self):
        m = self.build([plant(), plant('guabiyú', 'Guabiyú')])
        entries = [json.loads(line) for line in (self.destination / m['index_file']).read_text().splitlines()]
        with (self.destination / m['records_file']).open('rb') as handle:
            for e in entries:
                handle.seek(e['offset'])
                self.assertEqual(json.loads(handle.read(e['length']))['slug'], e['slug'])
        self.assertIn('/blob/' + 'a' * 40 + '/', m['source_url'])
        self.assertEqual(m['record_count'], 2)
        self.assertEqual(m['categories'], {'vegetable': 2})

    def test_invalid_update_keeps_previous(self):
        self.build([plant()])
        previous = (self.destination / 'current.json').read_bytes()
        for bad in ([plant(), plant()], [plant() | {'spacing_in': {'min': 5, 'max': 1}}], [], [plant() | {'directions': None}]):
            with self.assertRaises(ValueError):
                self.build(bad)
            self.assertEqual((self.destination / 'current.json').read_bytes(), previous)
        self.source.write_text('broken JSON')
        with self.assertRaises(ValueError):
            updater.build_snapshot(self.source, self.destination)
        self.assertEqual((self.destination / 'current.json').read_bytes(), previous)

    def test_nulls_and_missing_fields_preserved(self):
        m = self.build([plant() | {'germination_soil_temp_f': None}])
        raw = json.loads((self.destination / m['records_file']).read_text())
        self.assertIsNone(raw['germination_soil_temp_f'])
        self.assertNotIn('days_to_germination', raw)

    def test_new_snapshot_keeps_old_records_for_readers(self):
        old = self.build([plant()])
        new = self.build([plant('carrot', 'Carrot')])
        self.assertNotEqual(old['snapshot_sha256'], new['snapshot_sha256'])
        self.assertTrue((self.destination / old['records_file']).exists())
        self.assertEqual(json.loads((self.destination / 'current.json').read_text())['snapshot_sha256'], new['snapshot_sha256'])

    def test_download_size_limit(self):
        self.source.write_bytes(b'12345')
        with patch.object(updater.urllib.request, 'urlopen', return_value=self.source.open('rb')):
            with self.assertRaisesRegex(ValueError, 'size limit'):
                updater.download('https://example.invalid', self.root / 'download', maximum=3)

    def test_publish_failure_does_not_replace_pointer(self):
        self.build([plant()])
        previous = (self.destination / 'current.json').read_bytes()
        self.source.write_text(json.dumps([plant('carrot', 'Carrot')]))
        real_replace = updater.os.replace
        def fail_pointer(src, dst):
            if Path(dst).name == 'current.json':
                raise OSError('simulated publish failure')
            return real_replace(src, dst)
        with patch.object(updater.os, 'replace', side_effect=fail_pointer):
            with self.assertRaises(OSError):
                updater.build_snapshot(self.source, self.destination)
        self.assertEqual((self.destination / 'current.json').read_bytes(), previous)


if __name__ == '__main__':
    unittest.main()
