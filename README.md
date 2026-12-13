# License server (RankPilot AI and the author's other products)

A small Laravel 12 app that **the author** runs (never shipped to buyers;
`/license-server` is `export-ignore`d from the CodeCanyon zip). One server
handles **every product** you sell on Envato. It:

- checks Envato purchase codes with the Envato API (your token stays here);
  a code only works for the product it was bought for,
- allows **one live domain per purchase code** (localhost, private IPs, `.test` /
  `.local` / `.localhost` / `.example` / `.invalid`, and `staging.` / `stage.` /
  `dev.` / `test.` subdomains of the licensed domain never count),
- serves **signed** update packages to activated installs (one-click updater),
  separately per product.

Installs keep working when this server is down: the license shows "not verified"
and only updates wait.

## Deploy (shared hosting is fine)

1. Upload this folder to a subdomain, e.g. `license.wpeliteplugins.com`, with the
   document root on `public/`. Run `composer install --no-dev` (or upload `vendor/`).
2. Copy `.env.example` to `.env`, then set:
   - `APP_URL=https://license.wpeliteplugins.com`, `APP_ENV=production`, `APP_DEBUG=false`
   - `php artisan key:generate`
   - a database (`DB_CONNECTION=mysql` …, or keep sqlite)
   - `ENVATO_TOKEN` – personal token from https://build.envato.com/create-token/
     with the permission **"View your items' sales history"** (one token for all items)
3. `php artisan migrate --force`
4. Add your products (see below), e.g. `php artisan product:save rankpilot-ai "RankPilot AI"`.
5. Each product's repo has this server's URL in its config (RankPilot:
   `config/rankpilot.php` › `license.server`), set **before building the release**
   buyers will install.

No cron or queue is needed.

## Products

```
php artisan product:save rankpilot-ai "RankPilot AI"                # new product, pre-launch
php artisan product:save rankpilot-ai "RankPilot AI" --item=12345678  # after Envato approves the item
php artisan product:save seo-plugin "SEO Plugin" --public-key=seo.pub # own signing key (optional)
php artisan product:list
```

- The **slug** is what installs send (`product` in every API call; RankPilot sends
  `rankpilot-ai`). Calls without one are the `LICENSE_DEFAULT_PRODUCT` (`rankpilot-ai`).
- **Pre-launch:** a product without an item id is not on sale yet. Activation answers
  `503 not_launched` without asking Envato, so the install (e.g. by an Envato
  reviewer) finishes with the license "unverified". Set `--item` right after the item
  is approved: from then on codes are checked for real, and installs re-check by
  themselves.
- **Signing keys:** by default every product uses `resources/release-signing.pub`.
  `--public-key` gives a product its own key, so a leaked key only affects that product.
  A signature covers `"<slug>\n<version>\n<sha256>"`, so a package signed for one
  product is never accepted for another.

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
php artisan release:add seo-plugin-2.1.0.zip --product=seo-plugin   # another product
```

Each product has its own version list; `--product` defaults to `rankpilot-ai`.

`release:add` refuses a package whose signature does not match
the product's public key, and every install checks the same signature
before installing. Add `--draft` to upload first and `php artisan release:publish 1.0.4`
(`--product=…` for other products) later.

**Back up the private key.** Without it, no update can ever be signed for the
installs that already exist. Never put it on this server or in git.

### From GitHub Actions

RankPilot's release workflow (`.github/workflows/release.yml` in that repo)
uploads signed packages here by itself:

```
POST /api/v1/releases
Authorization: Bearer <RELEASE_UPLOAD_TOKEN>
multipart: product, version, package (zip), signature (base64), changelog, min_php
```

Set `RELEASE_UPLOAD_TOKEN` in `.env` (empty turns uploads off) and give the
workflow the same value. The signature is checked like `release:add`; the
upload is always a **draft** (publish it on the admin Releases page), and a
version that is already published is refused (`409 version_exists`). Uploads
up to `RELEASE_UPLOAD_MAX_KB` (default 200 MB), within PHP's upload limits.

## Web panel (`/admin`)

A small admin area for day-to-day support, at `https://<server>/admin`. There is no sign-up page; add an admin on the server (it asks for the password, so it never ends up in the shell history; run it again to set a new password):

```bash
php artisan admin:create you@example.com
```

- **Dashboard:** live installs, licenses and the latest release per product, and recent activity.
- **Licenses:** search by the last 4 characters of the code, the full code, the buyer's Envato name or a domain. Release a domain so the buyer can move, revoke or restore a license, keep a note.
- **Products:** add a product, set its Envato item id (ends pre-launch) or its own signing key. The slug can't change, because installs send it.
- **Releases:** publish a draft or withdraw a release. Uploading stays `release:add`, which checks the signature.

Sign-in is limited to 5 wrong passwords per email and IP per minute. The commands below still work and do the same things.

## Support commands

```
php artisan license:find 5e6f               # by the last 4 characters of a code, or a buyer name
php artisan license:release <code> [domain] # buyer moves to a new domain
php artisan license:revoke <code> [--undo]  # refund / abuse
php artisan release:list [--product=<slug>]
php artisan release:publish <version> [--product=<slug>] [--unpublish]
```

A sale that disappears from Envato (refund) is revoked automatically at its next
check (every 7 days).

## API (used by `App\Services\License\LicenseClient`)

All `POST` JSON, throttled per IP. Every body may carry `product` (slug; default
`rankpilot-ai`); an unknown one answers 422 `unknown_product`.
Errors: `{"error": "<code>", "message": "…"}`.

| Endpoint | Body | Answer |
|---|---|---|
| `/api/v1/licenses/activate` | `purchase_code, domain, install_id, app_version` | `{status, token, buyer, license_type, supported_until}`; 422 `invalid_code`, 409 `domain_taken` (+`domain`), 403 `revoked`, 503 `envato_unavailable`, 503 `not_launched` (pre-launch) |
| `/api/v1/licenses/check` | `purchase_code, domain, token, app_version` | `{status: active}`; 403 `invalid_token` / `revoked` |
| `/api/v1/licenses/deactivate` | `purchase_code, domain, token` | `{status: released}` |
| `/api/v1/updates/latest` | `purchase_code, domain, token, app_version` | `{update: null}` or `{update: {version, changelog, size, sha256, signature, min_php, released_at, download_url}}` (link valid 30 min) |

Purchase codes are never stored: only their SHA-256 and last 4 characters.
Activation tokens are stored hashed.

## Tests

```
php vendor/bin/pest
```

## Behind Cloudflare

The site runs behind Cloudflare, so the server sees Cloudflare's addresses. The app
believes `X-Forwarded-For` only from Cloudflare's IP ranges (`license.trusted_proxies`),
so the per-IP rate limits and the admin login lockout count real visitors. Requests
sent straight to the server's IP keep their own address. If the site moves off
Cloudflare, set `TRUSTED_PROXIES` in `.env` (comma-separated IPs/CIDRs) to the new proxy.
Cloudflare's list changes rarely; check https://www.cloudflare.com/ips/ once a year.

## Admin security, action log and alerts

- **Two-factor sign-in:** Account (click your email at the top right) › Set up two-factor sign-in.
  Scan the QR code with an authenticator app and confirm with a code; save the 8 recovery codes
  (each signs in once). Turning it off or making new recovery codes needs the password.
  Lost phone and codes: `php artisan admin:2fa-reset you@example.com` on the server.
- **Activity:** every sign-in (and failed one), license, product and release change, from the panel,
  server commands and the upload API, with who, when and from which IP. Purchase codes, tokens and
  secrets are never recorded; licenses show as `…abcd (buyer)`.
- **Error emails:** set `ALERT_EMAIL` and the `MAIL_*` settings in `.env`; every error the server logs
  is emailed (the same error at most once per `ALERT_MINUTES`, default 60). Only the message, the
  error's class and place and the request path are sent, never log context or request data.
  Test: `php artisan alert:test`.
- **Uptime:** `GET /up` answers 200 only when PHP, the database and `storage/app` work. Point an
  outside monitor (UptimeRobot, Better Stack) at `https://<license host>/up`.

