"""No network: exercise the production worker against a fake SDK stream."""
import asyncio
import base64
import importlib.util
from pathlib import Path
import unittest

path = Path(__file__).resolve().parents[1] / 'scripts/edge_speech.py'
spec = importlib.util.spec_from_file_location('mara_edge_worker', path)
worker = importlib.util.module_from_spec(spec)
spec.loader.exec_module(worker)


class SDK:
    received = None

    @staticmethod
    async def list_voices():
        return [{'ShortName': 'hu-HU-NoemiNeural', 'Locale': 'hu-HU', 'Gender': 'Female'},
                {'ShortName': '../../bad', 'Locale': 'hu-HU'}]

    class Communicate:
        def __init__(self, text, voice, **options):
            SDK.received = (text, voice, options)

        async def stream(self):
            yield {'type': 'metadata', 'data': 'ignored'}
            yield {'type': 'audio', 'data': b'\xff\xfb\x90\x00' + b'\0' * 40}


class EdgeTests(unittest.TestCase):
    def test_catalogue_and_audio(self):
        voices = asyncio.run(worker.execute({'action': 'voices'}, SDK))['voices']
        self.assertEqual(len(voices), 1)
        self.assertEqual(voices[0]['gender'], 'Female')
        result = asyncio.run(worker.execute({'action': 'speak', 'text': 'Szia!', 'parameters':
                                           {'voice': 'hu-HU-NoemiNeural', 'rate': .8, 'pitch': 4, 'volume': .7}}, SDK))
        self.assertTrue(base64.b64decode(result['audio']).startswith(b'ID3\x03'))
        self.assertEqual(SDK.received, ('Szia!', 'hu-HU-NoemiNeural', {'rate': '-20%', 'pitch': '+4Hz', 'volume': '-30%'}))

    def test_invalid_input(self):
        for data in [{'voice': '../../file'}, {'voice': 'hu-HU-X', 'rate': True},
                     {'voice': 'hu-HU-X', 'pitch': 90}, {'voice': 'hu-HU-X', 'volume': -1}]:
            with self.assertRaises(ValueError):
                worker.parameters(data)
        with self.assertRaises(ValueError):
            asyncio.run(worker.execute({'action': 'speak', 'text': 'x' * 2001,
                                        'parameters': {'voice': 'hu-HU-NoemiNeural'}}, SDK))


if __name__ == '__main__':
    unittest.main()
