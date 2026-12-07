# maya719/app-ads

Keep your app's `app-ads.txt` in the database instead of in `public/`, so redeploys, `git pull`s and lost backups can't wipe it.

- `GET /app-ads.txt` serves the file from the database (cached).
- An external system saves the **whole file** through a small API, protected by a fixed bearer token.
- The file is stored **exactly as sent**: no validation, no reformatting, no reordering, no removed duplicates.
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
php artisan app-ads:import          # copies public/app-ads.txt as-is, offers to rename it to .bak
```

Remove `public/app-ads.txt` from git as well, or the next deploy brings it back. Add `php artisan app-ads:check` to your deploy script. It fails when a static `public/app-ads.txt` is back, when the token is missing, or when the cache store lives in the database.

## The public file

`GET /app-ads.txt` returns:

| situation | response |
|---|---|
| a file is saved | `200 text/plain` with the file, byte for byte |
| nothing saved, or saved empty | `404`, the same as having no file |
| database down and nothing cached | `503` with `Retry-After: 60` |

The route never returns an empty `200`, because that would tell ad networks that nobody is authorized to sell your inventory.

## API

All endpoints live under `/api/app-ads` and need `Authorization: Bearer <APP_ADS_API_TOKEN>`. Responses are always JSON.

### Load the file into your textarea

```bash
curl -H "Authorization: Bearer $TOKEN" https://your-app.test/api/app-ads/file
```
```json
{ "content": "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n", "revision_id": 7, "entries_count": 1, "updated_at": "2026-12-07T10:00:00+00:00" }
```

`entries_count` counts the lines that are neither blank nor `#` comments.

### Save the textarea

```bash
curl -X PUT -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"content": "google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\n", "base_revision_id": 7}' \
  https://your-app.test/api/app-ads/file
```

The text is saved exactly as sent and becomes a new revision.

| field | meaning |
|---|---|
| `content` | required, the full file text |
| `allow_empty` | needed to save a file with no entries, so an accidentally cleared textarea can't wipe the published file |
| `base_revision_id` | optional: the `revision_id` you loaded. If someone saved since, you get `409` instead of overwriting their change. |

Responses:

- `200`: `{ revision_id, content, entries_count }`
- `422`: `{ message: "Refusing to save an empty file. Send allow_empty=true to clear it." }`, or a Laravel validation error when `content` is missing or not a string
- `409`: `{ message: "The file was changed by someone else.", latest_revision_id }`
- `409`: `{ message: "Another save is in progress. Try again." }`. Saves run one at a time and wait up to 10 seconds.

### Optional: check a file without saving

`POST /api/app-ads/validate` with `{ "content": "..." }` returns `{ valid, errors, warnings }`. It never blocks or changes a save. Use it if your textarea wants to show hints, such as IAB format problems, repeated sellers, missing cert IDs or likely domain typos (`goggle.com`).

### Revisions

- `GET /api/app-ads/revisions`: paginated, newest first
- `GET /api/app-ads/revisions/{id}`: includes the full `content`
- `POST /api/app-ads/revisions/{id}/restore`: saves that version's text again, as a new revision (accepts `allow_empty`)

There is no delete endpoint.

## Provider rules (used by `/validate` only)

The checker knows Google AdMob, AppLovin, Unity Ads, ironSource, Meta Audience Network, Mintegral, Pangle, InMobi and Chartboost. Each rule holds only what the network's own docs state, and links to its source. You can override or disable rules per domain in `config/app-ads.php`:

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
| `app-ads:import {path=public/app-ads.txt}` | save a file's text exactly as it is, as a new revision |
| `app-ads:export {path}` | write the stored file somewhere as a backup |
| `app-ads:check` | warn about a static file, a missing token, or a cache store that lives in the database (exit 1 if any) |
| `app-ads:prune-revisions` | keep only the newest `revisions.keep` revisions (never runs on its own) |

## Configuration

| key | default |
|---|---|
| `route.enabled`, `route.path` | `true`, `app-ads.txt` |
| `api.enabled`, `api.prefix`, `api.middleware` | `true`, `api/app-ads`, `['api']` |
| `api.token` | `env('APP_ADS_API_TOKEN')` |
| `tables.revisions` | `app_ads_revisions` |
| `cache.store`, `cache.key` | default store, `app-ads.txt` |
| `revisions.keep` | `null` (keep all) |

## Upgrading from 1.0.x

From 1.1.0 the file is served from the newest revision instead of per-line rows. Every earlier save already created a revision, so your current file keeps being served without any action. The old `app_ads_entries` table is no longer used. From 1.1.1 a package migration drops it. To pick that migration up in an app that published the migrations before, run:

```bash
composer update maya719/app-ads
php artisan vendor:publish --tag=app-ads-migrations   # copies only the new migration; existing files are skipped
php artisan migrate
```

## Testing

```bash
composer install
php vendor/bin/phpunit
```

## License

MIT
