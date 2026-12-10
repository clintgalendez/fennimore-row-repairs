# Plan

A live WordPress site for a fictional repair shop (see [DESIGN.md](DESIGN.md)) where
staff log repairs as tickets and customers check status with a ticket code plus
the last four digits of their phone number.

## Architecture

```
            GitHub (public, GPL-2.0-or-later)
   PR ──► CI: php -l · PHPCS (WPCS) · PHPUnit · theme.json schema · wp-env smoke · gitleaks
   merge to main ──► CI again ──► deploy job (needs all CI jobs, WASMER_TOKEN)
                                     │  wasmer app volume credentials (fetched per run)
                                     │  rclone sync over the volume's S3 endpoint
                                     ▼
   Wasmer Edge app "fennimore-row-repairs" (free plan, Wasmer-managed WordPress build)
      WordPress core 7.2, PHP 8.3     managed by Wasmer, untouched by us
      volume "wp-content" (persists)  /app/wp-content
         plugins/fennimore-repairs  ◄── synced from repo
         themes/fennimore           ◄── synced from repo
         plugins/wp-wasmer, other plugins, uploads   untouched
      MySQL                           managed by Wasmer

   Site state (pages, menus, settings, demo tickets) ◄── remote admin API (API key)
```

### Plugin `fennimore-repairs`

- **CPT `frr_ticket`**: not public, no front-end URLs, shown in wp-admin to users
  with `edit_posts`. Fields (post meta, edited in one meta box):
  - `code`: generated on first save, `FR-XXXX-XXXX` in Crockford base32 (40
    random bits from `random_int`), unique, and read-only after creation.
  - `device`: public-safe description, e.g. "Pixel 7: cracked screen".
  - `customer_name`: private and never in any public response.
  - `phone_hash`: an HMAC-SHA256 of the last 4 digits with a per-ticket random
    key. The digits themselves are never stored.
  - `status` + `history`: a list of `{status, time, note}`. `note` is an
    optional public line ("Screen ordered, due Thursday").
- **Status logic** (`Status` class, pure PHP, unit-tested): Received →
  Diagnosing → Waiting for parts → Ready → Collected. Staff can move
  forward any number of steps (skipping *Waiting for parts* is normal) and back
  one step to correct a mistake. *Collected* is final. Every change
  appends to the history.
- **REST `POST /fennimore/v1/lookup`** `{code, last4}`:
  - Requires the `wp_rest` nonce that the block prints into the page.
  - Rate limit: 5 attempts per 10 min per client IP and 10 failures per hour
    per ticket code (stops guessing spread over many IPs). Both are stored in
    transients keyed by a hash, never the raw IP.
  - Every failure returns **the same 404 body**: bad format, unknown code,
    wrong digits and bad nonce alike. Unknown codes still run one HMAC
    comparison so timing does not reveal which codes exist. The one exception is
    a hit rate limit, which returns 429 with "Too many tries, wait ten minutes
    or call us": it reveals nothing about any ticket.
  - A success returns only the code, device, status, history and collection
    hours. The response is `Cache-Control: no-store`.
- **Block `fennimore/repair-lookup`**: dynamic, with a PHP render. A plain-JS
  view script (no build step) handles the empty, loading, no-match,
  rate-limited and error states and renders one claim ticket per status. Without
  JS it shows a short message asking the customer to call.
- **Admin**: list columns for code, device and status; a filter by status;
  the code is printed large on the edit screen so staff can copy it onto the
  paper tag.

### Theme `fennimore`

A block theme with no build step. All tokens (colours, font families and faces, the
type scale, spacing, layout widths) live in `theme.json`. Templates: `index`,
`page`, `front-page`, `404`. Parts: header, footer. Page-specific
compositions are block patterns referenced from page content, so the
content stays editable but the styling stays in code. Self-hosted WOFF2
fonts. `style.css` holds only what `theme.json` cannot express: focus
ring, print styles, the ticket, stamp and holes, and reduced-motion. Includes
a favicon.

## Repo layout

```
.github/workflows/ci.yml        lint, PHPCS, PHPUnit, theme.json, smoke, gitleaks; deploy job on main
bin/deploy-volume.sh            sync plugin + theme into the wp-content volume (S3)
bin/smoke.sh                    boot check: block renders, lookup succeeds and fails identically
bin/seed-local.sh               local pages, menu and demo tickets (wp-env only)
bin/screenshots.mjs             design-review screenshots (Playwright)
bin/validate-theme-json.mjs     theme.json schema + "no raw colours in CSS" check
plugins/fennimore-repairs/      the plugin (+ tests/)
themes/fennimore/               the block theme
.wp-env.json                    local env (Docker): plugin + theme mapped in
composer.json, phpcs.xml.dist, phpunit.xml.dist, package.json
DESIGN.md PLAN.md README.md CREDITS.md LICENSE
docs/design-review/             critique + screenshots
```

## Deploy design

**What the live app actually is** (`wasmer app get`, 2026-12-10): the dashboard's
WordPress template creates a Wasmer-managed build (`anybuild.run/provider:
wordpress`, PHP 8.3, MySQL service). It is not a package we own. Its only
persistent storage is the volume `wp-content`, mounted at `/app/wp-content`.
Files outside the volume are rebuilt by Wasmer, so the plugin and theme have
to live in the volume.

**What changed from the first plan:** I had planned to ship our own package
with `wasmer deploy` and copy the code into the volume from a
`post-deployment` job. Replacing Wasmer's managed WordPress build with our own
package would also mean taking over the database wiring, the salts and the
Wasmer plugin integration. Wasmer's volume docs offer a smaller route: an S3
endpoint per volume (`wasmer app volume enable-s3`, then
`wasmer app volume credentials`). That endpoint is now enabled.

**Design:** after every CI job passes on a push to `main`, the `deploy` job in
`ci.yml`:
1. fetches the volume's S3 credentials with the `WASMER_TOKEN` secret. They
   are masked in the log and held only in env vars for that run;
2. `rclone sync`s exactly `plugins/fennimore-repairs` (tests excluded) and
   `themes/fennimore` into the volume. Uploads, other plugins, the Wasmer plugin
   and the database are never touched;
3. runs `wasmer app purge-cache` (see "Stale file sizes" below);
4. checks that the live `style.css`, `theme.json` and the block's `view.js`
   match this commit byte for byte, and that the front page answers 200;
5. looks up an unknown ticket from the runner and requires the no-match 404
   (a 429 there would mean the rate limit is not seeing real client IPs).

Changes are live as soon as they're written; no redeploy is needed. I tested
this on 2026-12-10: a probe file uploaded over S3 was served at
`/wp-content/...` within seconds, and returned 404 once deleted.

**Why GitHub Actions and the CLI rather than Wasmer for GitHub:** Wasmer for
GitHub builds and deploys the repository *as the app*. That would replace the
managed WordPress build, and its docs say nothing about waiting for CI. Our
repo isn't a WordPress app; it is a plugin and a theme that belong inside one.

**Stale file sizes (found 2026-12-10, fixed in PR #4):** after an S3
overwrite, running instances served the new content cut off at the old file's
length (a probe `v1` overwritten with `v2-much-longer-content` was served as
`v2-`, with or without deleting first). The live `functions.php` lost its
appended lines this way. Instances start from InstaBoot snapshots that hold
file metadata; `wasmer app purge-cache` deletes them, and the probe then read
correctly within 3 seconds. Every deploy now purges.

**Client IP behind the proxy (PR #5):** PHP sees every request from
`127.0.0.100`. The lookup's per-client limit therefore reads the rightmost
`X-Forwarded-For` hop when, and only when, the peer is loopback. Proven live:
with the old shared bucket exhausted from one machine, a lookup from the GitHub
runner still got a 404, and a spoofed `X-Forwarded-For` from the limited
machine still got a 429.

**Notes:** the volume is exposed as a single bucket named by its internal ID,
which the script finds by itself. Wasmer's S3 listing returns some directory
names in a form rclone calls "odd", but syncs and dry runs behave correctly.
Plugin activation and theme switching are site state, so the admin API handles
them rather than the deploy.

## Local environment and tests

- `wp-env` (Docker) maps the plugin and theme in. PHP is not installed on this
  machine, so Composer, PHPCS and PHPUnit run in `wp-env`'s `tests-cli` container
  locally and through `setup-php` in CI.
- PHPUnit: `Status` transitions (pure unit tests) and lookup integration tests
  using the WP test suite: valid lookup, wrong digits, unknown code, malformed
  input and missing nonce all give an identical body, rate-limit trips, and no PII
  in the response.
- Smoke test in CI: `wp-env start`, activate both, create a ticket with WP-CLI
  inside wp-env, `curl` the Track page and the REST endpoint, then assert.

## Site state

Site state goes through the site's remote admin API, never through files or the
deploy. Safe mode stays on. Take a database checkpoint before bulk changes and
dry-run every write that offers it. Build: the four pages + 404 content, the
primary menu, a static front page, permalinks `/%postname%/`, site title and
tagline, timezone, and demo tickets across all five statuses (invented
devices, no real people). The API's audit log supplies the README examples,
with anything sensitive redacted. The API key lives in an environment
variable, never in chat or the repo.

## Site state as built

Checkpoint first, then dry runs, then confirmed calls (safe mode on, Power
mode off): activate the plugin, switch to the theme, batch-create Home,
Services, Track my repair and Contact, set 11 options (name, tagline,
Europe/London, static front page, `/%postname%/`, comments closed, noindex),
replace the navigation, delete Sample Page, and create nine demo tickets in
one batch through the plugin's `frr_apply` meta. Changing
`permalink_structure` by option does not flush rewrite rules; unknown URLs then
redirected home. Emptying `rewrite_rules` (WordPress rebuilds it on the next
request) fixed that.

## Secrets

`.gitignore` existed before the first commit. The only CI secret is
`WASMER_TOKEN`; the volume's S3 keys are fetched at run time and masked. On
this machine the token lives in `~/.config/fennimore-repairs/secrets.env`
(mode 600, outside the repo). Wasmer manages the WordPress salts and the DB
credentials. The admin API key is kept in a local environment file. gitleaks
scans the full history in CI.

Incident, 2026-12-10: the first Wasmer token was printed into this session's
transcript by a format check (it never reached the repo or GitHub). It was
revoked and replaced the same day.

## What I asked of you

1. `gh auth login`, then `gh auth refresh -s workflow` (pushing workflow files).
2. A Wasmer account and a WordPress app from the dashboard template (free plan).
3. The first WordPress login; install and activate the admin API plugin.
4. A Wasmer access token, saved locally by you, never pasted into chat.
5. Generating the admin API key and saving it locally.

## Where the docs differ from the brief

- `docs.wasmer.io` has no WordPress quickstart page, and the Wasmer for GitHub
  page does not mention WordPress. That is why I chose CLI + Actions (above).
- The dashboard's WordPress app is a Wasmer-managed build, not the
  `wordpress-wasmer-starter` package. So deploys write into the volume over S3
  instead of running `wasmer deploy`.
- I could not read the free-tier limits on `wasmer.io/pricing`. The WordPress
  page says sites launch "with our Free plan". I will stop and ask if anything
  asks for payment.
- WP-CLI/SSH are Pro-only (as the brief says), so nothing here depends on them.
- WordPress 7.2 is the current stable release.

## Risks

- **Client IP behind Wasmer's proxy:** if every request arrives from one IP,
  the per-IP limit becomes global. I will check the headers on the live site and
  trust a forwarded header only if Wasmer sets it.
- **Cached pages and the form token:** the lookup's form token is valid for
  12–24 hours. A page cached longer than that would fail every lookup, so check
  the cache headers on the live site.
- **Wasmer could change the managed build** (for example the mount path). The
  deploy job's live `style.css` check would fail loudly if our files stopped
  being served.
