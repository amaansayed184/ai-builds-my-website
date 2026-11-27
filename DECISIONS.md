# Decisions

Why things are the way they are. Newest phase at the bottom.

## Key choices

### Laravel 13 + official React starter kit (Phase 1)

Laravel 13.44.1 is the current stable release and requires PHP 8.3–8.5. The official
React starter kit gives Inertia + React 19 + TypeScript + Tailwind 4 + shadcn/ui +
Fortify authentication already wired, so the builder UI can start from working auth
instead of hand-rolled scaffolding. Chosen over Livewire because the assignment asks
for Inertia + React.

### PHP 8.5.13 via Laravel's official `php.new` installer (Phase 0)

No PHP, Composer or MySQL existed on the machine. `php.new` (the path in Laravel's own
installation docs for Windows) installs PHP 8.5, Composer and the Laravel installer into
the user profile — no admin rights, no system-wide changes, and it puts itself on PATH.
Verified with `php -m`: all Laravel requirements plus pdo_mysql, gd, zip, curl, fileinfo.

### `intl` is absent and stays absent for now (Phase 0)

The `php.new` build does not include the `intl` extension. It is **not** in Laravel 13's
official requirement list, and nothing in this project's planned packages needs it
(Carbon, libphonenumber-for-php and Inertia do not). If a later package demands it, the
fix is to swap in the php.net build, not to hack around it.

### MySQL 8.4.9 LTS as a Windows service (Phase 0)

Installed via winget (`Oracle.MySQL`) rather than XAMPP, because XAMPP ships MariaDB, and
the assignment asks for MySQL 8. Data directory `C:\ProgramData\MySQL\Data`, config
`C:\ProgramData\MySQL\my.ini`, service `MySQL84` (automatic start), root password stored
only in `.env`. Port 3306.

### The app lives in `ai-builds-my-website/`, not the workspace root (Phase 1)

The workspace root already contains tool metadata (`.freebuff`), and Composer/Laravel's
`create-project` requires an empty directory. A named subfolder also matches the project
name in the assignment.

### Database queue, not Redis (Phase 1)

`QUEUE_CONNECTION=database` is the default and needs no extra service. Slow AI work
(reading sources, generating a site) goes on the queue; the UI polls a status endpoint.
If throughput ever matters, moving to Redis is a one-line env change.

### One row per source and per fact (Phase 2)

The schema stores `sources` (file, link, search result, owner note) and `facts`
(`field` + `value` + `source_id` + `status`) as their own tables instead of one JSON
blob per site. Rule 2 needs per-fact provenance, and rule 4 needs several values for the
same field to sit side by side, which a blob makes awkward to query and to reason about
in the review screen. `status` is stored as a short string and cast to a PHP enum, so the
database stays readable in a SQL client while the app cannot drift into typo'd states.

### Uploads: private disk, authenticated route, real MIME type (Phase 2)

Files are stored under `storage/app/private/sites/{id}/sources` on the `local` disk and
served only by `GET /sites/{site}/sources/{source}/file`, behind the site policy. The
upload rule checks the file's **real** MIME type (finfo), not the extension the browser
sent, plus a 10 MB limit and a 5-file cap. `nosniff` is set on the response. This is
rule 6 done with framework pieces only — no extra package.

### Links arrive as one textarea, one source per line (Phase 2)

Owners paste several URLs at once (their site, Instagram, a menu PDF link). Splitting a
textarea server-side is one small request instead of a repeatable React field array, and
still stores one `sources` row per link.

### `facts.source_id` is nullable until Phase 4 (Phase 2)

A fact found by web search or written by the AI has evidence from several places. The
`source_id` column covers the single-source case now; Phase 4 adds the `fact_sources`
pivot for many-to-many evidence without changing the intake tables.

### Readers are pure PHP, with one small package (Phase 3)

PDFs are read with `smalot/pdfparser`, which needs no Ghostscript, poppler or other
system binary — important because knowledge.md rule 9 says no system installs without
asking, and the app has to run on a plain Windows Laragon/Herd box. Text/CSV are read
directly, DOCX by unzipping `word/document.xml`, and photos through Gemini's vision.
HTML is turned into text with `strip_tags` after removing `script`/`style`/`iframe`,
rather than adding a DOM parser we would only use for this one job. Scanned PDFs fail
with "upload a photo instead" instead of pretending to read them.

### The SSRF guard runs on every hop (Phase 3)

`UrlGuard` allows only http/https, refuses credentials in the URL, refuses
`localhost`/`*.internal`/metadata hostnames, resolves the hostname, and rejects the
download if **any** resolved address is loopback, RFC1918, link-local or metadata.
`LinkReader` follows redirects by hand (`allow_redirects => false`, max 3) so each
`Location` goes through the guard again — a public page cannot redirect us into
`169.254.169.254`. Timeout 10 s, body capped at 2 MB via `on_headers`. Known residual
risk: DNS rebinding between our lookup and Guzzle's own connection; pinning the IP
would need a custom cURL resolver, which is more complexity than this assignment needs.

### Three queued jobs in a chain, not one big job (Phase 3)

`ReadSourcesJob` → `ResearchSiteJob` → `ExtractFactsJob` run as a `Bus::chain`, so each
step can be retried or reasoned about alone and the source rows show progress while the
first one runs. Each job catches its own failures: one bad link never stops the rest.
The owner-facing page polls a partial Inertia reload every two seconds rather than
opening a websocket — the same simple pattern the assignment asks for.

### AI calls are separate: search first, extract second (Phase 3)

Gemini's Google Search grounding and strict JSON output are used in two different
calls. Mixing the search tool with a response schema in one call is fragile, and
splitting them gives us the grounding URLs (stored with the search summary) plus a
clean, validated JSON extraction step. Facts from a link, search or photo are
`unverified`; facts from the owner's own notes are `confirmed` (knowledge.md rule 2).
Re-running the pipeline skips sources that already have facts, so the review screen in
Phase 4 cannot be duplicated by accident.

### Where AI failures are shown (Phase 3)

The search step owns one `search` source named "Web research". If the key is missing or
Gemini errors, that row gets `fetch_status=failed` and the plain reason, which the
existing source list already renders. Fact-extraction failures are logged and appended
there too when the search row has no reason of its own, so the owner is never left with
an empty page and no explanation.

## What I cut

- **Laravel Boost** — an AI coding helper; not needed for the deliverable.
- **Pest** — the starter kit supports it, but PHPUnit keeps the tests plain and
  familiar for a student reading them later.
- **`database/database.sqlite`** — the installer creates it by default; this project is
  MySQL-only, so `.env` uses `DB_CONNECTION=mysql`.
- **React Bits / GSAP on the builder** — deliberately deferred to Phase 8. Phase 2's
  intake UI must be plain and fast to build.

## What's next

- Phase 4: normalisation, dedup, conflicts, disambiguation, review screen, gate.
- Phase 5: generation with strict JSON schema + fact guard.
- Phase 6: section editor and single-section regeneration.
- Phase 7: publish + Blade renderer at `/s/{slug}`.
- Phase 8: UI polish with React Bits components and GSAP scroll reveals.
- Phase 9: docs, tests, deploy notes.
