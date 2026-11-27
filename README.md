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
the repo.

## Run it

```bash
composer run dev
```

That starts the PHP dev server (http://localhost:8000), the Vite dev server and the
queue worker together. On Windows, MySQL must be running (`Get-Service MySQL84`).

## What works now

Sign in, open **My sites**, and add a business: name and city are required; a website,
up to 10 links, notes and up to 5 files (PDF, text, CSV, Word, images; 10 MB each) are
optional. Each input becomes a `sources` row, so every later fact can point at where it
came from. Uploaded files stay on the private disk and are served only to their owner.
Nothing is generated yet — reading the sources is Phase 3.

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
- [ ] Phase 3 — source readers
- [ ] Phase 4 — fact resolution
- [ ] Phase 5 — AI generation + fact guard
- [ ] Phase 6 — editor + regenerate one section
- [ ] Phase 7 — publish + public renderer
- [ ] Phase 8 — UI polish
- [ ] Phase 9 — README, DECISIONS, tests, deploy notes
