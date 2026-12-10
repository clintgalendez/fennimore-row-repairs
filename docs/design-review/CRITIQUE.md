# Design review

The pages were screenshotted at 360, 768 and 1280 px by `bin/screenshots.mjs`.
This covers Home, Services, Contact and the 404 page, plus every Track state:
empty, form errors, loading, no match, each of the five statuses, and the
print view of a *Ready* ticket. The pages were reviewed against DESIGN.md and
the banned list. The final set is in `screenshots/`, and a sample of round 1
is in `round-1/`.

Screenshots were taken locally (wp-env, WordPress 7.2) on 2026-12-10. The
live run is recorded in the README.

## Round 1

| # | Where | Finding | Fix |
|---|---|---|---|
| 1 | All pages, nav | "Sample Page" is in the menu, and the navigation is core's page-list fallback. That is a giveaway of an unconfigured install. | Site state: delete the sample page and build a real `wp_navigation` menu (Services · Track my repair · Contact). Done in `bin/seed-local.sh` locally and through the admin API on the live site. |
| 2 | Track, ticket stub (screen and print) | The ticket code breaks mid-code (`FR-PEH7-` / `3BB7`). A claim code must never wrap. | `white-space: nowrap` on the code; stub column widened from 11rem to 13.5rem. |
| 3 | Track, 360 px | The five hole labels collide ("Diagnosing" runs into "Waiting for parts"). | Fixed in round 2 (see 2b). |
| 4 | Footer, 1280 px | The two footer columns have no gutter ("Easthollow" touches "Open"). | Column gap set to spacing 70 on the footer's flex row. |
| 5 | Track form | The 10 px black left bar is a generic "callout" look that doesn't come from the ticket concept. It also repeats the left bar on the Services note. | The form gets a perforated top edge instead, so it reads as a blank ticket. The Services note keeps the only left bar. |
| 6 | Home | Apart from the header's perforation, the concept doesn't appear on Home. The tracking prompt is a plain sentence. | The tracking prompt becomes a stub strip between two perforations. It shows what a ticket number looks like, in the mono face. |
| 7 | Short pages | There is a large dead gap above the footer. | The footer's top margin drops one step on the scale (90 → 80). |

Checked and kept: red is used only for buttons, errors, the *Ready* stamp
and the *Ready* hole, as DESIGN.md assigns it. Headings and copy are
left-aligned. No pattern repeats down a page: Home goes hero → two lists →
numbered stages → a find-us row; Services is three tables and a note. There
are no images, icons, gradients, shadows, rounded cards or motion.

## Round 2

Every round-1 fix held. Three new findings:

| # | Where | Finding | Fix |
|---|---|---|---|
| 2a | Home, 768 px | The example code in the new stub strip wraps mid-code. | `nowrap` on the code. |
| 2b | Track, 768/1280 px | On the horizontal row of holes, the bold current label still touches its neighbour. | The holes become a vertical punch column at every width, like the punch row on a real tag. It can't collide, and it reads top-down in workflow order. |
| 2c | Track, print | The string hole prints in grey (`edge`) while everything else is black. | The hole uses the print ink token in `@media print`. |

## Round 3

No new findings. The screenshot run reported no console errors. The deliberate
404s (the 404 page and the no-match lookup) are excluded by URL.

## Round 4: the live site

Taken on https://fennimore-row-repairs.wasmer.app against the real demo
tickets (the screenshots in `screenshots/` are from this round). The layout
matched the local rounds; two findings:

| # | Where | Finding | Fix |
|---|---|---|---|
| 4a | 404 page | "Error 404" was set in the monospace face, which DESIGN.md reserves for ticket codes. | Small caps label in Archivo, like the other section labels. |
| 4b | Track, history | Demo history times read 01:33, which is odd for a shop open 9 to 6. Correct for Europe/London; the demo data was created at night. | Left as data, not design. Noted as a follow-up for the demo tickets. |

Lighthouse (mobile, live): performance 99–100, accessibility 100, best
practices 100 on Home, Services, Track and Contact. SEO 58 only because the
site is set to noindex (it is fictional) and has no meta description.

## Still open (deliberately)

- The stub label "Fennimore Row Repairs · Claim ticket" breaks onto three lines
  in the 13.5rem stub. It reads like a printed stub, so I've left it.
- The site has no photographs, a decision made in DESIGN.md. A real
  photograph of the bench (openly licensed, credited) would help Home if one
  is ever taken.
