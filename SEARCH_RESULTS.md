# Selective search result display

`search_file`, `search_images` and `search_web` return a common `results` array to the model. Each candidate has `result_id`, `type`, `title`, and `description`. Files carry file metadata; external results carry validated HTTP(S) URLs. Search alone displays no cards.

`show_results({"result_ids":["result_..."]})` displays only selected candidates. It is automatically exposed alongside any enabled search tool, and can also be selected explicitly in model settings. A requested count is an instruction for the model: one means select one; without a count it may choose useful candidates or all. One call accepts 1–20 IDs; the response can display at most 20 unique candidates. Duplicate IDs do not duplicate cards. Unknown IDs reject the entire selection.

Candidates are request-local (up to 120 unique records), shared across tool rounds, and cannot be supplied by arbitrary URLs to show_results. A later user turn must search again to obtain candidates. This avoids using a stale selection or another user's search state.

Selected records persist in existing message metrics, including external URLs. Library files are rechecked against the signed-in user's current listing when rendered, and the media route checks ownership again when opened. Deleted files show an unavailable placeholder. Old messages with legacy library_results retain their existing rendering.

Images and documents open in another tab; library video plays inline with stored autoplay/loop preferences. Search image source pages remain linked. Web snippets are displayed as text, not treated as full webpage contents. The model can use visit_webpage before deciding which web candidates to show. The UI does not force the model to choose the right candidates or prevent it from writing extra links in prose.

Image search uses the unified search_web endpoint/timeouts/result limit rather than the obsolete PHP config file. No SQL or Memgine API migration is required.

Run `php tests/search_results.php` for the standalone registry, selection and template tests. These use stub user/library classes and no live model or database.
