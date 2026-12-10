# Retained search results

`search_file`, `search_images` and `search_web` now use the same conversation-scoped
registry. A search returns ordered candidates and a `search_id`; it still does
not display cards. `show_results` selects candidates from the current or a prior
turn without repeating the network search.

## Selection

Choose exactly one mode:

```json
{"search_id":"search_<returned ID>","index":2}
```

This selects the original second result, even if it has already been shown.

```json
{"search_id":"search_<returned ID>","next_unshown":true,"count":1}
```

This selects the next unseen result in original search order. `count` defaults
to one and may range from 1 to 20. Exhausted or empty lists return no cards and
`exhausted:true`; they never restart at the first result.

Existing `result_ids` selection continues to work, including a mixed selection
from different retained search lists. If `search_id` is also provided, all IDs
must belong to that list. Without `search_id`, rank/next modes use the latest
search whose source tool is enabled for the current model. Ambiguous natural
language references should be clarified rather than silently selecting a list.

## Persistence and bounds

The server stores a bounded versioned `search_state` snapshot in the existing
assistant-message `metrics` JSON, together with the existing rendered-card
metadata. No database migration or Memgine change is needed. A snapshot is saved
only after a search or accepted nonempty selection changes state. The next
request restores the latest snapshot from its authorized conversation history.
Refreshes work; regeneration reads only the preceding branch history. Existing
transaction/fingerprint checks govern the snapshot and assistant save together.

The latest six search lists are retained, with at most 20 unique candidates per
list and 120 pooled candidates. Older lists expire with an explicit error if
referenced. Titles are capped at 200 characters, snippets at 600, queries at 300,
and valid HTTP(S) URLs at 4096 bytes. Compact reference metadata for the latest
two enabled lists and summaries of older retained lists are injected into the
system context before rolling-context trimming. The complete bounded candidate
registry remains available to `show_results` even if earlier chat prose is
trimmed. Older summaries remain selectable by exact search_id and rank.

Result identities are stable for each source tool and file ID/URL. A repeated
search therefore recognizes already-shown candidates while both are retained,
even if ranking changes. Explicit rank/ID selection may intentionally redisplay
an item; next-unseen skips displayed items. Seen markers are kept for the
retained pool, not forever across expired searches or other conversations.

Only server tool results become candidates. Snapshots carry user/conversation
scope; restored record identities and URLs are validated. Disabled search types
are excluded from prompt context and selection. File rendering continues to
check the signed-in user's live library listing, so a deleted file produces the
existing missing-file indication rather than exposing storage paths. A shown
marker means an accepted card selection; it does not claim that a remote image
successfully loaded or a deleted file became accessible.

Historical conversations created before this change have only displayed-card
metadata, not complete candidate lists; perform one new search to populate the
registry. This change does not add result history to long-term memory.

## Verification

```bash
php tests/search_results.php
php tests/search_history.php
php tests/search_history_chat.php
```

The chat integration test exercises the real Chat loop with fake provider,
database and search transport: five requests, exactly one search, persisted
state, rolling-context injection, rank selection, unseen advancement and
exhaustion. The standalone tests cover all three source types, repeated-search
identity, scopes, disabled tools, invalid inputs, stale search IDs, corrupt
snapshots and bounded retention. No live model or network service is required.
