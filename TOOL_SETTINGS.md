# Per-model tool settings

Apply install/migrations/20261122_model_tool_settings.sql before opening the model editor. Existing installations need the migration once; fresh installs include the table.

core/tools/tools.json defines typed defaults, editor controls, bounds and translation keys. Model overrides are stored in model_tool_settings. Prompt/query/URL arguments remain tool-call arguments, separate from these settings. Save uses the main model Save button and a transaction. Removing a chip preserves its overrides for later re-adding.

search_web, visit_webpage and generate_image now read the unified JSON and model overrides. Backend choice and backend URLs remain in existing application settings. Generation paths remain server-controlled. The old three *.config.php files are retained for rollback but no longer read; transfer local custom values to tools.json before deployment if they differ from the distributed defaults.

search_file is available with configurable autoplay, loop and default result limit. search_file, search_images and search_web now return private candidates. show_results displays selected result IDs and is automatically offered whenever any search tool is enabled. See SEARCH_RESULTS.md.

Both image backend sections are shown in the editor. Only the backend selected in application settings runs. An optional input array renders a select; switch renders a boolean checkbox. Defaults and overrides use JSON types.
