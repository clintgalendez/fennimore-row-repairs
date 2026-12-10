# Design: Fennimore Row Repairs

> Fennimore Row Repairs, its owner, address and phone number are invented for a
> portfolio project. The site says so in its footer.

## The shop

**Margit Osei** opened the shop in 2011 in a former tram-depot ticket office at
14 Fennimore Row, Easthollow. There is one long workbench, two technicians,
a back wall of parts drawers and a pegboard of claim-ticket stubs. Fifteen
years of the same routine: a device comes in, gets a numbered paper tag tied
to it, and the customer keeps the stub.

- **Fixes:** phone and tablet screens, batteries, charging ports; laptop
  keyboards, hinges, fans and SSD upgrades; game-controller drift; wired and
  wireless headphones; turntables and cassette decks.
- **Refuses, and says why:** microwave ovens (high-voltage capacitors), anything
  with a swollen battery that arrives in a bag (it goes to the council
  hazardous-waste point), vapes, carrier unlocking without proof of ownership,
  and data recovery from failed SSDs (referred to a clean-room lab).

The voice is Margit's: short sentences, real prices, no promises she can't keep.

## Concept: the claim ticket

Everything comes from the two-part paper repair tag: a numbered **stub** the
customer keeps and a **tag** that stays on the device. A ticket has a printed
number, ruled fields, a perforation, punched holes, and a rubber stamp when
something important happens. Those are the only devices the site uses:

- **Rules and perforations** divide content, not boxes and shadows.
- **The ticket number** is the one place monospace appears.
- **Punched holes** show progress: one hole per stage, punched once a stage is done.
- **The stamp** (a red rectangle with set capitals, tilted 1.5°) marks *Ready to
  collect* and nothing else.

The lookup result *is* a stub: number, device, dated history lines and holes. It
prints on one A5/A4 page in black only.

## Type

- **Archivo** (Omnibus-Type, SIL OFL), variable width and weight. Condensed
  (wdth 75, wght 700) for headings, like the numerals on a ticket. Normal width
  (wght 400/600) for text. This is one family doing two jobs.
- **IBM Plex Mono** (SIL OFL), Medium only, for ticket codes and the code
  input. Nowhere else. The subset is renamed "Fennimore Mono" because "Plex"
  is a Reserved Font Name and the OFL forbids it on modified versions.
- Both are self-hosted as WOFF2 in the theme. No font CDN.
- Scale: 1.25 ratio from an 18 px base, as `clamp()` steps: 14.4 · 18 · 22.5 ·
  28 · 35 · 44 · 55. Prose measure is `66ch` (inside 45–75). Body line-height
  1.55, headings 1.05.

## Palette (one neutral range + one accent)

| Token | Hex | Job |
|---|---|---|
| `paper` | `#F4EFE4` | Page background: manila card stock |
| `ticket` | `#FBF8F1` | Ticket face, form fields |
| `rule` | `#C9BFAE` | Perforations and hairlines (decorative only) |
| `edge` | `#7A7062` | Field borders, unpunched holes (≥3:1 on paper) |
| `muted` | `#5E564B` | Secondary text, timestamps, *Collected* tickets |
| `ink` | `#1F1B16` | Text, punched holes, focus ring |
| `stamp` | `#B0201A` | **Action and attention only:** primary button, links on hover, the *Ready* stamp, form errors |

Every text pair is AA or better (`stamp` on `paper` 5.9:1, `muted` on `paper`
6.3:1). Colour is never the only signal: status is also written out and shown
by the holes.

## Spacing

A 4 px base: `4 · 8 · 12 · 16 · 24 · 32 · 48 · 72 · 112`. Sections use 48,
72 and 112 on purpose, unevenly, depending on how much the next idea differs.
The radius is 2 px for fields and 0 for everything else.

## Layout

The layout is left-aligned on a 12-column grid with a wide left margin, like
a ticket's stub column, where labels sit. Each page is composed for what it holds:

- **Home:** a plain statement of what the shop does and its hours, a "fix /
  won't fix" pair of lists, the five stages as a ruled sequence, and the
  address.
- **Services:** a price board (a real table) grouped by device, with turnaround
  times and the parts-unavailable policy.
- **Track my repair:** a narrow form set like a stub, then the result ticket.
- **Contact:** the hours table, address, phone and email. No form, no map embed.

## Deliberately left out

Photographs (there are no stock photos to fall back on, and the type carries the
design), icons, dark mode, shadows, rounded cards, gradients, hero buttons,
carousels, testimonials, a blog, animation beyond a 120 ms colour change
(off under `prefers-reduced-motion`), and third-party embeds of any kind.
