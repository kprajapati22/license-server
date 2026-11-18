# RankPilot AI – license server

A small Laravel 12 app that **the RankPilot author** runs (never shipped to buyers;
`/license-server` is `export-ignore`d from the CodeCanyon zip). It:

- checks Envato purchase codes with the Envato API (your token stays here),
- allows **one live domain per purchase code** (localhost, private IPs, `.test` /
  `.local` / `.localhost` / `.example` / `.invalid`, and `staging.` / `stage.` /
  `dev.` / `test.` subdomains of the licensed domain never count),
- serves **signed** update packages to activated installs (one-click updater).

Installs keep working when this server is down: the license shows "not verified"
and only updates wait.

## Deploy (shared hosting is fine)

1. Upload this folder to a subdomain, e.g. `license.yourdomain.com`, with the
   document root on `public/`. Run `composer install --no-dev` (or upload `vendor/`).
2. Copy `.env.example` to `.env`, then set:
   - `APP_URL=https://license.yourdomain.com`, `APP_ENV=production`, `APP_DEBUG=false`
   - `php artisan key:generate`
   - a database (`DB_CONNECTION=mysql` …, or keep sqlite)
   - `ENVATO_TOKEN` – personal token from https://build.envato.com/create-token/
     with the permission **"View your items' sales history"**
   - `ENVATO_ITEM_ID` – the number in your CodeCanyon item URL
3. `php artisan migrate --force`
4. In the RankPilot repo, set the server URL in `config/rankpilot.php`
   (`license.server`) **before building the release** buyers will install.

No cron or queue is needed.

## Publishing an update

On your computer (RankPilot repo):

```
powershell -ExecutionPolicy Bypass -File scripts/release.ps1
```

This builds `release/rankpilot-ai-<version>.zip` and signs it into
`rankpilot-ai-<version>.zip.sig` with your private key
(`%USERPROFILE%\.rankpilot\release-signing.key`). Upload both files and a short
changelog to this server, then:

```
php artisan release:add rankpilot-ai-1.0.4.zip --ver=1.0.4 --changelog=notes-1.0.4.md
```

`release:add` refuses a package whose signature does not match
`resources/release-signing.pub`, and every install checks the same signature
before installing. Add `--draft` to upload first and `php artisan release:publish 1.0.4`
later.

**Back up the private key.** Without it, no update can ever be signed for the
installs that already exist. Never put it on this server or in git.

## Support commands

```
php artisan license:find 5e6f               # by the last 4 characters of a code, or a buyer name
php artisan license:release <code> [domain] # buyer moves to a new domain
php artisan license:revoke <code> [--undo]  # refund / abuse
php artisan release:list
php artisan release:publish <version> [--unpublish]
```

A sale that disappears from Envato (refund) is revoked automatically at its next
check (every 7 days).

## API (used by `App\Services\License\LicenseClient`)

All `POST` JSON, throttled per IP. Errors: `{"error": "<code>", "message": "…"}`.

| Endpoint | Body | Answer |
|---|---|---|
| `/api/v1/licenses/activate` | `purchase_code, domain, install_id, app_version` | `{status, token, buyer, license_type, supported_until}`; 422 `invalid_code`, 409 `domain_taken` (+`domain`), 403 `revoked`, 503 `envato_unavailable` |
| `/api/v1/licenses/check` | `purchase_code, domain, token, app_version` | `{status: active}`; 403 `invalid_token` / `revoked` |
| `/api/v1/licenses/deactivate` | `purchase_code, domain, token` | `{status: released}` |
| `/api/v1/updates/latest` | `purchase_code, domain, token, app_version` | `{update: null}` or `{update: {version, changelog, size, sha256, signature, min_php, released_at, download_url}}` (link valid 30 min) |

Purchase codes are never stored: only their SHA-256 and last 4 characters.
Activation tokens are stored hashed.

## Tests

```
php vendor/bin/pest
```
