# maya719/app-ads — Design

Date: 2026-12-07
Status: approved 2026-12-07

> **Changed 2026-12-07 (user's decision, v1.1.0): no validation on save or import.**
> - `PUT /file`, restore and `app-ads:import` store the text **exactly as given**, as a new revision. There is no parsing, normalization, duplicate merging or provider check.
> - `/app-ads.txt` serves the newest revision's content byte for byte.
> - The per-line `app_ads_entries` table and its sync are removed; the table is left in existing databases, unused.
> - Kept: revisions and restore, `base_revision_id` conflicts, the save lock, the empty guard (`allow_empty`, where an entry is any non-blank, non-`#` line), the cache fallbacks, and token auth.
> - Kept as advisory only: `POST /validate`, which never blocks a save.
> - The validation, duplicate and sync sections below describe the 1.0.x behavior.
>
> **Changed 2026-12-07 (v1.1.1):** new installs no longer create `app_ads_entries`, and the `tables.entries` config key is removed.
>
> **Changed 2026-12-07 (v1.1.2, user's decision):** the migration that dropped `app_ads_entries` from existing databases is removed; an old table is left in place, unused.

## Intent

A Laravel package that keeps an app's `app-ads.txt` in the database and serves `GET /app-ads.txt` dynamically from it, so redeploys, `git pull`s and lost file backups can never wipe the entries.

An external system (a textarea on the other end) sends the **full file text** to an API protected by a fixed bearer token. The package:
- validates every line against the IAB spec and each ad network's published rules;
- blocks duplicates;
- syncs the stored entries to match the file;
- keeps every saved version, so nothing is ever lost.

Why it matters: if `app-ads.txt` disappears or is wrong, ad networks stop buying the app's inventory, which means lost revenue.

## Goals

- Entries live in the database; `/app-ads.txt` is generated from them on request.
- `/app-ads.txt` is always reachable on the web: a public route, no auth, `text/plain`.
- A token-protected API to read the current file text, save a full file text, validate text without saving, and list or restore past revisions.
- Each line is validated against the IAB app-ads.txt / ads.txt 1.1 format and against provider rules taken from each network's official docs.
- Duplicate entries are rejected.
- Every successful save is kept as a revision that can be restored.
- One-time migration of an existing `public/app-ads.txt` into the database.

## Non-goals

- No admin UI. The textarea lives in the external system.
- No per-line API (add/edit/delete one entry). The textarea saves the whole file.
- No crawling or checking that publisher IDs actually exist at the networks.
- No multi-tenant or per-domain files: one `app-ads.txt` per Laravel app.
- No `ads.txt` (web) support in v1. The format is the same, so this could be added later.

## Anti-goals (failure even if it "works")

- Serving an **empty** or partial `app-ads.txt` because of a transient error (DB down, cache miss). That tells networks that no seller is authorized, which is worse than a 5xx.
- A save that quietly drops lines. A save either applies the whole file or changes nothing.
- One bad submit (e.g. an empty textarea) wiping every entry.
- Any API path that permanently destroys entries or revisions.
- Validation so strict that a line an ad network told the user to add can't be saved.

## Constraints

- Package: `maya719/app-ads`, namespace `Maya719\AppAds\`, `src/` (already set in `composer.json`).
- `composer.json` currently requires `laravel/sanctum` ^4.5. That isn't needed because auth is a fixed token, so it gets replaced with the `illuminate/*` components the package uses (support, database, http, routing, console, cache). *(My call.)* Supported range: Laravel 11–13, PHP ^8.2. The local PHP is Herd (`php.bat`).
- Auto-discovered service provider; publishable config and migrations.
- If a static `public/app-ads.txt` exists, the web server serves it and the route is never reached. The package must surface this, not silently lose to it.

## Approaches considered

- **A. One DB row per line (chosen).** Structured fields, per-line validation, duplicate checks, soft deletes. Trade-off: the most structured option; variable and comment lines need their own row types.
- **B. Whole file stored as versions only.** Simplest, full history, but nothing checks individual entries. Rejected because per-line validation and duplicate checks are core requirements.
- **C. Rows plus full-file snapshots.** Strongest protection. Not chosen originally.

The user picked A. When the write path became "save the full textarea", a revision table (the snapshot part of C) was added. Every save now carries the whole text, so keeping it costs almost nothing. The user approved this.

## Design

### Data model

**Table `app_ads_entries`** (name configurable). This is the source of truth for `/app-ads.txt`.

| column | notes |
|---|---|
| id | |
| type | `record`, `variable`, or `comment` (a standalone `# ...` line, e.g. a section header) |
| position | integer sort order, matching the line order of the last saved file |
| domain | record: ad system domain, stored lowercase, trimmed |
| publisher_id | record: stored trimmed; compared case-insensitively |
| relationship | record: `DIRECT` or `RESELLER`, stored uppercase |
| cert_authority_id | record: nullable |
| extension | record: nullable; IAB 1.1 extension data after `;`, kept verbatim |
| variable_name | variable: one of `CONTACT`, `SUBDOMAIN`, `OWNERDOMAIN`, `MANAGERDOMAIN`, `INVENTORYPARTNERDOMAIN`, stored uppercase |
| variable_value | variable |
| comment | nullable; for record/variable it's the trailing `# comment`; for type `comment` it's the line text |
| dedupe_key | normalized key, indexed (see Duplicates) |
| timestamps, deleted_at | soft deletes |

**Table `app_ads_revisions`** (name configurable):

| column | notes |
|---|---|
| id | |
| content | longtext; the normalized file text as saved |
| source | `api`, `import`, `restore`, `console` |
| restored_from_id | nullable; set when the revision came from a restore |
| entries_count | number of record + variable lines |
| warnings | json, nullable |
| created_at | |

Revisions are never deleted by the API. `revisions.keep` (default `null` = keep all) can cap them, and pruning is done only by an explicit Artisan command.

### Parsing

A single parser turns text into ordered lines and is used everywhere (API save, validate, import command, restore).
- Lines are split on `\n` (and `\r\n`); a UTF-8 BOM is stripped.
- Blank lines are ignored. *(My call: networks ignore them, and storing them adds nothing.)*
- `# ...` on its own → comment line.
- `NAME=value` → variable line.
- Anything else → record line.
- Each parsed line carries its 1-based line number for error reporting.

### Saving the full file (`PUT /file`)

Request: `{ content: string, force?: bool, dry_run?: bool, allow_empty?: bool, base_revision_id?: int }`.

1. Parse and validate every line (see Validation and Duplicates).
2. **Any error → 422, nothing changes.** The response lists `errors: [{ line, text, message }]` plus `warnings`, so the textarea can highlight the lines.
3. **Empty guard:** if the content has zero **record** lines and `allow_empty` isn't true → 422 "refusing to save an empty file". Variable lines don't count: a file with only `CONTACT=` lines still authorizes nobody. *(Changed after final review.)*
3a. **Serialized saves** *(after final review)*: the conflict check, sync, revision and cache refresh run under a cache lock (`{cache.key}:save`), waiting up to 10 s; if it's still busy → 409 "Another save is in progress".
4. **Conflict guard** *(my call)*: if `base_revision_id` is sent and isn't the latest revision → 409 with the latest revision id. This stops two editors from overwriting each other. Clients that don't send it get last-write-wins.
5. `dry_run=true` → return what would change (`added`, `removed`, `restored`, `unchanged` counts) plus warnings, and write nothing.
6. Otherwise, in **one DB transaction**, sync the rows to the file:
   - **Record/variable lines:** an active row with the same `dedupe_key` is updated (position, cert ID, extension, comment). If only a soft-deleted row matches, it is restored and updated. Otherwise a new row is inserted.
   - **Comment lines:** reuse an active comment row with identical text, else insert.
   - **Active rows not in the file are soft-deleted**, never destroyed.
   - A revision is written with the normalized text.
7. After commit, re-render and replace the cache.
8. Response 200: `{ revision_id, content, added, removed, restored, unchanged, warnings }`.

### Rendering `/app-ads.txt`

- Route `GET /app-ads.txt` registered by the package (path configurable), no auth, `Content-Type: text/plain; charset=utf-8`.
- Active rows ordered by `position`, then `id`. Lines are joined with `\n`, followed by a trailing newline.
- Record line: `domain, publisher_id, RELATIONSHIP[, cert_authority_id][;extension][ # comment]`. Variable line: `NAME=value[ # comment]`. Comment line: `# text`.
- The same renderer produces `GET /file`'s content and the revision `content`, so what the textarea shows is exactly what's served.
- **Caching:** the rendered text is stored in Laravel's cache **without a TTL** and replaced after every save, restore or import. The cache store is configurable.
- **Failure behavior (anti-goal guard):** if building the file throws (e.g. the DB is unreachable), serve the last cached content. If there is no cached content, return 503 with `Retry-After`. Never return an empty 200 because of an error.
- **No entries at all:** return 404, which is equivalent to "no file". *(My call: an empty 200 would declare that nobody is authorized.)*

### Validation

Applied on save, validate, restore and import.

1. **IAB format** (app-ads.txt / ads.txt 1.1):
   - Records: 3 or 4 comma-separated fields, optionally followed by `;extension` data.
   - The domain is a valid hostname.
   - The relationship is DIRECT or RESELLER (case-insensitive input).
   - The publisher ID is non-empty, with no commas or whitespace.
   - Variable lines are `NAME=value` with a known name and a non-empty value.
   - Failure → **error**.
2. **Provider rules**, keyed by ad-system domain, e.g.:
   ```php
   'google.com' => [
       'name' => 'Google AdMob',
       'publisher_id' => '/^pub-\d{16}$/',
       'cert_authority_id' => 'f08c47fec0942fa0',
       'docs' => 'https://support.google.com/admob/answer/9363762',
   ],
   ```
   - Known domain, publisher ID doesn't match the pattern → **error**.
   - Known domain, cert ID given and different from the documented one → **error**.
   - Known domain, cert ID missing → **warning**.
   - Unknown domain → **warning**: "not in provider list, double-check spelling". *(My call.)*
   - **`force=true`** (and `--force` on the import command) turns provider-rule errors into warnings, so a line a network told you to add can always be saved. IAB format errors still block.
   - **Where rules live** *(my call)*: the shipped rules live in a class inside the package (e.g. `src/Providers/DefaultProviders.php`), so package updates reach apps. The app's `config('app-ads.providers')` is merged on top **domain by domain**: a domain key overrides that rule, and setting a domain to `false` turns the shipped rule off.
   - Ship rules for the major networks (Google AdMob, AppLovin, Unity, Meta, ironSource, Mintegral, Vungle/Liftoff, Pangle, InMobi, Chartboost). **Every value must come from that network's official documentation, with the URL stored in `docs`. If a value can't be verified, leave that rule key out rather than guess.**

### Duplicates

- `dedupe_key` for records = `lower(domain)|lower(publisher_id)|RELATIONSHIP`; for variables = `NAME|lower(value)`.
- Two lines in the submitted text with the same key → **merged into the first occurrence** and reported as a `duplicate` **warning** on the later line. A cert ID only the later copy has is kept; conflicting cert IDs keep the first and name both. *(Changed 2026-12-07 after a real 1,393-line file was refused over 10 harmless repeats; was an error.)*
- Unknown domains are not warned about, because real files list hundreds of reseller exchanges. Only a domain one or two letters away from a known network gets a `possible_typo` warning. *(Changed 2026-12-07; was an `unknown_provider` warning on every unknown domain.)*
- Comment lines are never duplicates.
- Matching against stored rows (active or soft-deleted) is a sync, not a duplicate (see Saving).

### API

Prefix `api/app-ads`, middleware `['api']` plus the package's token middleware, both configurable. JSON responses.

**Authorization (user's decision):** callers come from outside the project and send a fixed bearer token, `Authorization: Bearer <token>`. The expected token comes from config, `app-ads.api.token`, which reads `env('APP_ADS_API_TOKEN')`. The package's middleware compares the two with `hash_equals`. There are no users and no Sanctum.
- Wrong or missing token → 401 JSON.
- **No token configured** → every API call returns 401, and the API is effectively disabled, so it's never open by default. `app-ads:check` reports this. *(My call.)*
- The public `/app-ads.txt` route never needs a token.

| method | path | purpose |
|---|---|---|
| GET | `/file` | `{ content, revision_id, entries_count, updated_at }`: fills the textarea |
| PUT | `/file` | save the full file text (see Saving) |
| POST | `/validate` | `{ content, force? }` → `{ valid, errors, warnings }`, no writes |
| GET | `/revisions` | paginated list (id, source, entries_count, created_at), newest first |
| GET | `/revisions/{id}` | one revision including `content` |
| POST | `/revisions/{id}/restore` | re-saves that revision's content through the same save pipeline (validation, sync, a new revision with `source=restore`); accepts `force` |

### Artisan commands

- `app-ads:import {path=public/app-ads.txt} {--force} {--dry-run}`: runs the file through the same save pipeline (`source=import`). If the DB already has entries, it asks for confirmation. Afterwards it reports that the static file blocks the route and offers to rename it to `app-ads.txt.bak`.
- `app-ads:export {path}`: writes the rendered file to disk as a manual backup.
- `app-ads:check`: warns if `public/app-ads.txt` exists or no API token is set, and lists validation warnings for the stored entries.
- `app-ads:prune-revisions`: applies `revisions.keep`; it never runs automatically.

### Config (`config/app-ads.php`)

`route.path`, `route.enabled`, `api.enabled`, `api.prefix`, `api.middleware`, `api.token` (`APP_ADS_API_TOKEN`), `tables.entries`, `tables.revisions`, `cache.store`, `cache.key`, `revisions.keep`, `providers`.

## Left to the builder

- Test framework (Orchestra Testbench with Pest or PHPUnit), file layout inside `src/`, controller/service split.
- Pagination size and the exact JSON shape beyond the fields named above.
- Whether to add a Postman collection for the API (Postman CLI is available on the dev machine).
- README content: install, publish, migrate, import, setting `APP_ADS_API_TOKEN`, example calls for `GET`/`PUT /file`, and a note that `public/app-ads.txt` must be removed.
