# maya719/app-ads

Keep your app's `app-ads.txt` in the database instead of in `public/`, so redeploys, `git pull`s and lost backups can't wipe it.

- `GET /app-ads.txt` is generated from the database (and cached).
- An external system saves the **whole file** through a small API, protected by a fixed bearer token.
- Every save is validated against the IAB app-ads.txt format and each ad network's published rules.
- Duplicates are rejected.
- Every save is kept as a revision you can restore.

Requires PHP 8.2+ and Laravel 11, 12 or 13.

## Install

```bash
composer require maya719/app-ads
php artisan vendor:publish --tag=app-ads-migrations
php artisan migrate
```

Set the API token in `.env`. Use a long random string and share it only with the system that edits the file:

```dotenv
APP_ADS_API_TOKEN=change-me-to-a-long-random-string
```

Without a token the API rejects every request.

Point the file's cache at a store that **doesn't live in your database**, such as redis or memcached. Otherwise the "serve the last good copy while the database is down" fallback can't work, and on several web servers a per-server `file` cache can serve an old copy:

```dotenv
APP_ADS_CACHE_STORE=redis
```

Optional: `php artisan vendor:publish --tag=app-ads-config` publishes `config/app-ads.php`.

### Moving from a static file

If you already have `public/app-ads.txt`, import it and then get it out of the way. Otherwise the web server keeps serving the old static file and never reaches the route.

```bash
php artisan app-ads:import          # reads public/app-ads.txt, offers to rename it to .bak
```

Add `php artisan app-ads:check` to your deploy script. It fails when a static `public/app-ads.txt` is back, when the token is missing, or when stored lines have warnings.

## The public file

`GET /app-ads.txt` returns:

| situation | response |
|---|---|
| entries exist | `200 text/plain` with the file |
| no entries | `404`, the same as having no file |
| database down and nothing cached | `503` with `Retry-After: 60` |

The route never returns an empty `200`, because that would tell ad networks that nobody is authorized to sell your inventory.

## API

All endpoints live under `/api/app-ads` and need `Authorization: Bearer <APP_ADS_API_TOKEN>`.

### Load the file into your textarea

```bash
curl -H "Authorization: Bearer $TOKEN" https://your-app.test/api/app-ads/file
```
```json
{ "content": "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n", "revision_id": 7, "entries_count": 1, "updated_at": "2026-12-07T10:00:00+00:00" }
```

### Save the textarea

```bash
curl -X PUT -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"content": "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n", "base_revision_id": 7}' \
  https://your-app.test/api/app-ads/file
```

A save applies the whole file or nothing. Lines that disappear are soft-deleted, never destroyed. Comments and line order are kept.

| field | meaning |
|---|---|
| `content` | required, the full file text |
| `force` | save lines that break a network's documented rule (wrong ID format or cert ID); they come back as warnings. Lines that aren't valid app-ads.txt are still rejected. |
| `dry_run` | report what would change without saving |
| `allow_empty` | needed to save a file with no seller lines, even if `CONTACT=` lines remain, so an empty textarea can't wipe everything by accident |
| `base_revision_id` | the `revision_id` you loaded. If someone saved since, you get `409` instead of overwriting their change. |

Responses:

- `200`: `{ revision_id, content, added, removed, restored, unchanged, warnings: [...], dry_run }`
- `422`: `{ message: "The file has errors.", valid: false, errors: [{ line, text, message, code }], warnings: [...] }`. Use `line` to highlight the textarea.
- `422`: `{ message: "Refusing to save an empty file. Send allow_empty=true to clear it." }`
- `409`: `{ message: "The file was changed by someone else.", latest_revision_id }`
- `409`: `{ message: "Another save is in progress. Try again." }`. Saves are queued one at a time and wait up to 10 seconds.

Hidden characters copied from web pages, such as non-breaking or zero-width spaces, are cleaned up around fields and rejected inside IDs, so an invisible typo can't be published.

Issue codes:

- **Errors:** `format`, and `provider` (unless `force`).
- **Warnings:**
  - `duplicate`: a repeated seller line was merged into its first occurrence. A cert ID found only on the later copy is kept. If the cert IDs conflict, the first is kept and both are named.
  - `missing_cert`: a known network's line has no cert ID.
  - `possible_typo`: an unknown domain looks like a known network, e.g. `goggle.com`.

A save returns the cleaned `content`, so the textarea can show the merged result.

### Check without saving

`POST /api/app-ads/validate` with `{ "content": "...", "force": false }` → `{ valid, errors, warnings }`

### Revisions

- `GET /api/app-ads/revisions`: paginated, newest first
- `GET /api/app-ads/revisions/{id}`: includes the full `content`
- `POST /api/app-ads/revisions/{id}/restore`: re-saves that version through the same checks (accepts `force`, `allow_empty`)

There is no delete endpoint.

## Provider rules

The package ships rules for Google AdMob, AppLovin, Unity Ads, ironSource, Meta Audience Network, Mintegral, Pangle, InMobi and Chartboost. Each rule holds only what the network's own docs state: the domain, the ID format where documented, and the certification authority ID where documented. Each rule links to its source.

A line for a network not in the list is saved with a warning.

You can override or disable rules per domain in `config/app-ads.php`:

```php
'providers' => [
    'acme-ads.com' => [
        'name' => 'Acme Ads',
        'publisher_id' => '/^\d+$/',          // optional regex
        'cert_authority_id' => 'abc123def456', // optional
        'docs' => 'https://acme-ads.com/app-ads-txt',
    ],
    'unity3d.com' => false, // turn a shipped rule off
],
```

## Artisan commands

| command | does |
|---|---|
| `app-ads:import {path=public/app-ads.txt} {--force} {--dry-run}` | import a file through the same checks as the API |
| `app-ads:export {path}` | write the stored file somewhere as a backup |
| `app-ads:check` | warn about a static file, a missing token, a cache store that lives in the database, or line warnings (exit 1 if any) |
| `app-ads:prune-revisions` | keep only the newest `revisions.keep` revisions (never runs on its own) |

## Configuration

| key | default |
|---|---|
| `route.enabled`, `route.path` | `true`, `app-ads.txt` |
| `api.enabled`, `api.prefix`, `api.middleware` | `true`, `api/app-ads`, `['api']` |
| `api.token` | `env('APP_ADS_API_TOKEN')` |
| `tables.entries`, `tables.revisions` | `app_ads_entries`, `app_ads_revisions` |
| `cache.store`, `cache.key` | default store, `app-ads.txt` |
| `revisions.keep` | `null` (keep all) |

## Testing

```bash
composer install
php vendor/bin/phpunit
```

## License

MIT
