#!/usr/bin/env python3
"""Build an atomic, offline OpenPlantDB search snapshot (Python stdlib only)."""
import argparse
import collections
import datetime as dt
import fcntl
import hashlib
import json
import math
import os
from pathlib import Path
import re
import tempfile
import urllib.error
import urllib.request

REPO = 'cwfrazier1/openplantdb'
MAX_DOWNLOAD = 128 * 1024 * 1024
FORMAT = 1


def download(url, target, maximum=MAX_DOWNLOAD):
    request = urllib.request.Request(url, headers={'User-Agent': 'MaraLab-OpenPlantDB/1.0', 'Accept': 'application/json'})
    with urllib.request.urlopen(request, timeout=60) as response, open(target, 'wb') as out:
        total = 0
        while chunk := response.read(256 * 1024):
            total += len(chunk)
            if total > maximum:
                raise ValueError('Download exceeds the size limit; previous snapshot is unchanged')
            out.write(chunk)
    return total


def encode(value):
    return json.dumps(value, ensure_ascii=False, allow_nan=False, separators=(',', ':')).encode('utf-8')


def validate_record(row, seen):
    if not isinstance(row, dict):
        raise ValueError('Every plant must be a JSON object')
    for key in ('slug', 'common_name', 'scientific_name', 'category', 'directions'):
        value = row.get(key)
        if not isinstance(value, str) or not value.strip() or len(value) > (16000 if key == 'directions' else 1024):
            raise ValueError('Invalid plant field: ' + key)
        if any(ord(c) < 32 for c in value) and key != 'directions':
            raise ValueError('Control character in plant field: ' + key)
    if len(row['slug']) > 256 or row['slug'] in seen:
        raise ValueError('Duplicate or oversized plant slug: ' + row['slug'])
    seen.add(row['slug'])
    for key in ('days_to_germination', 'days_to_maturity', 'germination_soil_temp_f', 'spacing_in', 'height_in', 'spread_in', 'usda_zones'):
        value = row.get(key)
        # The published dataset has both missing values and whole-field nulls.
        if value is None:
            continue
        if not isinstance(value, dict):
            raise ValueError('Invalid range: ' + key)
        for bound in ('min', 'max'):
            number = value.get(bound)
            if number is not None and (isinstance(number, bool) or not isinstance(number, (int, float)) or not math.isfinite(number)):
                raise ValueError('Invalid numeric bound: ' + key)
        if value.get('min') is not None and value.get('max') is not None and value['min'] > value['max']:
            raise ValueError('Reversed range: ' + key)


def build_snapshot(source, destination, revision=None):
    """Publish current.json only after the complete dataset and index are validated."""
    source, destination = Path(source), Path(destination)
    if source.stat().st_size > MAX_DOWNLOAD:
        raise ValueError('Source exceeds the download size limit')
    with source.open('rb') as handle:
        digest = hashlib.file_digest(handle, 'sha256').hexdigest()
    with source.open(encoding='utf-8') as handle:
        rows = json.load(handle)
    if not isinstance(rows, list) or not rows or len(rows) > 250000:
        raise ValueError('Expected a non-empty plant list (maximum 250000 records)')
    if revision is not None and not re.fullmatch(r'[0-9a-f]{40}', revision):
        raise ValueError('Revision must be a full Git commit SHA')
    destination.mkdir(parents=True, exist_ok=True)
    # These are public botanical data, readable by PHP even with a restrictive CLI umask.
    destination.chmod(0o755)
    names = {'records_file': 'records-' + digest + '.jsonl', 'index_file': 'index-' + digest + '.jsonl'}
    seen, categories = set(), collections.Counter()
    with tempfile.TemporaryDirectory(prefix='.build-', dir=destination) as temp:
        stage = Path(temp)
        with (stage / names['records_file']).open('wb') as records, (stage / names['index_file']).open('wb') as index:
            for row in rows:
                validate_record(row, seen)
                raw = encode(row) + b'\n'
                if len(raw) > 65536:
                    raise ValueError('Oversized plant record: ' + row['slug'])
                entry = {k: row.get(k) for k in ('slug', 'common_name', 'scientific_name', 'category', 'subcategory', 'season', 'usda_zones')}
                entry.update(offset=records.tell(), length=len(raw))
                index_raw = encode(entry) + b'\n'
                if len(index_raw) > 16384:
                    raise ValueError('Oversized search index entry')
                index.write(index_raw)
                records.write(raw)
                categories[row['category']] += 1
            for handle in (records, index):
                handle.flush()
                os.fsync(handle.fileno())
        manifest = dict(format_version=FORMAT, snapshot_sha256=digest, source_revision=revision,
                        source_url=f'https://github.com/{REPO}/blob/{revision or "main"}/data/plants.json',
                        license='CC0-1.0', updated_at=dt.datetime.now(dt.timezone.utc).isoformat(),
                        record_count=len(rows), categories=dict(sorted(categories.items())), **names)
        for field in ('records_file', 'index_file'):
            filename = names[field]
            (stage / filename).chmod(0o644)
            manifest[field.replace('_file', '_bytes')] = (stage / filename).stat().st_size
            # Identical immutable snapshot files are left in place for concurrent readers.
            if not (destination / filename).exists():
                os.replace(stage / filename, destination / filename)
            else:
                with (destination / filename).open('rb') as old, (stage / filename).open('rb') as new:
                    if hashlib.file_digest(old, 'sha256').digest() != hashlib.file_digest(new, 'sha256').digest():
                        raise ValueError('Existing snapshot is corrupted; move it aside before updating')
        pointer = stage / 'current.json'
        pointer.write_bytes(encode(manifest) + b'\n')
        pointer.chmod(0o644)
        with pointer.open('rb') as handle:
            os.fsync(handle.fileno())
        os.replace(pointer, destination / 'current.json')
    return manifest


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--data-dir', type=Path, default=Path(__file__).resolve().parents[1] / 'var/cache/openplantdb')
    parser.add_argument('--source-file', type=Path, help='Build from an already downloaded JSON file, without network')
    parser.add_argument('--revision', help='Optional full Git commit SHA to download')
    parser.add_argument('--force', action='store_true', help='Rebuild even if the same revision is already installed')
    args = parser.parse_args(argv)
    args.data_dir.mkdir(parents=True, exist_ok=True)
    with (args.data_dir / '.update.lock').open('a') as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise ValueError('Another OpenPlantDB update is already running')
        if args.source_file:
            manifest = build_snapshot(args.source_file, args.data_dir, args.revision)
        else:
            with tempfile.TemporaryDirectory(prefix='.download-', dir=args.data_dir) as temp:
                temp = Path(temp)
                revision = args.revision
                if revision is None:
                    download(f'https://api.github.com/repos/{REPO}/commits/main', temp / 'commit.json', 2 * 1024 * 1024)
                    revision = json.loads((temp / 'commit.json').read_text())['sha']
                if not isinstance(revision, str) or not re.fullmatch(r'[0-9a-f]{40}', revision):
                    raise ValueError('Invalid upstream revision')
                pointer = args.data_dir / 'current.json'
                if pointer.exists() and not args.force:
                    current = json.loads(pointer.read_text())
                    if current.get('source_revision') == revision and current.get('format_version') == FORMAT:
                        if all((args.data_dir / current[k]).is_file() and (args.data_dir / current[k]).stat().st_size == current.get(k.replace('_file', '_bytes')) for k in ('records_file', 'index_file')):
                            print(f'OpenPlantDB already current: {current["record_count"]} plants ({revision[:12]})')
                            return
                print('Downloading OpenPlantDB snapshot ' + revision[:12] + '…', flush=True)
                size = download(f'https://raw.githubusercontent.com/{REPO}/{revision}/data/plants.json', temp / 'plants.json')
                print(f'Building local search index ({size / 1024 / 1024:.1f} MiB source)…', flush=True)
                manifest = build_snapshot(temp / 'plants.json', args.data_dir, revision)
        print(f'OpenPlantDB ready: {manifest["record_count"]} plants. Data directory: {args.data_dir}')


if __name__ == '__main__':
    try:
        main()
    except (OSError, ValueError, KeyError) as error:
        raise SystemExit('OpenPlantDB update failed: ' + str(error))
