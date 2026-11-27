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

## What I cut

- **Laravel Boost** — an AI coding helper; not needed for the deliverable.
- **Pest** — the starter kit supports it, but PHPUnit keeps the tests plain and
  familiar for a student reading them later.
- **`database/database.sqlite`** — the installer creates it by default; this project is
  MySQL-only, so `.env` uses `DB_CONNECTION=mysql`.
- **React Bits / GSAP on the builder** — deliberately deferred to Phase 8. Phase 2's
  intake UI must be plain and fast to build.

## What's next

- Phase 3: source readers (PDF/TXT/CSV/image vision, link reader with SSRF guards,
  Gemini search grounding), each as a small service behind a queue job.
- Phase 4: normalisation, dedup, conflicts, disambiguation, review screen, gate.
- Phase 5: generation with strict JSON schema + fact guard.
- Phase 6: section editor and single-section regeneration.
- Phase 7: publish + Blade renderer at `/s/{slug}`.
- Phase 8: UI polish with React Bits components and GSAP scroll reveals.
- Phase 9: docs, tests, deploy notes.
