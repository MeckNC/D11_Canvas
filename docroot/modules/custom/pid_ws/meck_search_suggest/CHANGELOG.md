# Changelog

## 1.5.1 – Dec. 27, 2026

- Popular searches: the Discovery key is sent the way SearchStax asks for it, and an answer that says "no" with status 200 counts as a refusal.

## 1.5.0 – Dec. 10, 2026

- /meck-search/emselect no longer passes searches without search words to SearchStax. No q, a
  blank q, or one that matches everything (`q=*`, `q=*:*`) is asked as a blank search
  (`q=&rows=0`, language kept) at most once an hour per site and language, and that answer
  (0 results, with SearchStax's own metadata) is returned to every such call. Bots could
  otherwise run up SearchStax queries, or page through the whole index 100 results at a time
  (4,959 items on county Stage), without typing anything. `q.alt` is no longer passed on.
  Suggestions are unchanged (the search page asks /meck-search/emsuggest?q=* for its settings).

## 1.4.0 – Dec. 8, 2026

- The search page's SearchStax calls through this site (Mike, Dec. 8): GET /meck-search/emselect
  (this environment's "Search API" address, new on each SearchStax tab of Keys and settings, with
  its Read Only token) and GET /meck-search/emsuggest (the auto-suggest address autosuggest reads).
  SearchStax's JSON is returned unchanged; answers are cached by query string (5 minutes), misses
  flood limited per IP (40 per 10 s); only search parameters are passed on (no qt, shards,
  stream.*, debug, wt) and rows is capped at 100. SuggestSettings::search() and trackingKey().

## 1.3.0 – Dec. 3, 2026

- When $settings['meck_search_reads_prod'] is TRUE (the D11 stage sites until cutover, set in global.settings.php), searches use the production token, as the Cloud IDE does. Indexes there are read-only.

## 1.2.2 – Dec. 1, 2026

- Auto-suggest reads a SearchStax answer whose suggestions are the only
  key at their level (it unwrapped the list itself and found no terms).
  Live answers carry other keys too, so the site was not affected yet.
- Tests: run as an anonymous web request would (page max-age 1800, no
  command-line cache policy, no kill switch left over from setup).

## 1.2.1 – Nov. 30, 2026

- The Acquia Cloud IDE searches the live production collection
  (mecklenburgmeo_prod) read-only, so search results list the live site's
  pages. global.settings.php points the stage server's config at
  production on the IDE and forces the index read-only; IndexTokenOverride
  gives it the "Read & Write token (Prod)" from Keys and settings. Nothing
  is indexed, deleted or cleared from the IDE. Env::isIde().

## 1.2.0 – Nov. 30, 2026

Keys and settings, laid out to match SearchStax:

- One tab per environment, named with its SearchStax app: "SearchStax 1:
  Dev (mecklenburgmeo_dev)", "2: Stage (mecklenburgmeo_stage)" and "3:
  Production (mecklenburgmeo_prod)". Each can be filled from one app
  without switching.
- Labels are SearchStax's own, in its order: Auto-Suggest API, Read
  Only token, Read & Write token (Search & Indexing; the Access Rights
  column), Tracking Key
  (Analytics). Each says which All APIs tab it is on.
- Popular searches (Production tab): Popular Searches Endpoint, App ID and
  Discovery API Key. The App ID can be left empty when the endpoint has it
  (…/api/v1/8118/popular-search/).
- Store ids are unchanged, so saved values stay.
- Not yet fixed: SuggestKernelTest::testEmptyKeys and testSuggest already
  fail on main.

## 1.1.1 – Nov. 26, 2026

- Auto-suggest now asks the collection the site actually searches. Until cutover, local, the Acquia IDE and stage search the production collection read-only, so they read the **Prod** auto-suggest endpoint and read-only token (`Env::SEARCH_SUFFIX`). Before this, the IDE asked the empty mecklenburgmeo_dev app and always showed no suggestions.
- Only the read-only auto-suggest entries changed. The tracking key and the indexing token still follow each environment's own entries, so no other environment sends analytics to, or can write to, the production collection.
- At cutover, set `'stage' => 'stage'` in `Env::SEARCH_SUFFIX` when stage gets its own writable collection.

## 1.1.0 – Nov. 26, 2026

- New **SearchStax read and write token (indexing)** entries (Dev, Stage, Prod) on **Configuration > Mecklenburg Components > Keys and settings** (`/admin/config/meck-components/keys`). The token is entered in the browser; no SSH is needed.
- `Config\IndexTokenOverride` applies the current environment's token to that environment's Search API server (`backend_config.connector_config.update_token`) at runtime. Nothing is exported, and git keeps the empty token.
- It only touches `searchstax_*` servers, so the Acquia IDE and local sites never get a token. A token in `secrets.settings.php` (`$config` or `$settings['meck_keys']`) still wins.

## 1.0.2 – Nov. 24, 2026

- The SearchStax tracking override reads the environment value from `$settings['meck_keys']` (meck_keys 1.1.0) before the site database, the same as every other Meck key.

## 1.0.1 – Nov. 23, 2026

- Attach the shared combobox from this module when SearchStax autosuggest is usable.
- Use the same combobox on the existing keyword field in the `/search` Views exposed form.

## 1.0.0 – Nov. 22, 2026

First version (Search hero to SearchStax, feature lock FINAL, Nov. 22, 2026).

- Route `meck_search_suggest.suggest`: `GET /meck-search/suggest?q=<text>`, open to everyone,
  JSON only, noindex, no session. Calls SearchStax auto-suggest on the server and returns up to 8
  plain-text terms. Cached by `q` (15 minutes; 60 seconds for an empty or failed answer), flood
  limited to 15 cache-missing requests per 10 seconds per IP (429, empty list, Retry-After: 10).
- Library `meck_search_suggest/combobox`: an ARIA 1.2 combobox for any input marked
  `data-meck-suggest` (Hero search 1.4.0 now, the header search later).
- Service `meck_search_suggest.popular`: SearchStax popular searches for Hero search pill
  suggestions, a separate list with view counts (State `meck_search_suggest.popular`).
- Config override of `searchstax.settings` at runtime only: SearchStax search tracking for every
  visitor when the environment's tracking key is set.
- 12 entries on Configuration > Meck Components > Keys and settings, group "Site search
  (SearchStax)." With none entered, the site behaves exactly as before.
- No config, schema or update hooks.
