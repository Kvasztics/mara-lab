# Trefle botanical lookup

`trefle_lookup` provides read-only searches and detailed botanical records from
https://trefle.io. It requires the user's personal Trefle access token and an
internet connection. It reuses existing model_tool_settings storage; no SQL
migration or new PHP/Python package is needed.

## Setup

1. Register at https://trefle.io, confirm the email address and obtain an access
   token, as described in https://docs.trefle.io/docs/guides/getting-started/.
2. Apply this patch, hard-refresh the browser, then add `trefle_lookup` under the
   character's **Abilities → Tools** and save.
3. Click the tool chip and enter the token in its password field. Save again.

The panel also controls search page size (default 5, allowed 1–20), timeout and
connection timeout. Interface labels and runtime status are available in
Hungarian and English.

On reopening the editor the stored token is NOT sent back in HTML or editor
JSON. A placeholder indicates that a token is saved. Leave the password field
empty to keep it; enter a new value to replace it. The separate delete checkbox
explicitly removes it. Ordinary setting changes, removing/re-adding a tool chip
and blank fields must not accidentally erase it.

## Credential handling

The model's function schema contains no token parameter. Tool execution obtains
the credential from server-side settings and sends it only to the fixed HTTPS
Trefle origin, using the documented query-token authentication. The HTTP client
does not follow redirects, log raw URLs or echo upstream error bodies. Neither
the request with its token nor saved settings are included in tool results.

Response links/fields/text are recursively stripped of credential keys, query
tokens and echoed secret literals before reaching the model or tool log. Public
source citations contain no token. Authentication/rate/network errors use
controlled messages without the raw response or previous private exception.
Only public rate-limit headers are exposed. A 429 stops with retry guidance;
there is no automatic retry loop.

The token is stored in the existing application database setting, not encrypted
by this patch. Database administrators/backups can access it. It is not stored
in tools.json, the model's prompt/parameters or tracked source files. Normal
application authentication/ownership rules remain in force.

## Search and detail

```json
{"query":"Solanum lycopersicum","limit":1}
```

The default kind is species. Search results are lightweight metadata. Follow
records[].next_request for a detailed species record:

```json
{"kind":"species","slug":"solanum-lycopersicum"}
```

Search in English or with scientific names; the model is instructed to translate
Hungarian names first. Query and slug are mutually exclusive. Numeric identifiers
may be passed as a slug string, but prefer the exact returned slug.

Trefle's plants collection/search rows describe each plant's main species: the
row ID and links.self can identify the species rather than the plant. This tool
therefore generates a species next_request and, when links.plant is present, a
separate plant_request for plant-only fields such as vegetable/observations.
It never treats the species ID as a plant ID.

Optional simple filters are supported on searches/collections:

```json
{"filters":{"family":"Solanaceae","edible":true},"limit":5}
```

Supported keys are common_name, scientific_name, family_common_name, family,
genus, rank, edible and vegetable. Values are strings or booleans. Advanced
range/order filters and arbitrary endpoints are not exposed by this version.
Filtered list rows can omit the filtered attribute: fetch detail before making
a claim about a returned plant. Missing/null values are unknown, not zero or
false; an upstream edible flag is not an independent safety assessment.

Search pagination is native API page/per_page pagination. Use next_request; the
credential-free continuation carries the query, filters, kind, page and limit.
The client never follows response pagination URLs to another host. A search
page larger than its output budget is rejected with a smaller-limit hint rather
than silently dropping records.

## Large records

Detail objects fitting roughly 30 kB of JSON are returned in full. Larger
objects return complete=false and available_fields (paths/types/sizes), without
pretending that their content was read. Request selected field paths:

```json
{"kind":"species","slug":"solanum-lycopersicum","field":"growth"}
```

```json
{"kind":"species","slug":"solanum-lycopersicum","field":"images.leaf","limit":5}
```

Detail arrays use local offset/limit in entries; long text fields use Unicode
character offsets and chunks up to 8000 characters. Follow next_request. Native
API page is for search, while offset is for a detail field. Source data are
refetched for each detail request; publisher changes can alter page boundaries.
Original units, ranges, provenance and null values are preserved except for
credential redaction. Source URLs intentionally omit credentials and may need
authentication if opened directly. No anonymous public page URLs are invented.

## Multi-field selection and nested plant data

Read several attributes in one HTTP call:

```json
{"kind":"species","slug":"solanum-lycopersicum","fields":["scientific_name","family","genus","growth","distribution"]}
```

Legacy model calls such as `"field":"growth,distribution"` are accepted as the
same multi-field selection. Use fields OR field, not both; at most ten distinct
paths are allowed. Each path is validated, and bulk calls use offset=0. One-item
fields arrays also return a field map, whereas a single field string retains
the existing single-value/pagination response shape.

For kind=plants, species attributes can be nested under main_species. Exact
root paths always win (even explicit null). If a requested path does not exist
at root, the tool checks the exact main_species-prefixed path. It performs no
semantic guessing. Every returned value identifies its real source_path; an
explicit main_species.growth path also works. Species responses do not receive
this plant-specific fallback.

Multi-field responses contain data keyed by requested path and field_status
with found, complete and source_path. Missing paths are reported in
missing_fields with found=false and null data. A field exceeding the combined
output budget is not silently dropped or summarized: its status gives an
individual next_request. complete means that all requested values were found
and returned fully, not that the whole taxon document is complete. A found null
is an unknown source value, not evidence of a characteristic.

Large root documents additionally return a bounded overview of actually read
taxonomy/growth/distribution values (up to roughly 12 kB), overview_source_paths
and any omitted oversized overview paths. The original root data remains null
and complete=false. available_fields continues to list only names/types/sizes,
not their contents. A suggested_request shows how to retrieve the useful fields
in one call. Models are explicitly told not to claim retrieval from field names
alone. This improves guidance but cannot force the model to report faithfully.

## Encoded field arrays and combined name requests

The provider schema still asks for a real array in fields. For compatibility
with local models that serialize arrays twice, a string containing a valid
JSON array is decoded once, then subjected to the same count/path/type checks.
Malformed JSON, JSON objects/scalars, nested or non-string field items remain
errors. No eval or heuristic JSON repair is used.

A query can now carry fields (or field) without failing before search. These
paths stay local, are not sent as unsupported upstream API filters, and are
preserved in each candidate's next_request and further search-page requests.

For a complete first search page (no next link, integer meta.total not greater
than returned rows), one unique exact scientific/common name or slug match is
followed automatically to its detail record. Name comparison is case-insensitive
and treats punctuation/hyphens as spaces. This uses at most two API calls: one
search and one detail; there is no recursive search/retry loop. The result
includes search_resolution with the selection rule, selected identity and the
credential-free search URL. For plants, the actual plant link identity is used.

Ambiguous, incomplete or inexact search results remain metadata candidates;
the tool does not guess. Requested paths are retained for the model's follow-up.
A zero-match response remains empty. A unique match is only selected within a
complete API result set, not just because it happened to be first on a page.

## Documented meanings and presentation metadata

Source values stay unchanged. `field_meanings` is a separate, bounded dictionary
for attributes actually present in returned detail data or an actual overview.
The definition source/date is supplied in field_meaning_source (Trefle's field
documentation, checked 2026-12-14). No account token is used in this metadata.

Documented ordinal scales include habitat light (1–9, deep shade to full sun),
air humidity (1–9, very dry to saturated), soil nutrient level (1–9, very low to
very high), soil salinity (0–9, absent from saline soils to hyperhaline) and
soil texture (0–10, clay to rock). These are not sunlight hours, relative humidity
percentages, concentrations or fertilizer doses. Only documented endpoints are
labelled; intermediate classes do not receive invented exact meanings or unit
conversions. Out-of-range/type-mismatched values remain raw and are flagged.

Measurements identify their documented source units: pH; height/row spacing/
spread/rooting depth in cm; precipitation in mm/year; temperature keys deg_c and
deg_f; harvest duration in days. Row spacing is between rows, not necessarily
within-row spacing. The rooting-depth trait is not automatically a minimum pot
depth: Trefle describes TRY median observations and older USDA minimum values,
so record provenance matters. Temperature limits are not automatically optimal
germination temperatures.

`data_quality` distinguishes fully returned selected values from a fully returned
root document. Neither asserts that every source field is populated. It counts
explicit nulls in inspected returned content, lists up to 40 null paths, and
retains missing_requested_fields separately. Zero/false are not counted as null.
Omitted content is not falsely counted as a source null. Metadata scans stop at
5000 values or depth 16, with explicit limit/lower-bound flags; field meanings
and list-status entries are also capped. Raw record content is unaffected.

`list_status` reports original list size (when known), returned entries, offset,
whole-list completeness and continuation. `page_request` reads that exact source
path in pages of 20; `next_request` continues a partially returned list. A last
page with offset > 0 is not the whole list, even if no more entries follow.
Models are told to label shorter prose as a summary/subset and use the counts,
not claim it is a full list. The tool cannot inspect or enforce the model's
later prose response.

The count of returned list entries containing literal asterisks is recorded,
with the count's scope explicitly identified. No marker is added, removed or
assigned an undocumented meaning. This lets a source marker be distinguished
from a marker introduced by the model's answer; the user's earlier starred
answer cannot be conclusively checked without its corresponding raw API data.

Run the additional fixture tests with `php tests/trefle_metadata.php`.

## Test prompt

> Use trefle_lookup to search for Solanum lycopersicum. Select the matching
> species and read its detailed record. Summarize its taxonomy, distribution
> and available growth information in English. Preserve source units, clearly
> mark missing data, and include the credential-free source citation. Do not
> stop after the search metadata and never ask me to put my token in chat.

## Validation

```bash
php tests/trefle.php
php tests/tool_secret_settings.php
```

These tests use fake API/SQL transport and synthetic credentials; they do not
need a real token. They cover search/detail identity, filtering, pagination,
large detail fields, privacy, error handling and actual settings keep/replace/
delete behavior. UI DOM tests also verify the password field and form JSON.

Authenticated end-to-end testing must be performed with the user's token in
Mara. Optional CLI testing can read a locally provided environment variable
without printing it or adding it to a command-line URL:

```bash
read -r -s -p 'Trefle token: ' TREFLE_TOKEN
export TREFLE_TOKEN
php tests/trefle.php --live
unset TREFLE_TOKEN
```

Reference: https://docs.trefle.io/docs/guides/searching/
Fields: https://docs.trefle.io/docs/advanced/plants-fields/
Pagination: https://docs.trefle.io/docs/guides/pagination/
