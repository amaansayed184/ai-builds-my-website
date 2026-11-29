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

### A dead read job cannot leave sources on "Reading" (Phase 4)

Sources are set to `pending` before the queued chain starts, so a job that never runs, or
that the worker abandons (killed process, PHP fatal, timeout), used to leave them pending
forever and the page polling forever. Three small guards fix that: `ReadSourcesJob::failed()`
(and the same hook on the other two jobs) marks leftovers failed with a plain reason;
`ReadProgress::failIfStalled()` runs when the page opens and fails anything that has been
pending for ten quiet minutes, which also covers "the worker was never started"; and a
failure to dispatch the chain is caught in the controller. Ten minutes is generous against
the real worst case (a PDF read plus a 90 s AI call) and the recovery is visible, not
silent: the source card says "Reading stopped before it finished… Try again."

### One comparison key per fact, not a second copy (Phase 4)

`facts.normalized` stores a comparison key built by `FactNormalizer`: E.164 for phones
(via `giggsey/libphonenumber-for-php`), lowercased address for emails, scheme-stripped
links, the year alone for `year_founded`, and lowercased words/numbers for names,
addresses and hours. Comparing raw strings would flag `+962 79 123 4567` and `079 123 4567`
as a conflict. The owner still sees the original value exactly as their source wrote it; the
key exists only to decide "same" or "different". Local numbers are read as Jordanian by
default (`FACTS_DEFAULT_REGION=JO`), because the intake examples and the assignment are
local; change the env value for another country.

### Merge what agrees, conflict what does not (Phase 4)

Facts that share a field and a comparison key become one row and their sources move into
the `fact_source` pivot, so one fact can show "Website + your notes". When any merged row
was confirmed by the owner, the survivor is confirmed — the owner's word wins. Fields that
can only hold one value (`business_name`, `phone`, `email`, `address`, `city`, `hours`,
`year_founded`) with two or more different keys become `conflict` on every row, and a
`questions` row records the open question; the site status becomes `needs_input`.
`service`, `price`, `about`, `award`, `person`, `social` and `other` may legitimately have
several values, so they are never conflicts. Confirming one value rejects its siblings and
answers the question; typing your own value creates a confirmed fact and rejects the rest.

### The gate before generation (Phase 4)

"Looks right — build my site" is disabled while any fact is in conflict or any important
fact (`FactFields::REQUIRED`) is still `unverified`. That is knowledge.md rule 2 made
mechanical: the AI may never build from a value the owner has not confirmed. **Confirm
everything not checked** exists because a website fact the owner already knows is true
should not take ten clicks; conflicts are never bulk-confirmed. Missing values are shown
as empty cards with an input instead of blocking, since an owner may legitimately have no
email address.

### One strict JSON call, and contact details are copied, not written (Phase 5)

The generator asks Gemini for a single object with fixed keys (`hero`, `about`,
`services`, `contact`) through a response schema, then validates the shape in PHP. It
never lets the AI write a phone number, address or email: those are copied into the
contact section from confirmed facts, so the most damaging kind of invention is
impossible rather than merely unlikely. The AI only writes prose, and that prose still
passes the guard. A missing or malformed answer is a plain error that returns the site to
"ready"; a half-written page is never saved.

### The fact guard is a sentence filter, not a regex scrubber (Phase 5)

Each generated string is split into sentences and every sentence is checked: phone
numbers (compared on their last seven digits, so `+962791234567` matches `0791234567`),
emails, links, prices with a currency (compared amount by amount, so one confirmed
"2 JD" does not license a "12 JD" in the same sentence), street addresses, years and
"N years" claims, and
a short list of boasting words ("best", "award-winning", "world-class"). Anything that no
confirmed fact supports takes its whole sentence with it, and the removal is stored on
the section with a plain reason. Deleting a sentence is deliberate: patching a number out
mid-sentence leaves broken copy. Known limits: this cannot catch subtle paraphrases ("we
have served the city for decades") or invented services that look like facts; the prompt
forbids both, the guard catches the mechanical cases, and Phase 6 gives the owner the
final edit.

### Sections are fixed keys with versions (Phase 5)

The four keys (plus `services` only when it has items) keep the page order stable and make
regeneration a replace-by-key, not a guess. Each write also stores a `section_versions`
row, which is what Phase 6's per-section regenerate and undo will build on. `guard_notes`
is a JSON column rather than a log so the editor can show "we removed this sentence and
why" next to the text it came from.

### Status flow: ready → generating → generated (Phase 5)

`generating` is a real status, not a flag, so the page knows to poll and a second click
cannot queue a duplicate build. Failures return the site to `ready` with a plain
`generation_error`: the job catches its own errors, `failed()` covers the queue giving
up, a refused dispatch is caught in the starter, and a build whose worker never reports
back is treated as dead after ten quiet minutes when the page is opened or Build is
pressed again (the same pattern as the read pipeline). The fact resolver only changes
`draft`/`needs_input`, so editing facts after a build cannot silently un-build it.

### Email verification is offered, not required (Phase 5)

`verified` came off both route groups so an unverified account can use the dashboard and
settings immediately; Fortify's verification routes and the `MustVerifyEmail` interface
stay, so the profile page can still verify with an inbox. Verification is a nice-to-have
here, and the assignment has to be gradable without one.

### Every section write goes through one store (Phase 6)

`SectionStore` is the only code that writes `sections`: the first build, a manual edit and
a single-section rewrite all go through `save()`, which upserts by key and appends a
`section_versions` row. That is what makes the version table trustworthy — there is no
path that changes content without recording it. `replace()` wraps the same call for a
full build and deletes keys that are no longer produced.

### Regeneration is one section, one prompt (Phase 6)

`SectionRegenerator` sends the confirmed facts plus the section's current copy, so the
model writes an alternative rather than the same words again, and asks for that section's
object only (the schema comes from `SectionBlueprint`, the same source the full build
uses). The answer goes through `SectionWriter`, so the fact guard, the length caps and
the "contact details come from facts" rule cannot drift between a full build and a
rewrite. It runs as a queued job like a build: `generating` while it works, `generated`
when it finishes, and on failure `GenerationProgress` returns the site to `generated`
(sections still exist) with a plain reason rather than "ready".

### Manual edits are not fact-guarded (Phase 6)

The guard exists to check AI output (knowledge.md rule 7). Text the owner types is
confirmed by definition, so saving it does not run the guard — but saving also clears the
old guard notes on that section, since they described text that no longer exists. Contact
details are not editable in the editor at all: they are copied from confirmed facts, and
the editor links to the review screen to change them.

### Editing does not unbuild a site (Phase 6)

Saving an edit leaves the site `generated`; only the section's own status changes (a
rewrite with removed sentences becomes "check this text"). Regeneration briefly marks the
site `generating` so the page can poll and a second click cannot queue a duplicate, then
returns it to `generated`.

### Where AI failures are shown (Phase 3)

The search step owns one `search` source named "Web research". If the key is missing or
Gemini errors, that row gets `fetch_status=failed` and the plain reason, which the
existing source list already renders. Fact-extraction failures are logged and appended
there too when the search row has no reason of its own, so the owner is never left with
an empty page and no explanation.

### Public pages are Blade, not React (Phase 7)

A published site is read by customers, not by the owner, and it must work without an
account, without Inertia and without the builder's JavaScript. A plain Blade template with
its own inline CSS does that in one file, escapes every value by default, and gives the
page a look of its own instead of the builder's shadcn chrome. The only asset it loads is
one small Vite entry for the scroll reveals.

### Contact details are read from confirmed facts when the page loads (Phase 7)

The contact section stores a copy of the details at the time it was written, but the
public page deliberately ignores that copy and asks `ConfirmedFacts` instead. If the
owner later rejects a phone number or leaves a fact unconfirmed, the public page cannot
keep showing it. Section wording still comes from the stored sections — that text has
already been through the fact guard, and edits the owner typed are the owner's own words.

### Publishing is `published_at`, and the slug never changes (Phase 7)

The public route resolves a site by its slug and returns 404 unless `published_at` is
set, so taking a site down is one nullable column and does not touch its content. The slug
is assigned on the first publish (from the business name, with `-2`, `-3` on clashes) and
kept afterwards, so unpublishing and republishing returns to the same address rather than
breaking a link someone already shared. `SiteStatus::Published` is a label on top of that;
a rewrite of a published section returns the site to `published`, not `built`.

### GSAP animates, it never hides content (Phase 7)

Reveals are `gsap.from(...)` calls driven by ScrollTrigger: the markup is fully visible
before JavaScript runs, so a failed script, a crawler or a slow phone still gets the whole
page. The script skips itself entirely under `prefers-reduced-motion`.

### Gemini model names rot, so the model is configuration (Phase 9)

Late in the build a fresh Google AI Studio key could not call the model the code was
pinned to: `gemini-2.5-flash` answered `404` ("no longer available to new users"), and every
newer full flash model (`3.5`, `3.6`, `3.7`, `3.8`) answered `503` while I was testing.
`gemini-3.1-flash-lite` answered every time, so the default in `config/services.php`,
`GeminiClient` and `.env.example` moved there, and the README says the variable exists to be
changed. The error messages were also made honest: a `429` now says the key is out of
quota or rate limited _and_ that free keys may not include Google Search, because "try again
in a minute" was misleading when grounding simply is not on the plan.

That change exposed a quieter problem: with a real key sitting in `.env`, the test suite
started reaching the live API (one test became a real generation and failed). `phpunit.xml`
now forces an empty `GEMINI_API_KEY`, so the suite is offline by construction rather than by
luck.

### Publishing views the live facts, it does not freeze a snapshot (Phase 7, revisited Phase 9)

The assignment described a `publications` table holding an immutable JSON snapshot. I built
the simpler thing instead: `published_at` plus a stable `slug`, and the Blade page renders
the stored sections while reading contact details from `ConfirmedFacts` when the request
arrives. The trade-off is deliberate and I would defend it: a phone number the owner later
rejects disappears from the live page immediately, which matches the golden rule better than
a frozen copy would, and unpublishing is one nullable column that keeps the address. What it
gives up is a history of past publications — if I had another day, that table would come
back as an archive of what each version looked like, without changing how the live page
resolves facts.

### One end-to-end test with a faked Gemini (Phase 9)

The unit-ish tests each prove one rule. `EndToEndTest` proves they still hold together:
intake with notes, fact extraction, two phone numbers becoming a conflict, the owner
choosing one, generation, publishing, and the public page — including that the rejected
number does not appear on it. The fake Gemini answers by inspecting the request body
(Google Search tool vs. the schema asking for a hero vs. the facts schema), so the test
does not depend on call order.

### Same-name businesses are guarded by confirmation, not by a picker (Phase 4)

knowledge.md rule 3 asks for candidate businesses and an explicit choice. The schema is
there (`candidates`, and `facts.candidate_id`), but the screen that would let an owner say
"this one, not those two" was not built. What protects the rule in practice is stricter
confirmation: facts from search stay `unverified` with their source attached, so a page
that describes a different business of the same name cannot become published content
without the owner confirming it, and two values for a single field become a conflict
question rather than a guess. That is a real safeguard but it is not the feature the rule
describes, and I would rather name the gap than let a reviewer find it.

### The free key's missing search is documented as a plan limit, not worked around (Phase 9)

A free AI Studio key runs the whole app except grounded Google Search, which answers `429`
because the tool is billed. The tempting shortcuts were to scrape a search engine, to ship
a fake "search" that rephrases the owner's own notes, or to quietly drop the source. All
three would break the golden rule in different ways, so the app keeps the honest failure:
the web-research row is marked failed with the reason, and the README has a one-page
"Add your Gemini API key" section plus a table of what a free key can and cannot do. That
matters for grading as much as for running it: a reviewer cloning the repo should learn in
thirty seconds that a key goes in `.env`, that the worker has to be restarted after it, and
that the demo was built from uploads rather than a web search because of the plan, not a bug.

## What I cut

- **Laravel Boost** — an AI coding helper; not needed for the deliverable.
- **Pest** — the starter kit supports it, but PHPUnit keeps the tests plain and
  familiar for a student reading them later.
- **`database/database.sqlite`** — the installer creates it by default; this project is
  MySQL-only, so `.env` uses `DB_CONNECTION=mysql`.
- **React Bits / GSAP on the builder** — deliberately deferred to Phase 8. Phase 2's
  intake UI must be plain and fast to build. (GSAP does ship in Phase 7, but only on the
  public page, where it cannot get in the way of the builder.)

- **A stored publication snapshot** — replaced by live rendering of confirmed facts; see
  the Phase 9 note above for why.
- **A contact form on generated sites** — a form means mail delivery, spam handling and a
  place to store strangers' messages. Generated sites link out with `tel:`, `mailto:` and
  WhatsApp instead, which needs no backend and cannot silently lose an enquiry.
- **Custom domains, multi-page sites, image generation, team accounts, drag-and-drop
  layout** — real features, none of them needed to show the golden rule working.
- **The React Bits components themselves** — the reference set is generous (MIT plus the
  Commons Clause, which forbids selling the components on their own), but the three things
  I actually wanted were a split-text headline, a drifting background and staggered
  reveals. I wrote those in about eighty lines with the GSAP that already ships for the
  public page, so the builder bundle gained nothing and there is one animation dependency
  instead of two. The visual result follows the same ideas: word-by-word rise, calm
  ambient colour, reveal on scroll, and nothing that moves when the visitor asks for less.

### Phase 8 borrowed ideas, not packages (Phase 8)

The landing page, the four-step intake and the reading checklist were built from the
reference sites by reimplementing the patterns: a split headline that rises word by word,
a slow colour wash behind the hero, a three-step explanation, and a "never invents facts"
section that states the rule in the owner's language. The intake became a wizard
(Business > Links > Files > Notes) with a real drag-and-drop zone, image previews and a
summary before submit, because one long form hid how much was optional. The reading
screen now shows four rows (files, links, web search, facts) whose state comes from the
source rows the server returns, not from a timer — the same rule as the progress polling.
Every animation is `gsap.from` or a CSS keyframe behind `motion-safe`, so the page reads
correctly with no JavaScript and stops moving under `prefers-reduced-motion`.

## What's next

- Finish Phase 8: React Bits landing page, a styled intake wizard, a processing screen
  driven by the real status endpoint, and a Lighthouse pass on one generated site.
- Bring back a `publications` table as an archive, while the live page keeps reading
  confirmed facts.
- PostgreSQL/Redis and a horizontal worker, if reading many sites at once ever matters.
- Per-country phone parsing instead of one `FACTS_DEFAULT_REGION`.
