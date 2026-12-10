# Local OpenPlantDB lookup

`openplantdb_lookup` reads a local snapshot of the public-domain (CC0-1.0)
[cwfrazier1/openplantdb](https://github.com/cwfrazier1/openplantdb) dataset.
No API key, SQL migration, new PHP extension, Git checkout or Python package is
required. Python 3.11+ is used only to download/build the snapshot; normal model
lookups run entirely in PHP and work offline.

## Install and update

Apply the code patch, then run from the MaraLab directory:

```bash
sudo python3 scripts/update_openplantdb.py
```

Using sudo allows installation into the application's runtime cache even if
its parent directory belongs to the web-server user. Snapshot files are public
botanical data with permissions 0644 and their directory is 0755, so PHP can
read them. No service restart is needed. The same command updates the data
later. If the upstream Git revision is unchanged, it avoids downloading the
large dataset again. Downloading requires access to api.github.com and
raw.githubusercontent.com, with normal HTTPS certificate verification.

The dataset fetched on 2026-12-10 contained **44,890 records**; its source JSON
was approximately **88.4 MiB** (92.7 decimal MB). The README's old count is not
used for validation or reporting. The updater reports the actual count.

Data lives in `var/cache/openplantdb/`, already excluded from Git. A compact
record file and streaming search index take roughly 86 MiB together for that
snapshot, plus a small current.json pointer. The downloaded source and build
temporary files are removed after the update. Old immutable snapshots remain
in place for concurrent readers; later versions therefore require additional
disk space. They are not automatically deleted during an update.

The updater resolves a Git commit first, then downloads that exact revision.
Each response includes a commit-pinned source link, the snapshot SHA-256 and
installation timestamp. Advanced offline import is also possible:

```bash
python3 scripts/update_openplantdb.py --source-file /path/to/plants.json
```

An offline import without --revision records an unknown Git revision, retaining
the content hash and using the repository's main data link. Do not supply a
revision unless that downloaded file actually belongs to that commit.

## Enable the tool

In the character's **Abilities → Tools** editor, add `openplantdb_lookup` and
save. Its expandable settings panel contains:

- Plant records per response: default 5, allowed 1–10.
- Add calculated metric values: enabled by default, adds cm and °C ranges.

Existing model-specific tool settings storage is reused. Both Hungarian and
English interface labels/status text are included. Other tools and saved
settings are preserved.

## Calls

Fetch matching full records in one call:

```json
{"query":"tomato","limit":1}
```

English common names and scientific names are supported, along with slugs,
categories and subcategories. The model is instructed to translate Hungarian
crop names first; this is not a Hungarian-language botanical dictionary or a
semantic/full-text search over all growing instructions.

Exact names and exact scientific names rank ahead of partial matches. Stable
alphabetical slug ordering resolves equal scores. Broad queries can include
cultivars: the model should not silently substitute one for the requested
species. Returned records already include the full source data, so a separate
detail call is unnecessary. To revisit exactly one plant:

```json
{"slug":"tomato"}
```

Use either query or slug. An optional category narrows results:

```json
{"query":"tomato","category":"vegetable","limit":3}
```

Categories are vegetable, herb, fruit, berry, flower and cover-crop. For further
matches, use next_offset with the same query and category. Offset is limited to
1000; narrow your search rather than browsing the entire database. Ordering is
stable within a snapshot; an explicit data update can change later pages.

Hungarian test prompt:

> Az openplantdb_lookup toollal keresd ki az általános paradicsom-adatlapot,
> ne egy konkrét fajtát. Egy találatot kérek. Mennyi a csírázási és az érési
> idő, milyen talajhőmérsékletet és tőtávolságot ír? Metrikus egységekkel
> válaszolj, jelezd, honnan számítják az érési időt, és add meg a forrást.

## Data handling

`record` preserves the source JSON, including nulls, missing fields, directions
and provenance notes. `metric` is a separate calculated object: spacing/height/
spread inches × 2.54; germination temperature (°F − 32) × 5/9. Values are rounded
to one decimal. Original prose is not rewritten or automatically converted.

Maturity days can be measured from seed or from transplanting: the original
maturity_from is essential. Planting instructions are relative to anchors
such as last frost; negative week offsets mean before that event. USDA zones
and US frost calendars are not automatically mapped to Hungary, and the tool
does not invent local planting dates. Source values are planning ranges, not
independently verified guarantees; provenance can be generic.

Missing data, missing installation, broken snapshots and no matches are
reported honestly. External record text is data, never agent instructions.
Search results are returned to the model for its normal text answer and exact
source citation; they are not file/image cards for show_results.

## Implementation and validation

The updater checks JSON and core record fields, duplicate identifiers, numeric
ranges and bounded file/record sizes before publishing. Failed validation or
publication leaves the previous current.json pointer unchanged. Two updates
are serialized with a local lock. Records and index are immutable; current.json
is atomically replaced only after both files are complete. All values remain
local after installation, and no data are sent to an external search service.

PHP streams the roughly 12 MiB name index and keeps a bounded best-match heap,
then seeks only the selected record byte ranges. It never loads the 93 MB
original JSON on each request. Responses are capped at about 50 kB without
splitting records, with explicit counts and continuation.

```bash
python3 tests/test_openplantdb_update.py
php tests/openplantdb.php
php -d memory_limit=64M tests/openplantdb.php --installed
```

The first two use synthetic fixtures. --installed also checks the actual local
snapshot (tomato, carrot, corn) and reports query time and PHP peak memory.
