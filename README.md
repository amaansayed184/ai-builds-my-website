# AI Builds My Website

A business owner pastes what they have — a name and city, social links, a Google
listing, a PDF price list, some photos — and the app reads those sources, searches the
web, and uses AI to build a real website they can edit, regenerate section by section,
and publish to a public URL.

Internship assignment. Deadline: 30 November 2026.

**The one rule that shapes everything:** the app never invents facts. Every phone
number, address, price and opening hour is stored with its source and a status, and
anything unconfirmed is never published. See [knowledge.md](knowledge.md).

## Stack

| Piece        | Choice                                                                                        |
| ------------ | --------------------------------------------------------------------------------------------- |
| Framework    | Laravel 13 (13.44.1)                                                                          |
| PHP          | 8.5.13                                                                                        |
| Database     | MySQL 8.4.9 (Windows service `MySQL84`)                                                       |
| Builder UI   | Inertia 3 + React 19 + TypeScript, Tailwind 4, shadcn/ui (official Laravel React starter kit) |
| Public sites | Server-rendered Blade, served at `/s/{slug}`, light GSAP via CDN                              |
| AI           | Google Gemini, behind one `AiClient` class, structured JSON output                            |
| Queue        | Database queue (`QUEUE_CONNECTION=database`), UI polls for progress                           |

## Requirements

- PHP >= 8.3 with: ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl,
  pcre, pdo_mysql, session, tokenizer, xml, zip, gd
- Composer 2
- Node >= 20.19 and npm
- MySQL 8

## Setup

```bash
composer install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
# create the database, then set DB_* in .env
php artisan migrate
npm install
npm run build
```

Add your Gemini key to `.env` (`GEMINI_API_KEY=`, `GEMINI_MODEL=`). Keys never go in
the repo. Email verification is offered in Settings but is **not** required: sign up with
any address and use the app immediately, so grading needs no inbox.

## Run it

```bash
composer run dev
```

That starts the PHP dev server (http://localhost:8000), the Vite dev server and any
other dev processes the starter kit wires up. Reading needs the queue worker; if it is
not running, start it yourself in a second terminal:

```bash
php artisan queue:work
```

On Windows, MySQL must be running (`Get-Service MySQL84`).

## What works now

Sign in, open **My sites**, and add a business: name and city are required; a website,
up to 10 links, notes and up to 5 files (PDF, text, CSV, Word, images; 10 MB each) are
optional. Each input becomes a `sources` row, so every later fact can point at where it
came from. Uploaded files stay on the private disk and are served only to their owner.

Then press **Read my sources**. In the background the app reads text and CSV files,
PDFs (pure PHP), Word documents and photos, fetches each link through an SSRF guard,
searches the web with Gemini's Google Search tool, and pulls business facts out of every
source into the `facts` table. The page polls while this runs and shows each source as
reading, read, blocked or failed, with a plain reason. Login walls and robot blocks are
recorded as blocked, never bypassed.

If the queue worker dies mid-read, sources no longer sit on "Reading" forever: the
failed job (or, if nothing ever ran, the page after ten quiet minutes) marks them
failed with a plain reason, and **Read again** restarts the pipeline.

Then press **Review what we found**. Every fact is shown with the source it came from.
The same value written two ways is one fact: `+962 79 123 4567` and `079 123 4567` are
merged and both sources are kept. Two genuinely different values for a single-valued
field (phone, email, address, city, hours, year founded) become a **conflict**: both
are shown side by side with a question, the site turns _Needs your input_ and nothing is
picked for you. You confirm or reject each fact, pick one side of a conflict, or type
the right value yourself (which counts as confirmed). Facts found online must be
confirmed before **Looks right — build my site** is enabled.

That button queues the writing step. The AI gets one strict-JSON request containing only
your confirmed facts: it writes the hero, about, services and contact wording, while the
app copies the phone, email, address, hours and social links into the contact section
straight from the facts. Before anything is saved, a **fact guard** reads the copy
sentence by sentence and deletes any sentence containing a phone number, email, address,
price, date or boast ("best", "award-winning") that no confirmed fact supports, noting
each removal on the section. Building twice replaces the sections and keeps a version of
each.

Every section on the site page has an **Edit** link. There you can rewrite the text
yourself — each save is stored as a new version — or press **Write a new version** to have
the AI rewrite just that section: it receives your confirmed facts plus the current copy
as context, its answer goes through the same fact guard, and every other section stays
exactly as it was. Contact details are shown read-only there, because they are copied
from facts rather than written.

When the site looks right, press **Publish**. It gets a public address like `/s/your-business`
that anyone can open without an account. That page is a plain Blade template — it prints
the same sections you edited, with contact details read from your **confirmed** facts at
the moment the page loads, so a fact you later reject or unconfirm disappears from the
public page immediately. Publishing is refused while the site has no pages or while an
important fact is still unconfirmed. **Unpublish** takes the page offline and keeps the
address for next time. The page uses GSAP for small scroll reveals; the text is visible
without JavaScript and motion is skipped for anyone who asks for reduced motion.

## Where things live

```
app/               Laravel app code (models, policies, jobs, services, AI client)
database/          migrations, factories, seeders
resources/js/      builder UI: Inertia pages + React components
resources/views/   Blade templates, including the generated public sites
routes/            web.php (builder), settings.php (auth), console.php
knowledge.md       hard rules (facts, sources, security)
design-notes.md    UI direction borrowed from the reference sites
DECISIONS.md       key choices, what was cut, what's next
docs/              phase-by-phase notes (added as phases land)
```

## Progress

- [x] Phase 0 — environment audit
- [x] Phase 1 — scaffold, MySQL, docs, first commit
- [x] Phase 2 — data model + intake UI
- [x] Phase 3 — source readers + web search + fact extraction
- [x] Phase 4 — normalisation, conflicts, review screen, gate
- [x] Phase 5 — AI generation + strict JSON + fact guard
- [x] Phase 6 — section editor + single-section regeneration
- [x] Phase 7 — publish + Blade renderer + GSAP reveals
- [ ] Phase 8 — UI polish
- [ ] Phase 9 — README, DECISIONS, tests, deploy notes
