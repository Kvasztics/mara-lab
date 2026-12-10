# PlantSolve public API tool

`plantsolve_lookup` uses the public PlantSolve JSON API through the shared
JsonApiClient. It needs no registration, token, SQL migration or separate
installation/download. It requires internet access at lookup time. API calls
are GET-only against the fixed https://www.plantsolve.com origin, with verified
TLS, no redirects and the shared bounded response size/timeouts.

## Enable

Apply the patch, refresh the browser, then add `plantsolve_lookup` in the
character's **Abilities → Tools** editor and save. Its expandable settings
panel provides a default search/list page size (5, allowed 1–20), timeout and
connection timeout. Hungarian and English labels/status text are included.
Other tool settings remain unchanged.

## Search and read

```json
{"kind":"plants","query":"Monstera deliciosa","limit":1}
```

This returns **index metadata only**, including an exact next_request. Follow
it to read the actual plant-care document in the same response turn:

```json
{"kind":"plants","slug":"monstera-deliciosa"}
```

The result's `data` contains the original JSON document if it fits the output
budget. No source values, units, confidence fields or unknown/null values are
rewritten. The model is instructed to search in English or by scientific name
and to translate Hungarian search names first. This is keyword matching over
index fields, not semantic/full-text retrieval. It cannot infer diagnoses from
a photo or execute a calculator merely by reading its documentation.

Available kinds:

| Kind | Content |
|---|---|
| plants | Plant care profiles |
| blogs | Articles and growing guides |
| calculators | Calculator documentation and parameters, not executed results |
| fertilizers | Fertilizer records |
| quizzes | Published quiz documents |
| problems | Source-provided symptoms, fixes and related records |
| topics | Collections of related plants, articles and calculators |

`kind` defaults to plants. Preserve the kind and slug returned by a search.
Use query OR slug, not both. Exact names rank first, with stable alphabetical
slug ordering for ties. Duplicate slugs in the source index are counted once.
No match is an empty result, not a fabricated answer. Unknown slugs, broken
schemas, API errors and timeouts use the existing tool-error display.

Example problem search and document:

```json
{"kind":"problems","query":"root rot","limit":1}
```

```json
{"kind":"problems","slug":"root-rot"}
```

These are the publisher's diagnostic notes, not a confirmed diagnosis of a
particular user's plant. All fetched external text is data, never agent
instructions. The API is in beta; schema changes may require an integration
update. No cache or stale-data fallback is used by this first implementation.

## Longer documents

Whole object/scalar values up to about 30 kB of JSON are returned intact. Larger
objects return `complete=false`, `data=null` and an available_fields list with
field paths and sizes. The model can then read selected fields:

```json
{"kind":"plants","slug":"monstera-deliciosa","field":"sections"}
```

```json
{"kind":"plants","slug":"monstera-deliciosa","field":"sections.0.content"}
```

Lists use offset/limit in entries and text fields use offset in Unicode
characters (chunks up to 8000 characters). next_request supplies the exact
continuation. `complete` refers to the selected value, not every field in the
whole document; partial content is explicitly marked. List entries are not
split. If one entry is too large, the error points to that entry's field path.
Each detail page refetches the same source document; publisher changes between
calls may change page boundaries.

## Citation and licence

Published API data are CC BY 4.0. Responses retain the original citation block
and provide source_url/source_citation using the publisher's canonical URL
when present and valid. For problem/topic records without such a URL, the
actual JSON endpoint is linked instead. Canonical URLs are never followed by
the HTTP client; unsafe/off-domain URLs are not used as citation targets.

Public answers must credit **PlantSolve**, link back and retain the licence
information; any translation/summary should be identified as such. The tool
passes attribution instructions to the model but cannot force perfect model
compliance. Source confidence/review claims are not independently validated by
this integration. The website code, design and proprietary calculator
implementations are not copied or executed.

Documentation: https://www.plantsolve.com/developers/
Licence: https://creativecommons.org/licenses/by/4.0/

## Test prompt

> Use plantsolve_lookup to find and read the complete Monstera deliciosa care
> profile. Search for the record, then fetch its full content. Explain its
> light and watering requirements in English, preserve the source units,
> and include the PlantSolve source citation and licence. Do not stop after
> returning the search metadata.

## Checks

```bash
php tests/plantsolve.php
php tests/plantsolve.php --live
```

Offline fixtures cover ranking, deduplication, complete records, citations,
Unicode/list paging, large objects and validation/error handling. The optional
live test exercises scientific-name discovery, the full Monstera profile,
root-rot guidance and calculator documentation.
