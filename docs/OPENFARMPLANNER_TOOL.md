# OpenFarmPlanner project reader

The openfarmplanner_query tool performs GET requests only to a fixed allowlist on https://openfarmplanner.org. It reads private project context, crops, beds, fields, locations, planting plans, tasks and related code lists. It cannot change or delete data. No SQL migration is required.

Create an OpenFarmPlanner account and project. In Account settings → API tokens for external tools, create a token for that project with **read** scope. Copy it once into the model's openfarmplanner_query password setting and save. Never paste tokens into chat. Existing generic secret storage keeps the value out of the model/editor response; empty input preserves the saved token and explicit clearing removes it.

Start with {"resource":"context"}, then {"resource":"crops"}. Use {"resource":"tasks","describe":true} for endpoint-specific filters and response field descriptions. Read a selected record using resource and numeric id.

List limit defaults to 10 (model configurable, 1–50). Local search covers the fetched page only; follow next_request. Some unpaginated endpoints have server-imposed caps. A detail field selects a dot-separated path; oversized documents return field names and sizes instead of silently truncated JSON. Very large scalar fields are not paged by this initial integration.

Optional season_id applies only to documented season-aware resources. Omitting it uses API defaults; planting plans can then span all seasons. Tokens bind a project; the model cannot override that project. Crop variety fields can inherit values: inspect effective_values and inherited_fields before interpreting raw nulls. Source values/units remain unchanged except credential redaction. Source URLs omit credentials and may need authentication to open.

Reference: https://openfarmplanner.org/api/docs/ and https://github.com/OpenFarmPlanner/planner/blob/main/docs/api.md . Bundled read-resource schema checked 2026-12-14, API version 1.348.0. Tests use synthetic responses; an authenticated user-project smoke test requires your own configured token.
