"""Bounded stdio adapter for the installed edge-tts SDK; no daemon or model weights."""
import asyncio
import base64
import json
import re
import sys


def parameters(data):
    voice = data.get('voice', '')
    if not isinstance(voice, str) or not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9:_-]{1,127}', voice):
        raise ValueError('voice')
    result = {'voice': voice}
    for key, low, high, default in [('rate', .5, 2, 1), ('pitch', -50, 50, 0), ('volume', 0, 1, 1)]:
        value = data.get(key, default)
        if isinstance(value, bool) or not isinstance(value, (int, float)) or not low <= value <= high:
            raise ValueError(key)
        result[key] = value
    return result


async def execute(data, sdk):
    if data.get('action') == 'voices':
        rows = await sdk.list_voices()
        result = []
        for row in rows[:2000]:
            name, locale = row.get('ShortName', ''), row.get('Locale', '')
            if re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9:_-]{1,127}', name) and re.fullmatch(r'[A-Za-z0-9-]{2,64}', locale):
                result.append({'name': name, 'language': locale, 'gender': str(row.get('Gender', ''))[:20]})
        if not result:
            raise ValueError('empty catalogue')
        return {'success': True, 'voices': result}
    if data.get('action') != 'speak':
        raise ValueError('action')
    config = parameters(data.get('parameters', {}))
    text = data.get('text')
    if not isinstance(text, str) or not text.strip() or len(text) > 2000:
        raise ValueError('text')
    stream = sdk.Communicate(text, config['voice'], rate=f"{round((config['rate']-1)*100):+d}%",
                             volume=f"{round((config['volume']-1)*100):+d}%", pitch=f"{round(config['pitch']):+d}Hz")
    audio = bytearray()
    async for chunk in stream.stream():
        if chunk.get('type') == 'audio':
            audio.extend(chunk['data'])
            if len(audio) > 8 * 1024 * 1024:
                raise ValueError('audio limit')
    if not audio:
        raise ValueError('empty audio')
    # Edge streams MPEG frames without ID3; add an empty standard ID3v2.3 header.
    if not audio.startswith(b'ID3'):
        if len(audio) < 4 or audio[0] != 255 or audio[1] & 224 != 224:
            raise ValueError('audio format')
        audio = b'ID3\x03\x00\x00\x00\x00\x00\x00' + audio
    return {'success': True, 'audio': base64.b64encode(audio).decode('ascii')}


def main():
    try:
        raw = sys.stdin.buffer.read(16385)
        if len(raw) > 16384:
            raise ValueError('input limit')
        data = json.loads(raw)
        if not isinstance(data, dict):
            raise ValueError('request')
        import edge_tts
        result = asyncio.run(asyncio.wait_for(execute(data, edge_tts), timeout=55))
    except ImportError:
        result = {'success': False, 'error': 'EDGE_TTS_INSTALL'}
    except Exception:
        # Do not log user text, service bodies or credentials.
        result = {'success': False, 'error': 'EDGE_TTS_FAILED'}
    print(json.dumps(result, ensure_ascii=False))


if __name__ == '__main__':
    main()
