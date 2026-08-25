# Magna SEO — Dashboard & Editor Experience Plan

> **Status: delivered.** Every phase below is built, tested and shipped. The
> sections are kept as the record of what was decided and why, not as outstanding
> work. See the README for what the plugin does today.
>
> **One outstanding risk, and it is not code.** §2.2's `ExtendsEntryTable`
> contract had to be added to the plugin SDK. The local SDK at
> `C:/Users/jishn/Herd/magna-plugin-sdk` is a **detached working copy**: it has
> `.github/` and `.gitignore`, and its `composer.json` names
> `https://github.com/Magna-CMS/Magna-Plugin-SDK` as its source — but the
> directory has no `.git`, so the new contract exists only there and in this
> repo's `vendor/`.
>
> Until it is published upstream, a fresh SDK checkout or a `composer reinstall`
> will not have the interface, and **every class implementing it becomes
> unloadable — which auto-disables the whole plugin**, silently. That is not
> hypothetical; it happened once during development.
> `tests/Feature/SdkContractsTest.php` turns it into a red test rather than a
> vanished plugin, and `magna:plugin:doctor` now reports auto-disabled plugins.
>
> The fix is to re-attach this copy to its origin and push the contract:
>
> ```bash
> cd C:/Users/jishn/Herd/magna-plugin-sdk
> git init && git remote add origin https://github.com/Magna-CMS/Magna-Plugin-SDK.git
> git fetch origin && git reset --mixed origin/main   # keeps local files, restores history
> git add src/Contracts/ExtendsEntryTable.php && git commit && git push
> ```
>
> Deliberately not run here: it needs credentials, a branch decision, and a look
> at what else in the working copy has drifted from upstream. `git init` alone
> would have been wrong — it would have laid a fresh, unrelated history over a
> directory that already belongs to a published repository.

Goal: match and beat Yoast on the things a site owner and an editor actually
touch every day — a dashboard that tells you what to fix, and a live score beside
the content while you write it.

The engine is already built and gated (meta, schema, sitemaps, redirects, scan,
17 analysis checks, Search Console, scorecard). **None of that is visible enough.**
This plan is about surfacing it, plus the specific editorial features Yoast has
that we do not.

---

## 1. What the reference mock implies, and what we can honestly build

The supplied dashboard mock (`seo dash.html`) is a good target. Split by whether
the data exists.

| Mock element | Data source | Verdict |
| --- | --- | --- |
| Site Health Score + trend | `Scorecard` + `seo_scans` history | **Build.** Needs a `score` column on `seo_scans` to get a trend. |
| Total Organic Clicks + trend | Search Console, `dimensions: [date]` | **Build.** Integration exists; needs a site-level query method. |
| Ranked Keywords (top 10) | Search Console, `dimensions: [query]`, filter position ≤ 10 | **Build.** |
| Critical Issues | `seo_scan_issues` by severity | **Build.** Already stored. |
| Clicks/Impressions line chart | Search Console daily rows | **Build.** Filament ships `ChartWidget` (Chart.js) — no CDN, works offline and under CSP. |
| On-Page Checklist % bars | Per-check pass rate across scanned pages | **Build.** Needs the scan to record pass counts, not only failures. |
| Keyword position change (+3 ↑) | Two Search Console windows, current vs previous | **Build.** |
| **Est. search volume (14.2k/mo)** | Keyword volume API (Semrush/Ahrefs/DataForSEO) | **Cannot build.** No free source. Substitute **impressions**, which is real data about *your* site rather than a market estimate. Say "impressions", not "volume". |
| **Backlink Monitor** | Backlink index (Ahrefs/Majestic/Moz) | **Cannot build.** All paid, all expensive. Cut from 1.0; reserve the nav slot for a Pro add-on. |
| **Core Web Vitals pass rate** | CrUX API / PageSpeed Insights (free, keyed) | **Defer to Phase 5.** It is the only feature here that needs an outbound call per URL. |
| "0 broken links" | Internal link graph vs known subject URLs | **Build, partially.** Internal links we can verify with no HTTP. External links need a crawler — label the card "broken internal links" and mean it. |

Design note: the mock is dark-only with hard-coded slate/indigo. The panel
supports light and dark. Everything below uses Filament theme tokens so it works
in both — a dashboard that looks broken in light mode is not professional.

---

## 2. The two blocking core seams

Both headline features need a change in **core**, not in this plugin. Worth
stating up front so nobody plans around it.

### 2.1 Entry form has no sidebar region

`EntryResource::form()` puts everything, including plugin contributions, inside
one `Section::make('Fields')->columns(2)`. There is no right rail to put a Yoast-
style score panel in.

**Proposal (core):**

```php
// EntryResource::form()
Grid::make(3)->schema([
    Group::make([...fields, ...pluginMainComponents])->columnSpan(2),
    Group::make([...pluginSidebarComponents])->columnSpan(1),
]);
```

plus a **new** contract, so no existing implementor breaks:

```php
interface ExtendsEntrySidebar
{
    /** @return array<int, mixed> */
    public function entryFormSidebar(string $contentType): array;
}
```

**Fallback if the core change slips:** ship the panel as a pinned, expanded
`Section` with `columnSpanFull()` at the top of the form. Same content, worse
placement, zero core dependency. Phase 1 assumes the fallback so it is never
blocked.

### 2.2 Entry table has no column seam

Yoast's most-used feature is arguably the SEO/readability traffic lights in the
posts list. `EntryResource::table()` has no plugin hook.

**Proposal (core):** `ExtendsEntryTable` with `entryTableColumns(string $contentType): array`
and `entryTableFilters(string $contentType): array`.

---

## 3. Feature parity audit vs Yoast

Grouped by whether we have it. This is the competitive scorecard.

### Already ahead of Yoast Free

- Redirects, 410s and a 404 log — **Yoast Premium only.**
- Import from Yoast, Rank Math, AIOSEO **and** SEOPress.
- IndexNow with automatic batched submission.
- A by-construction CI scorecard (`seo:scorecard`). Yoast has no equivalent.
- llms.txt + per-purpose AI crawler control.
- Structured-data validation that runs locally in CI.
- Headless-first delivery payload and redirect-hint endpoint.

### At parity

Meta templates, canonical/robots control, Open Graph and Twitter cards, schema
`@graph` (incl. FAQ/HowTo), XML sitemaps, hreflang, SERP preview with pixel-width
truncation, focus keyword analysis, readability heuristics.

### Gaps to close — the actual work

| # | Gap | Why it matters | Phase |
| --- | --- | --- | --- |
| G1 | **Two scores, not one.** Yoast shows SEO *and* Readability as separate traffic lights. We blend 17 checks into one 0–100. | A blended number hides which kind of problem it is. Editors act on "readability is red", not on "78". | 1 |
| G2 | **Live analysis while typing.** Ours runs on save. | This is Yoast's signature interaction. | 1 |
| G3 | **Traffic lights in the entry list**, sortable and filterable. | Turns "the site has issues" into "these 12 posts have issues". | 3 |
| G4 | **SEO dashboard.** | The ask. | 2 |
| G5 | **Per-content-type defaults** (title/description templates, default robots, schema type per type). | We have one site-wide template. Yoast has per-post-type. A blog and a docs page should not share a title format. | 4 |
| G6 | **Cornerstone content** flag. | Marks the pages that matter, so advice and internal-link suggestions can prioritise them. | 4 |
| G7 | **Internal linking suggestions.** Yoast Premium. | We already build the link graph in `DocumentOutline` + `OrphanPageCheck`; suggestions are the natural next use. | 4 |
| G8 | **Bulk editor** for titles/descriptions. | Fixing 200 missing descriptions one form at a time is not a workflow. | 3 |
| G9 | **Social preview** (Facebook/X card render). | We preview Google only. | 1 |
| G10 | **Setup wizard.** | First-run configuration decides whether the plugin is ever configured at all. | 5 |
| G11 | **Prominent words / keyword insights.** | Tells an author what the page is *actually* about versus what they claimed. | 5 |
| G12 | **Breadcrumb output.** We consume breadcrumbs but never render them. | 5 |

---

## 4. Phased delivery

Each phase ends on the standard gate: Pint, PHPStan level 8, full Plugins suite.

### Phase 1 — The editor panel (highest value per hour)

**Split the score.** `ContentAnalyser` gains a category per check.

```php
enum AnalysisCategory { case Seo; case Readability; }
```

- **SEO:** keyword in title / description / slug / first paragraph / heading,
  keyword density, content length, title length, description length, links,
  image alt.
- **Readability:** reading ease, sentence length, paragraph length, passive
  voice, transition words, heading structure.

`AnalysisReport` returns `seoScore`, `readabilityScore` and results grouped by
category. Thresholds match the convention editors already know from Yoast:
**red < 41, amber 41–70, green > 70.**

**Live re-analysis.** A Livewire component in the panel, `wire:model.live.debounce.750ms`
on the title/description/body/keyword fields, calling the existing pure
`ContentAnalyser`. No JS port of the checks — one implementation, no drift. The
analyser is pure PHP over strings with a single DOM parse; budget < 50 ms for a
3 000-word page, asserted by a test.

**Panel contents** (in priority order, because vertical space is the constraint):

1. Two traffic-light score rings, SEO and Readability.
2. Focus keyword input.
3. Collapsible check list per category — red first, each with its actionable
   message. Never a bare number.
4. SERP preview (already built) and **new** social preview tabs.
5. Search Console line for this URL (already built).
6. Advanced: canonical, robots toggles, og/twitter overrides.

**Exit:** an editor typing in the body sees both scores move within a second;
scores and categories unit-tested; panel renders in light and dark.

### Phase 2 — The SEO dashboard

New `SeoDashboardPage` (Filament page, `seo.dashboard` permission), laid out as
the mock:

- **KPI row:** Site Health Score (+ trend vs previous scan), Organic Clicks
  (28 d, + trend), Ranked Keywords in top 10, Critical Issues.
- **Chart:** clicks + impressions, daily, 28 d, via `ChartWidget`.
- **On-Page Checklist:** pass-rate bar per scan check, each with a "fix N" link
  into a filtered issue list.
- **Top Queries table:** query, best-matching URL, position, position delta,
  impressions (**not** "volume" — see §1).

**Data work required:**

- `seo_scans` gains `score` (the scorecard result at scan time) so trend is real
  rather than recomputed from today's content.
- `SiteScanner` records **pass counts per check**, not only failures, so a
  percentage is honest.
- `SearchConsole` gains `siteMetrics(int $days, array $dimensions)` with the same
  caching, degradation and fixed-host guarantees as the existing per-URL method.
- Everything renders from cache; the dashboard must never block on a live API
  call. Stale data with a timestamp beats a spinner.

**Exit:** dashboard renders with Search Console unconfigured (KPIs that need it
show a connect prompt, nothing errors); renders with zero scans; no N+1.

### Phase 3 — Working at scale

- Entry-list columns: SEO and Readability traffic lights, plus filters
  ("SEO: needs work", "no meta description", "noindex"). Reads the cached
  `analysis_cache` — no analysis on list render.
- Bulk editor page: title and description for every entry of a type, inline
  editable, filterable by "missing".
- "Fix" deep links from every dashboard and Health finding into that filtered
  list.

### Phase 4 — Editorial depth

- Per-content-type SEO defaults (templates, robots, schema type).
- Cornerstone flag on the SEO panel; cornerstone pages are weighted in scan
  severity and internal-link suggestions.
- Internal linking suggestions: for the current draft, suggest existing pages
  whose title/keywords overlap the draft's prominent words and that are not
  already linked. Built entirely from the existing link graph — no external API.
- Orphaned-content view (we already detect orphans; give them a screen).

### Phase 4b — "Tell me what is holding this page back"

The stated goal is that a Magna site should have nothing technical standing
between it and a top ranking, and that an editor should be *told* when something
does. Three concrete gaps stand between us and that.

**Set expectations honestly, in the product.** No plugin decides rankings —
content quality, topical authority and backlinks do, against whoever else wants
that query. What we can promise, and should say on the dashboard in one line, is:
*every technical blocker we can detect is either fixed or listed here.* A tool
that implies it controls rankings destroys its own credibility the first time a
green score does not rank.

**Page weight and speed — currently invisible to us.** No check looks at how
heavy a page is, and Core Web Vitals is a confirmed ranking signal. Two tiers:

- *No network, runs in the scan:* rendered HTML byte size, inline
  script/style weight, DOM node count, image count, images with no dimensions
  (the layout-shift cause we already score in the scorecard), and total declared
  image bytes where media records know them. All computable from `raw['html']`
  plus the media table.
- *Network, opt-in, Phase 5:* real field data from the CrUX API and lab data
  from PageSpeed Insights, per URL, cached hard.

The no-network tier is the one that matters here: it catches the 4 MB hero image
and the 900 KB inline script before they ever ship, and it costs no API key.

**Notifications.** A finding nobody sees is not a finding.

- `SeoScan` completion compares against the previous scan and reports the
  **delta** — new errors, resolved errors — not the raw total. "40 issues" is
  noise on a large site; "6 new errors since Tuesday" is actionable.
- Filament database notification to every user holding `seo.scans.run`, linking
  straight to the filtered issue list.
- A persistent banner on the SEO dashboard for `error`-severity findings only.
  Warnings and notices do not get to interrupt anyone.
- Optional email digest, off by default, weekly, only when the delta is non-zero.
- On publish: if the entry being published has an SEO score below the red
  threshold or is missing a title or description, warn in the save notification.
  Warn — never block. The editor's judgement wins.

**Fix instructions, not just findings.** Every scan check and analysis check
gains a `howToFix(): string` alongside its message — two or three sentences of
concrete instruction, plus a deep link where one exists. "3 images have no alt
text" becomes that plus "Open the page, select each image, and describe what it
shows in the alt field. Describe the content, not the file — 'CEO signing the
merger' beats 'IMG_4821'. Leave alt empty only for purely decorative images."
Rendered in the Health list, the editor panel and the notification.

**Keyword coverage, site-wide.** Analysis today only runs for a page whose author
opened the panel and set a focus keyword. Add a coverage view: which indexable
pages have no focus keyword, which share one (cannibalisation), and — once
Search Console is connected — which pages rank for queries they were never
optimised for, which is the highest-value list on the whole dashboard.

**Exit:** a site owner who never opens the dashboard still learns, by
notification, that six new errors appeared; every finding they click carries
instructions specific enough to act on without searching the web.

### Phase 5 — Polish and the long tail

- Setup wizard: site identity, templates, AI crawler policy, Search Console
  connect, first scan.
- Prominent-words insight.
- Breadcrumb renderer + `BreadcrumbList` already emitted.
- Core Web Vitals card via CrUX/PageSpeed (the one outbound-call feature; opt-in,
  keyed, cached hard).

---

## 5. Design system

Do not copy the mock's palette literally. Rules:

- Filament theme tokens only (`primary`, `success`, `warning`, `danger`, `gray`)
  so light and dark both work and the panel stays coherent with the rest of the
  CMS.
- Score colours are semantic and identical everywhere: red < 41, amber 41–70,
  green > 70. Same three colours in the panel, the list column and the dashboard.
- **Never colour alone.** Each traffic light carries a label ("Needs work", "OK",
  "Good") — roughly 1 in 12 men has some colour-vision deficiency, and an SEO
  score that is only a coloured dot is unreadable to them.
- Charts: Filament's bundled Chart.js. No CDN — the panel must work offline and
  under a strict CSP.
- Every number states its window ("last 28 days") and its freshness ("synced
  12 minutes ago"). A dashboard that does not say when it is from cannot be
  trusted.

---

## 6. Risks

| Risk | Mitigation |
| --- | --- |
| Core seams (§2) not landing | Phase 1 ships against the fallback layout; Phase 3 is the only phase hard-blocked, and it is third. |
| Live analysis feels slow | Debounce 750 ms, analyse only on change, budget-tested. Fall back to on-blur if the budget is missed. |
| Search Console unconfigured on most installs | Every GSC-dependent tile degrades to a connect prompt. The dashboard must be useful with scan data alone. |
| Filament panel render is not testable in this harness | Same rule as today: all logic lives in tested services (`ContentAnalyser`, `ScanSummary`, a new `DashboardSummary`); pages stay thin and are verified manually. |
| Scope creep toward keyword tooling | Search volume and backlinks are explicitly out (§1). Revisit only as a paid Pro add-on with a real data provider. |

---

## 7. Suggested order of work

1. **G1 + G2** — split scores, live panel. One week's work, and it is the feature
   users compare against Yoast first.
2. **G4** — dashboard, once `seo_scans.score` and per-check pass counts exist.
3. **G3 + G8** — list columns and bulk editor (needs the core table seam).
4. **Phase 4b** — page-weight checks, notifications, fix instructions. Arguably
   belongs at position 2: it is what makes every existing check reach a human.
5. **G5 – G7** — per-type defaults, cornerstone, internal links.
6. **G9 – G12** — wizard, insights, breadcrumbs, Core Web Vitals.
