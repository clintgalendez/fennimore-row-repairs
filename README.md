# Fennimore Row Repairs

[![CI](https://github.com/clintgalendez/fennimore-row-repairs/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/clintgalendez/fennimore-row-repairs/actions/workflows/ci.yml)

**Live:** https://fennimore-row-repairs.wasmer.app

A WordPress site for a fictional repair shop, built so customers can check on a
repair themselves instead of phoning to ask "is it ready yet?".

- Staff log each repair as a ticket in wp-admin and move it through
  **Received → Diagnosing → Waiting for parts → Ready → Collected**, with a
  dated note at each step.
- A customer enters the ticket number from their stub plus the last four digits
  of their phone number on [Track my repair](https://fennimore-row-repairs.wasmer.app/track-my-repair/)
  and sees the current status and history, laid out like the shop's paper
  claim ticket. It prints cleanly.
- Nothing personal is exposed: no name or phone number ever leaves the
  server, and the phone digits are stored only as a per-ticket keyed hash.
- The lookup resists guessing: a form token, a per-client limit (5 tries per
  10 minutes), a per-ticket limit, and one identical "no match" answer for
  every failure (wrong digits, unknown code, bad token, bad format).

Try it with ticket **FR-3290-PWE8** and digits **7150** (status: Ready). The
shop, its owner, address, phone number and tickets are all invented.

| Track my repair: Ready (1280 px) | Home (360 px) | No match (360 px) |
|---|---|---|
| ![](docs/design-review/screenshots/track-ready-1280.png) | ![](docs/design-review/screenshots/home-360.png) | ![](docs/design-review/screenshots/track-no-match-360.png) |

All 40 screenshots (every page and every lookup state at 360, 768 and 1280 px)
are in [`docs/design-review/screenshots`](docs/design-review/screenshots).

## Architecture

```mermaid
flowchart LR
  dev[Pull request] --> ci
  subgraph GH[GitHub Actions]
    ci[CI: php -l, PHPCS WordPress, PHPUnit,<br>theme.json schema, wp-env smoke, gitleaks]
    deploy[deploy job<br>main only, after CI]
  end
  ci -- merge to main --> deploy
  deploy -- "rclone sync over S3<br>(keys fetched per run with WASMER_TOKEN)" --> vol
  deploy -- "wasmer app purge-cache" --> app
  subgraph W[Wasmer Edge, free plan]
    app[WordPress 7.2 / PHP 8.3<br>managed by Wasmer]
    vol[(volume wp-content<br>plugins/fennimore-repairs<br>themes/fennimore)]
    db[(MySQL)]
    app --- vol
    app --- db
  end
  admin[Remote admin API<br>pages, menu, settings, tickets] -- "HTTPS, API key" --> app
  visitor[Customer] -- "POST /wp-json/fennimore/v1/lookup" --> app
```

| Path | What it is |
|---|---|
| [`plugins/fennimore-repairs`](plugins/fennimore-repairs) | Ticket post type, status workflow, staff screens, the lookup REST endpoint and the `fennimore/repair-lookup` block. PHPUnit tests in `tests/`. |
| [`themes/fennimore`](themes/fennimore) | Small block theme. Every design token lives in `theme.json`; CI rejects raw colours in `style.css`. Fonts are self-hosted. |
| [`.github/workflows/ci.yml`](.github/workflows/ci.yml) | CI on every PR and push; the deploy job on `main`. |
| [`bin/`](bin) | `deploy-volume.sh`, `smoke.sh`, `seed-local.sh`, `screenshots.mjs`, `validate-theme-json.mjs` |
| [`DESIGN.md`](DESIGN.md), [`PLAN.md`](PLAN.md), [`CREDITS.md`](CREDITS.md) | Design brief, plan and decisions, credits. |
| [`docs/design-review`](docs/design-review) | The critique (four rounds) and screenshots. |

## Local setup

Needs Docker, Node 20+ and (optionally) PHP 8.1+; Composer can run in Docker.

```sh
npm install
docker run --rm -v "$PWD":/app -w /app composer:2 install
npx wp-env start                 # http://localhost:8888, admin / password
bash bin/seed-local.sh           # pages, menu and nine demo tickets; prints codes
npm run test:php                 # PHPUnit inside wp-env
bash bin/smoke.sh                # boot + lookup smoke test
docker run --rm -v "$PWD":/app -w /app composer:2 vendor/bin/phpcs
node bin/validate-theme-json.mjs
```

## How deploys work

On Wasmer only the `wp-content` volume survives redeploys, and the dashboard's
WordPress app is a Wasmer-managed build rather than a package we own. So the
repo never ships WordPress. It ships a plugin and a theme into the volume:

1. A pull request runs CI. Nothing deploys from a PR.
2. Merging to `main` runs CI again; when every job passes, the `deploy` job
   fetches the volume's S3 credentials with the `WASMER_TOKEN` secret (masked,
   never stored) and `rclone sync`s exactly `plugins/fennimore-repairs` and
   `themes/fennimore`. Uploads, other plugins and the database are untouched.
3. It runs `wasmer app purge-cache`. Without this, running instances served
   changed files cut off at their old length (details in PLAN.md).
4. It checks the live files byte for byte, the front page, and a live lookup.

There is no manual step. Site state (pages, settings, tickets) is not part of
the deploy; it is managed through the site's admin API (see below).

## Design concept

The shop's paper claim ticket is the whole design system: hairline rules,
perforated (dashed) dividers, a numbered stub, punched holes for progress, and
one red rubber stamp used only for *Ready to collect*, for actions and for
errors. Archivo carries the type (condensed for headings, normal width for
text); a monospace face appears only for ticket codes. No photographs, no
cards, no icon sets. See [DESIGN.md](DESIGN.md) and the
[critique](docs/design-review/CRITIQUE.md).

Lighthouse, mobile, live site: performance 99–100, accessibility 100, best
practices 100 on Home, Services, Track and Contact. (SEO scores 58 because
the fictional site is deliberately set to noindex.)

## Managing the site state

Code reaches the site only through git and CI. Everything else (pages, the
menu, settings and the demo tickets) is site state, and it was built through
a remote admin API that the site exposes to an API key, not by hand in
wp-admin and never by editing files on the server. That API keeps an undo
journal and an audit log, refuses destructive calls until they are explicitly
confirmed, and offers a dry run for every write.

The working pattern was database checkpoint → dry run → confirmed call. The
order the site was built in, from its audit log (times UTC):

```text
01:25:27 create checkpoint    "Before site build: activate plugin+theme, pages, menu, settings, demo tickets"
01:25:58 activate plugin      fennimore-repairs/fennimore-repairs.php   (confirmed)
01:25:59 switch theme         fennimore                                 (confirmed)
01:27     create pages        Home, Services, Track my repair, Contact  (one batch)
01:28:32 update options       blogname, tagline, Europe/London, static front page, /%postname%/, …
01:32:51 update navigation    Services · Track my repair · Contact
01:32:58 delete page          Sample Page                               (confirmed)
01:33     create tickets      nine tickets across all five statuses     (one batch)
```

Demo tickets went in through the plugin's `frr_apply` meta, so the same
validation that guards the staff screen guarded the import.

## License

GPL-2.0-or-later. Fonts: SIL Open Font License 1.1 (see [CREDITS.md](CREDITS.md)).
