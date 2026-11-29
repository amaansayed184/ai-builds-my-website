# AI Builds My Website

A business owner pastes what they have — a name and city, social links, a Google
listing, a PDF price list, some photos — and the app reads those sources, searches the
web, and uses AI to build a real website they can edit, regenerate section by section,
and publish to a public URL.

Internship assignment. Deadline: 30 November 2026.

**The one rule that shapes everything:** the app never invents facts. Every phone
number, address, price and opening hour is stored with its source and a status, and
anything unconfirmed is never published. See [knowledge.md](knowledge.md).

## What it does

1. **Intake** — name and city (required), plus any website, social links, notes and files
   (PDF, text, CSV, Word, images; 10 MB each, 5 files).
2. **Reading** — text/CSV/PDF/DOCX are parsed in pure PHP, photos go through Gemini's
   vision, links are fetched behind an SSRF guard, and a web search adds public context.
   Blocked sources are reported as blocked with a plain reason, never guessed.
3. **Review** — every fact shows where it came from. The same value written two ways is
   one fact; two different values for one field become a conflict with a question. The
   owner confirms, rejects, or types the right value. Nothing is built before that.
4. **Writing** — one strict-JSON AI call writes hero, about, services and contact prose
   from confirmed facts only. Phone, email, address, hours and social links are copied
   from the facts table, never written by the model. A fact guard strips any sentence
   with an unsupported number, price, year, email, link, address or boast.
5. **Editing** — edit any section by hand (each save is a version), or have the AI
   rewrite just that one section with an optional instruction.
6. **Publishing** — a public Blade page at `/s/{slug}`, no account needed, reading
   confirmed facts live, with GSAP scroll reveals that are purely decorative.

## Stack

| Piece        | Choice                                                                                        |
| ------------ | --------------------------------------------------------------------------------------------- |
| Framework    | Laravel 13 (13.44.1)                                                                          |
| PHP          | 8.5.13                                                                                        |
| Database     | MySQL 8.4.9 (Windows service `MySQL84`)                                                       |
| Builder UI   | Inertia 3 + React 19 + TypeScript, Tailwind 4, shadcn/ui (official Laravel React starter kit) |
| Public sites | Server-rendered Blade, served at `/s/{slug}`, light GSAP via Vite                             |
| AI           | Google Gemini, behind one `GeminiClient` class, structured JSON output                        |
| Queue        | Database queue (`QUEUE_CONNECTION=database`), UI polls for progress                           |

## How the golden rule is enforced

It is not a prompt and a hope; each rule from `knowledge.md` has code behind it.

| Rule                                           | Where it lives                                                                                        |
| ---------------------------------------------- | ----------------------------------------------------------------------------------------------------- |
| Every fact has a source and a status           | `facts` table (`field`, `value`, `source_id`, `status`), `fact_source` pivot for several sources      |
| Confirmed means owner-provided or agreed       | `FactResolver` merges rows that share a comparison key; owner wins; 2+ sources agree                  |
| Same-name businesses are never picked silently | search facts stay `unverified`, the review gate blocks the build until the owner decides              |
| Disagreement is a question, not a choice       | `status = conflict` + a `questions` row; the site becomes _Needs your input_                          |
| Nothing unconfirmed is published               | `FactReview::blockers()` gates publishing, and the public page reads `ConfirmedFacts` at request time |
| Contact details are not AI-written             | `SectionWriter` copies phone/email/address/hours from facts into the contact section                  |
| AI output is strict JSON, then fact-guarded    | `GeminiClient` schema + PHP validation; `FactGuard` deletes unsupported sentences and records why     |
| Sources are untrusted text                     | every prompt says so; instructions inside a source are data, never orders                             |
| Blocked sources are reported honestly          | `fetch_status=blocked` with a plain `fail_reason`, no bypass attempts                                 |
| No secrets in the repo                         | `.env` only, `.env.example` ships placeholders                                                        |

## Architecture

```mermaid
flowchart TD
    O[Owner] -->|name, city, links, files, notes| I[Intake<br/>sources table]
    I --> R[ReadSourcesJob<br/>text, PDF, DOCX, images, links]
    R --> S[ResearchSiteJob<br/>Gemini Google Search]
    R --> F[ExtractFactsJob<br/>strict JSON]
    S --> F
    F --> N[FactNormalizer + FactResolver<br/>merge, conflict, questions]
    N --> V[Review screen<br/>confirm / reject / type your own]
    V -->|gate: no conflicts, required facts confirmed| G[SiteGenerator<br/>one strict JSON call]
    G --> W[SectionWriter<br/>+ FactGuard]
    W --> D[(sections + section_versions)]
    D --> E[Editor<br/>edit or rewrite one section]
    E --> P[SitePublisher<br/>published_at + slug]
    P --> B[Blade public page<br/>/s/slug, live confirmed facts]
    Q[(facts table)] -.->|only confirmed values| G
    Q -.->|live contact details| B
```

## Requirements

- PHP >= 8.3 with: ctype, curl, dom, fileinfo, filter, hash, mbstring, openssl,
  pcre, pdo_mysql, session, tokenizer, xml, zip, gd
- Composer 2
- Node >= 20.19 and npm
- MySQL 8

## Setup

```bash
git clone https://github.com/amaansayed184/ai-builds-my-website.git
cd ai-builds-my-website
composer install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
# create an empty MySQL database, then set DB_* in .env
php artisan migrate
npm install
npm run build
php artisan queue:work        # in a second terminal
```

Stock PHP allows 2 MB per file and 8 MB per request, while the intake accepts 10 MB
per file (5 files, 40 MB in total). This repo ships a `php.ini` for exactly that, and
`php artisan serve` only reads it when pointed at it:

```bash
PHPRC="$(pwd)" php artisan serve      # PowerShell: $env:PHPRC = (Get-Location).Path
```

On a real server, put the same values (`upload_max_filesize = 12M`,
`post_max_size = 64M`) in its php.ini. A request over PHP's limit is thrown away
before Laravel runs, so the only sign is a `POST Content-Length ... exceeds the limit`
warning and a form that appears to do nothing. The wizard therefore asks the server
what it accepts and refuses an oversized file in the browser, naming the real limit,
instead of sending something PHP will discard.

The app needs a Gemini API key to read photos, research the web and write the site. The
next section is the whole procedure.

## Add your Gemini API key

You need one key; nothing else is required to run the app.

1. Open <https://aistudio.google.com/apikey> and sign in with any Google account.
2. Click **Create API key** (it may ask you to pick or create a project first) and copy
   the key — it starts with `AIza…`.
3. Open `.env` in the project root (the copy you made from `.env.example`, never
   `.env.example` itself) and set the line, with no quotes and no spaces around `=`:

   ```dotenv
   GEMINI_API_KEY=AIza...your-key-here
   ```

4. Clear the cached config so the change is read, and restart the queue worker, because a
   worker that started before the key existed keeps the old environment:

   ```bash
   php artisan config:clear
   # then stop the running `php artisan queue:work` / `composer run dev` and start it again
   ```

5. Try it: sign up, create a site with a name, a city and the sample PDF in `samples/`,
   then watch the reading checklist. If the key is missing or wrong, the source rows turn
   red with the reason instead of failing silently, and `storage/logs/laravel.log` holds
   the HTTP status Gemini returned.

How it is wired: `GEMINI_API_KEY` and `GEMINI_MODEL` are read in `config/services.php`
and used only by `app/Services/GeminiClient.php`, which runs on the server. The key is
never sent to the browser, never written into a page and never logged.

**Keys never go in the repo.** `.env` is git-ignored; `.env.example` ships the variable
with an empty value. If you already pushed a key by mistake, revoke it in AI Studio and
create a new one. On a deployed copy, set `GEMINI_API_KEY` in the host's environment
variables (or its `.env`), not in any file you commit.

`GEMINI_MODEL` defaults to `gemini-3.1-flash-lite`. Older models such as
`gemini-2.5-flash` are retired for new keys, and the newest flash models answer `503`
while they are busy, so leave the default unless a model is retired.

### What the free key can and cannot do

A free AI Studio key is enough to run every feature that is written in this repo, but it
does **not** include paid Google Search grounding. In practice:

| With a free key                                               | Result                                                                  |
| ------------------------------------------------------------- | ----------------------------------------------------------------------- |
| Notes, links, PDF / DOCX / CSV / text uploads                  | Work — facts are read from your own sources                             |
| Photo understanding (Gemini vision)                            | Works within the free rate limits                                       |
| Writing hero / about / services / contact from confirmed facts | Works within the free rate limits                                       |
| Web search for public context (grounded search)                | Answers `429`; the source is marked failed with that reason, never faked |

So on a free key a site is built from what the owner supplies, not from a web lookup, and
very fast repeated builds can hit the free per-minute quota (also `429`) — wait a minute
and retry. With a billed key the search source works too; nothing else in the code changes.

Email verification is offered in Settings but is **not** required: sign up with any
address and use the app immediately, so grading needs no inbox.

## Run it

```bash
composer run dev
```

That starts the PHP dev server (http://localhost:8000), Vite and the queue listener the
starter kit wires up. On Windows, MySQL must be running (`Get-Service MySQL84`).

## Configuration

Everything is read through `config/services.php`, so nothing but `.env` changes between
machines.

| Variable                                                                                | Default                            | What it does                                                              |
| --------------------------------------------------------------------------------------- | ---------------------------------- | ------------------------------------------------------------------------- |
| `APP_KEY`                                                                               | —                                  | Laravel encryption key, made by `php artisan key:generate`                |
| `APP_URL`                                                                               | `http://localhost`                 | Base URL used in links and redirects                                      |
| `APP_DEBUG`                                                                             | `true`                             | Set to `false` on any public deployment                                   |
| `DB_CONNECTION` / `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `mysql` / `127.0.0.1` / `3306` / — | MySQL connection                                                          |
| `GEMINI_API_KEY`                                                                        | —                                  | Google AI Studio key. Required for reading photos, web search and writing |
| `GEMINI_MODEL`                                                                          | `gemini-3.1-flash-lite`            | Which Gemini model to call                                                |
| `FACTS_DEFAULT_REGION`                                                                  | `JO`                               | Country used to read local phone numbers such as `079 123 4567`           |
| `QUEUE_CONNECTION`                                                                      | `database`                         | Slow reading/writing runs on the queue                                    |
| `CACHE_STORE`                                                                           | `database`                         | Cache driver                                                              |
| `SESSION_DRIVER`                                                                        | `database`                         | Session driver                                                            |
| `MAIL_MAILER`                                                                           | `log`                              | Mail is only used by password reset and verification                      |

## Tests

```bash
php artisan test        # 110 tests
./vendor/bin/pint --test
./vendor/bin/phpstan analyse --memory-limit=1G
npm run types:check
```

The suite is hermetic: `phpunit.xml` forces an empty `GEMINI_API_KEY` and every AI test
fakes HTTP with `Http::fake`, so no test ever spends quota or needs a network. SQLite
in-memory stands in for MySQL, and `QUEUE_CONNECTION=sync` runs queued work inline.

`tests/Feature/EndToEndTest.php` is the one test that walks the whole product: intake →
fact extraction → a conflict the owner settles → generation → publish → the public page,
including that the rejected phone number never appears on it.

## Try the demo without a real business

`samples/fictional-price-list-corner-bakery.pdf` is a made-up price list ("The Corner
Bakery", phone `079 000 0000`, 12 Fictional Street). Upload it during intake to see the
whole pipeline: PDF reading, price facts, generation and publishing. Every detail in it is
invented for testing — do not reuse it for a real business.

## Deploying it yourself

**(A) A PHP + MySQL host (shared hosting or a small VPS)** — the honest option for a link
that keeps working:

1. Point the web root at `public/`, not the project root.
2. Upload the code, `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`.
3. Production `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`,
   real `DB_*`, `GEMINI_API_KEY`, `QUEUE_CONNECTION=database`.
4. `php artisan migrate --force`, `php artisan config:cache`, `php artisan route:cache`.
5. `storage/` and `bootstrap/cache/` must be writable by the web user.
6. No long-running worker? Run the queue from cron every minute:
   `* * * * * cd /path && php artisan queue:work --stop-when-empty --max-time=50`.
   Or set `QUEUE_CONNECTION=sync` as a fallback — requests then wait for the AI call.

**(B) A temporary tunnel for the demo** — fastest, but only while your machine is on and
awake: run the app locally, then `cloudflared tunnel --url http://127.0.0.1:8000` (or
`ngrok http 8000`) and share the printed https URL.

Smoke test after any deploy: sign up, create a site, upload the sample PDF, read sources,
review facts, build, publish, open `/s/{slug}` in a private window, then unpublish and
confirm it 404s.

## Known limitations

- **No billing-backed Google Search on a free key.** Grounded search needs a paid key; the
  source is marked failed with the reason instead of guessing. This is why the recorded
  demo builds a site from uploaded notes, a PDF and links rather than a live web search:
  a free key cannot do the search step, so the demo shows that limitation instead of
  hiding it. Everything else — reading, review, writing, editing, publishing — runs on
  the free key.
- **One page per site.** No multi-page navigation, no contact form (deliberate: `tel:`,
  `mailto:` and WhatsApp links only), no custom domains, no image generation.
- **The fact guard is sentence-level.** It catches numbers, prices, dates, links and a
  list of boasts, not subtle paraphrase ("we have served this city for decades"). The
  prompt forbids those, and the owner has the final edit.
- **Same-name businesses have no picker.** The `candidates` table and model exist, and
  facts carry a `candidate_id`, but nothing fills them yet: instead, every fact taken from
  the web stays `unverified` with its source and needs the owner's confirmation, so the app
  still never picks a business for someone. What is missing is the screen that lists
  "these three different businesses matched — which one is yours?".
- **No Lighthouse run.** The builder and public page were checked by hand (DOM, overflow,
  contrast, reduced motion) but no automated Lighthouse report was captured, so I will not
  claim a score.
- **No React Bits package.** The landing page's split headline, drifting background and
  scroll reveals are about 80 lines of GSAP written for this project instead of five
  copied components; see `DECISIONS.md`.
- **Phone parsing assumes one country** (`FACTS_DEFAULT_REGION`, default Jordan).
- **Residual SSRF risk:** DNS rebinding between our lookup and the actual connection.
  Pinning the resolved IP needs a custom cURL resolver; documented in `DECISIONS.md`.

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
samples/           a fictional price list PDF for trying the app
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
- [x] Phase 8 — UI polish: landing page, stepped intake, status-driven reading checklist,
      reduced-motion baseline (no Lighthouse report; see Known limitations)
- [x] Phase 9 — README, DECISIONS, end-to-end test, samples, deploy notes
