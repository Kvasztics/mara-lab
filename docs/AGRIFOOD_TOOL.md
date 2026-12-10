# European Commission Agrifood tool

Enable `agrifood_query` in the character's **Abilities → Tools** editor, add it,
then save the character. Clicking its tool chip opens the existing settings
panel: records per response (default 50, maximum 200), request timeout and
connection timeout. There is no API token and no database migration.

## Model calls

Discover endpoints locally, without an HTTP request:

```json
{"action":"catalog","search":"cereal"}
```

Read exact filter names and linked product/market dictionaries:

```json
{"action":"describe","endpoint":"/api/cereal/prices"}
```

Look up maize rather than guessing its code:

```json
{"action":"query","endpoint":"/api/cereal/products","search":"maize"}
```

The official dictionary returned `MAI` for Feed maize on 2026-12-10.
Use the actual dictionary value when querying:

```json
{"action":"query","endpoint":"/api/cereal/prices","filters":{"memberStateCodes":"HU","productCodes":"MAI","beginDate":"01/10/2026","endDate":"31/10/2026"},"limit":50}
```

User test prompt (Hungarian):

> Az agrifood_query toollal kérdezd le a magyar takarmánykukorica árait
> 2026 októberére. Előbb ellenőrizd a termékkódot. A heti és régiós
> adatokat külön sorokban mutasd, az eredeti pénznemmel, mértékegységgel
> és forráslinkkel. Ne számolj belőlük automatikusan országos átlagot.

## Scope and limits

The bundled endpoint catalogue was generated from the public OpenAPI document
(version `4.0.3-RELEASE`, retrieved 2026-12-10). Its 116 GET endpoints cover
prices, production, indicators, trade data and lookup dictionaries. No runtime
schema downloads or extra SDK dependencies are needed. Unknown endpoints or
filter names fail with an actionable error. If the upstream API changes,
update this catalogue from the official schema; errors are not silently ignored.

Dates accept DD/MM/YYYY or ISO YYYY-MM-DD. Arrays are encoded as comma-separated
values. Country codes are uppercased. Dataset queries require an explicit date,
year, marketing-year or reference-period constraint; country and time are never
assumed. Using beginDate requires endDate as well. Other filter values remain
source-defined; use describe and the linked dictionaries to find them.

Every query returns the exact source URL and applied filters, retrieval time,
original records and explicit counts. Observation dates remain in the records.
Price strings, including decimal commas and currency symbols, are preserved.
No averages, exchange-rate conversions or missing observations are invented.
The model must cite `source_url` and distinguish unavailable data from zero prices.

`search` filters fetched records locally. `total_records` is the row count in this
HTTP response, `matched_records` is the count after that keyword filter. `limit`
and `offset` paginate those matching rows locally, not the upstream download.
`next_offset` and `truncated` expose continuation. Calls refetch the upstream data;
if it changes between pages, ordering/counts can change. Narrow the upstream
filters for large datasets. Responses are capped at 2 MiB (after decompression)
and returned record data at about 50 kB per call, without splitting records.
HTTP errors, non-JSON, malformed JSON and limit failures are real tool errors,
visible through the existing tool-error feedback. No automatic retry loop is used.

`JsonApiClient` is the shared HTTPS/JSON transport for future integrations.
Agrifood uses a fixed origin and an allowlisted catalogue, GET only, verified TLS,
no redirects and bounded time/body size. Model arguments cannot select another
host. Tool definitions treat external data as data, not instructions.

## Model guidance and error recovery

`catalog` and `describe` return `documentation_url` only; they no longer label
the OpenAPI documentation as `source_url`. A successful `query` returns both
`source_url` and a ready-to-copy Markdown `source_citation` for the actual data.
Describing an endpoint is not fetching its records. Descriptions now include
argument layout and executable code-list examples.

Putting `search`, `limit` or `offset` inside `filters` remains a validation error,
with an explicit instruction to move that key to the top level and a corrected
example. This does not silently reinterpret arguments. HTTP 404 errors retain
their HTTP status; where supplied code filters have documented lookup lists,
the tool points to those lists, with a concrete next call. It does not guess
codes, retry automatically or drop the requested product/date/country filters.
A 404 can still mean genuinely unavailable observations, even with valid codes.

For cereal prices, `field_notes.weekNumber` explains the marketing-year week
(first week of July = week 1), which is not an ISO/calendar week. Original records
are unchanged; answers should use the observation date range or clearly label
the marketing week. These instructions improve model guidance but cannot force
a model to obey every citation or retry instruction.

## Validation

```bash
php tests/agrifood.php
php tests/agrifood.php --live
```

The first command uses a transport stub and runs offline. The optional live test
queries the actual maize dictionary and October 2026 Hungarian price records.
Its success depends on upstream availability and historical data retention.
Source: https://api.tech.ec.europa.eu/agrifood/v3/api-docs
