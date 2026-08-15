# Magna SEO — Plugin Plan

**Package:** `magna/seo` · **Namespace:** `Magna\Seo` · **Entry:** `Magna\Seo\SeoPlugin`
**Licence:** MIT, free, first-party (see D9)
**Status:** planning. Scaffold exists at `plugins-dev/magna/seo` — `composer.json` + `magna.json` only; `src/`, `routes/`, `database/migrations/` are empty.
**Depends on:** core `^1.0` (hard) · `magna/pages`, `magna/docs`, `magna/blog` — **all optional, capability-detected**

This document is the source of truth for the SEO plugin. Every repo claim in it was
verified against this working tree on 2026-08-14; file paths and line numbers are
given so each can be re-checked. §1 lists what the earlier draft got wrong — four of
those corrections move milestones or invert a dependency, so read §1 before §4.

Engineering gates are this repo's existing gates, not a restatement:
`vendor/bin/pint --test` project-wide, `vendor/bin/phpstan analyse` **level 9** with
zero errors, full `vendor/bin/pest` green, and
`tests/Feature/Architecture/ArchitectureTest.php` (600-line class ceiling,
`strict_types` everywhere, no debug statements). See `CLAUDE.md` → "Definition of
done". Plugin migrations run via `--path`.

---

## 1. Corrections to the earlier draft

**1.1 Package identity.** The draft says `magna-cms/seo` / `MagnaCms\Seo`. First-party
convention here is vendor `magna/*`, namespace `Magna\*` (`magna/pages` →
`Magna\Pages`, `magna/blog` → `Magna\Blog`). `magna-cms/docs` is the sole outlier.
The scaffold already declares `"name": "magna/seo"` and
`"entry": "Magna\\Seo\\SeoPlugin"` — keep those, and drop its `"version": "1.0.0"`
to `0.1.0`, since nothing is built.

**1.2 "magna-pages is not in this repo" is false.** `plugins-dev/magna/pages` holds
134 PHP files: `Render/PageRenderer`, `Routing/PageRouteResolver`,
`Routing/RedirectManager`, `Collections/CollectionMounts`, `Themes/ThemeAuditor`,
`Cache/PageCache`, `SiteKit`, `Experiments`, and a Vue builder. The old D1 blocker
does not exist.

**1.3 PHPStan is level 9; permissions are dot-separated.** The draft says level 8 and
"dash-separated permission keys". `phpstan.neon.dist` runs level 9, and every
manifest in the tree uses dots (`pages.content`, `blog.posts.view`, `seo.manage`).

**1.4 hreflang comes from core, not from Blog.** `Magna\Content\Entry` declares
`$locale` and `$translation_group` as first-class properties
(`src/Magna/Content/Entry.php:21`), and `Magna\Pages\Routing\LocalePrefix::urlFor()`
already builds locale-prefixed URLs. hreflang therefore works for pages, blog posts,
and every future content type with **zero** Blog dependency. Docs is the exception —
it keeps its own `docs_page_translations` table, handled by its adapter.

**1.5 The site base URL belongs to core.** `Magna\Settings\UrlSettings` owns
`frontend_url`, `cdn_url`, `preview_base_url`. `PagesSettings` states the boundary
explicitly: *"Host/URL facts (frontend URL, preview base, CDN) remain in core
UrlSettings — one owner for where the site lives, no drift."* The draft's §3.4 reads
it from pages settings, which would create precisely the drift that comment exists to
prevent.

**1.6 The SSRF utility already exists in core.**
`Magna\Webhooks\Support\WebhookUrlGuard` resolves the host, rejects
private/loopback/link-local/non-routable v4 and v6, and returns a **pinned address**
so the outbound connection cannot be DNS-rebound between check and connect. There is
also `NotPrivateUrlRule` for validation. The old D2 (promote Blog's `SafeHttpFetcher`
or vendor it) is moot — promote *core's* guard out of the `Webhooks` namespace.

**1.7 Redirects already exist in pages.** `pages_redirects` table,
`Magna\Pages\Routing\RedirectManager` with documented chain-collapse and loop-guard
behaviour, `Routing\PageRedirect`, `Listeners\RecordSlugRenameRedirect`, and
middleware in the pages request lifecycle. Building a second redirect engine inside
SEO is the single most damaging thing this plan could do — two engines means
production redirect loops. Resolved in D4.

**1.8 The delivery-side work is cheap, not milestone 8.**
`Magna\Contracts\DecoratesDeliveryResponse` exists, is wired by
`PluginContractWirer` into `magna.delivery_decorators`
(`src/Magna/Plugins/PluginContractWirer.php:117`), and is invoked per entry by
`EntryTransformer` (`src/Magna/Delivery/EntryTransformer.php:135`). Injecting a `seo`
object into delivery JSON is one interface method. The draft defers this to M8 behind
a decision; it is one of the cheapest, highest-leverage items and ships in S2.

**1.9 The entry-form seam already exists.** `Magna\Contracts\ExtendsEntryForm` appends
Filament components to any content type's entry form, wired at
`PluginContractWirer:107`. The SEO panel for entry-backed content is free. Only the
**pages Vue builder** and the **docs editor** need new seams.

**1.10 Docs already ships its own head SEO and its own sitemap.**
`plugins-dev/magna/docs/resources/views/layout.blade.php` hardcodes title,
description, canonical, OG, `twitter:card`, optional `$jsonLd`, and
`<meta name="robots" content="index, follow">`. `routes/web.php` serves
`/docs/sitemap.xml` from `DocsPageController::sitemap()`. That hardcoded
`index, follow` is a live bug: a staging docs install indexes itself. SEO must take
these over rather than sit beside them, or the site emits conflicting duplicate tags.

**1.11 A theme can delete your `<head>`.** `PageRenderer` renders through
`ThemeViewResolver::layoutView()`, and a theme replaces the entire layout via
`views/system/layout.blade.php`. Any head seam that assumes the built-in
`magna-pages::page` blade is one theme install away from emitting no SEO tags at all,
silently. Highest-severity design risk in the plugin; handled in §4.6.

**1.12 The local Blog plugin is a stub.** `plugins-dev/magna/blog` contains three PHP
files (`BlogPlugin.php`, a demo seeder, two schemas). The draft asserts Blog has a
`MetaRegistry` extension point, a `SafeHttpFetcher`, an RSS feed, FAQ/HowTo blocks,
and a `CachesDeliveryResponse` trait. **None of that is verifiable in this tree** — it
lives on the other device. Every Blog-derived assumption below is tagged
`[blog-unverified]` and must never become a build dependency.

**1.13 Docs content is not an `Entry`.** Docs uses `docs_pages` /
`docs_page_translations` and a `DocPage` model, not `magna_entries_*`. The SEO subject
abstraction therefore cannot be typed against `Magna\Content\Entry`; it must be a
plain contract a non-`Entry` source can satisfy.

**1.14 No entry→URL builder exists anywhere.** `PageRouteResolver::resolve()`
(`src/Routing/PageRouteResolver.php:27`) maps URL→entry. The inverse — entry→absolute
canonical URL honouring `collection_mounts`, locale prefixes and the home-page entry —
does not exist. Canonical tags, sitemap `<loc>`, hreflang `href`, OG `url` and
redirect targets all need it, and they must all use the *same* one. Prerequisite work
(§4.2), and it belongs in pages.

### Second-pass findings (not in the earlier draft at all)

**1.15 `public/robots.txt` shadows any dynamic route.** The file exists and contains
`User-agent: *` / `Disallow:` — allow-everything. The web server serves `public/`
files directly, before PHP runs, so a dynamic `/robots.txt` route would **never
fire**. The robots editor is dead on arrival unless the static file is removed. It is
also a correctness bug on its own terms: it tells crawlers to index staging. Handled
in §4.5.

**1.16 Route precedence is already solved — SEO can own its own URLs.** Pages mounts
the public site via `Route::fallback(PageController::class)`
(`plugins-dev/magna/pages/routes/web.php`), the lowest-priority mechanism Laravel has,
with the invariant documented in the file. Any explicit route the SEO plugin registers
therefore wins automatically, regardless of plugin boot order. So SEO serves
`/sitemap.xml`, `/sitemap-*.xml` and `/robots.txt` **itself**, and those work on a
docs-only or headless install with no pages plugin present. The draft's assumption
that pages must "host" the sitemap is wrong and was one of the reasons it made pages a
hard dependency.

**1.17 A raw-echo head variable would be rejected by the theme auditor.**
`ThemeAuditor::RAW_ECHO_ALLOWLIST` is `['tokensCss', 'headerPartHtml',
'footerPartHtml', 'popupsHtml', 'mainHtml', 'sectionsHtml']`, and any other `{!! !!}`
in a theme view is a finding. So `{!! $seoHead !!}` in a theme layout is not viable.
The head seam **must** be a Blade directive. This turns a DX preference into a hard
constraint.

**1.18 `seo_audits` collides with core's audit domain.** `src/Magna/Audit/` is the
activity/audit-log subsystem (`AuditLog`, `AuditServiceProvider`). Naming SEO's crawl
results `seo_audits` / `SeoAudit` will confuse every future reader. Renamed to
`seo_scans` / `seo_scan_issues`, service `SiteScanner`.

**1.19 The manifest has no `recommends` field.** `Manifest` and `ManifestValidator`
support `requires` and `conflict` only. A soft dependency is expressed as no
declaration plus a `Magna\Notices\DashboardNotice`, not by adding a manifest field for
one plugin's benefit.

---

## 2. Positioning: what "the no.1 SEO-friendly CMS" has to mean

Feature-count parity with Yoast is not the goal, and chasing it is how this plugin
becomes large and mediocre. Search engines do not reward a CMS for having a settings
screen. Three pillars, in priority order.

**Pillar 1 — Correct by construction (the actual moat).** A Magna site should be
technically flawless *before anyone opens the SEO plugin*: one canonical URL per piece
of content, no parameter-duplicated pages, correct status codes (200 / 301 / 404 /
410, never a soft-404), `lastmod` that tracks real content change, `width` and
`height` on every rendered image so CLS is structurally near zero, no render-blocking
SEO markup, and `noindex` on non-production by default. WordPress structurally cannot
offer this — it emits duplicates by default (`?p=`, attachment pages, date and tag
archives, feed URLs) and every WordPress SEO plugin burns half its surface area
suppressing them. Magna has no such legacy to suppress. **This pillar is measured, not
asserted** — see the scorecard in §8.

**Pillar 2 — One SEO layer, every surface.** Pages-rendered HTML, docs-rendered HTML,
the delivery JSON API, and any third-party plugin frontend all get identical meta,
from one store, through one resolver. No competitor does this, because none of them
has both a rendered site and a first-class headless API over the same content.

**Pillar 3 — Match the paid table stakes.** Focus keyword, deterministic content
analysis, SERP preview, schema, sitemaps, redirects, Search Console data in the
editor. These do not win deals; their absence loses them.

### 2.1 Competitive read

| Capability | Yoast Premium | Rank Math Pro | AIOSEO Pro | SEOPress Pro | SEOmatic (Craft) | Magna SEO |
| --- | --- | --- | --- | --- | --- | --- |
| Meta templating engine | yes | yes | yes | yes | yes | 1.0 |
| SERP preview | yes | yes | yes | yes | yes | 1.0 |
| Deterministic content analysis | strongest | strong | medium | medium | none | 1.0 |
| Schema `@graph` | yes | strongest | yes | yes | yes | 1.0 |
| Sitemap index + children | yes | yes | yes | yes | yes | 1.0 |
| Redirects + 404 log | Premium | yes | Pro | Pro | partial | 1.0 |
| hreflang / i18n | add-on | partial | partial | partial | yes | 1.0, free |
| Search Console in editor | partial | yes | yes | partial | no | 1.0 |
| IndexNow | yes | yes | yes | yes | no | 1.0 |
| Internal-link suggestions | Premium | Pro | Pro | no | no | 1.1 |
| Site audit | no | partial | partial | no | no | 1.0 static, 1.1 HTTP |
| Headless / API-native meta | no | no | no | no | partial | **1.0 — unique** |
| Any content type, any plugin | CPT | CPT | CPT | CPT | sections | **structural** |
| AI assist | credit-gated | credit-gated | credit-gated | limited | no | 2.0, BYO key |

Claims from the draft that will not survive contact with a reviewer, and are dropped:

- *"Bundled crawler beats Screaming Frog / Ahrefs."* No. A CMS-internal crawler sees
  only your own site, with no backlink index, no keyword volume, no competitor data.
  It is genuinely useful **technical hygiene** tooling and must be sold as that.
- *"AI-first is the wedge."* No. All four incumbents shipped AI meta generation in
  2023–24. In 2026 it is a checkbox, not a moat, and running it on the vendor's
  credits is an unbounded recurring cost with nothing defending it. Correctly deferred.
- *"hreflang free vs paid add-on."* True and worth keeping — but the credit belongs to
  core `Entry.locale` / `translation_group`, not to Blog.

What is left is defensible and verifiable: headless and rendered SEO from one store;
content-type-agnostic by construction; technically correct output at zero
configuration.

---

## 3. Dependency model — the hard requirement is inverted

The draft makes `magna/pages` a hard `requires`. **Rejected.** Three configurations
break under it, and all three exist in this repo today:

1. **Docs-only install.** `magna/docs` serves its own HTML at `/docs/*` through its own
   routes and layout, with no pages involvement, and has SEO needs right now. A hard
   requirement would force a docs site to install the entire visual page builder to
   get a canonical tag.
2. **Pure headless.** Core delivery API at `/api/v1/content/{type}/{id}` plus an
   external Next / Nuxt / Astro frontend — Magna's stated architecture.
   `DecoratesDeliveryResponse` works with no pages plugin at all.
3. **Third-party plugin frontends.** `Magna\Contracts\ProvidesFrontendPages` lets any
   plugin serve its own pages; those deserve SEO too.

**Decision: `requires` stays empty. Every renderer integration is capability-detected.**

```json
"requires": {},
"conflict": {}
```

SEO registers a head provider, a delivery decorator, and its own sitemap/robots routes
unconditionally. Renderers *pull* from the head provider. With no renderer installed,
the delivery payload and sitemaps still work.

The boot-order concern that motivated the hard requirement is real but solved
differently: SEO does not need to boot after pages, because pages **calls** SEO at
render time, not at boot time. Registration order is irrelevant for a pull seam, and
§1.16 shows route precedence is already guaranteed by `Route::fallback`.

Since `Manifest` has no `recommends` field (§1.19), a pages-less install surfaces a
`Magna\Notices\DashboardNotice`: *"SEO is active. No HTML renderer is installed, so
meta is served through the delivery API and sitemaps only."*

This is exactly the rule `CLAUDE.md` states for core — *"if core needs to branch on
which plugin is installed, that behavior belongs behind a contract/hook"* — applied
between plugins.

---

## 4. Architecture

### 4.1 Component map

```
Magna\Seo
├── Contracts\        SeoSubject, SeoSubjectSource, SeoImage, SeoCrumb, SeoAuthor
├── Registry\         SeoSourceRegistry
├── Meta\             MetaResolver, TemplateEngine, TokenRegistry, IndexabilityPolicy
├── Head\             HeadPayload, HeadHtmlRenderer, DocumentHeadProvider
├── Delivery\         DeliverySeoDecorator
├── Schema\           SchemaGraphBuilder + SchemaNodeFactory per type + SchemaValidator
├── Sitemap\          SitemapIndex, SitemapChunker, SitemapCache, RobotsTxtBuilder
├── Redirects\        RedirectStore (facade), NotFoundLogger, RedirectImporter
├── Analysis\         ContentAnalyser + AnalysisCheck implementations
├── Scan\             SiteScanner + ScanCheck implementations, ScanIssue
├── Integrations\     IndexNow, SearchConsole, BingWebmaster, VerificationTags
├── Sources\          PageSubjectSource, DocsSubjectSource, BlogSubjectSource
├── Filament\         resources, settings pages, SEO Health dashboard
└── Support\          SeoMetaRepository, SeoSettings
```

Two of these want to become god-classes and must be designed as collaborator sets from
the first commit, not split later when they trip the 600-line ceiling:
`SchemaGraphBuilder` + one `SchemaNodeFactory` per schema type, and `ContentAnalyser` +
one `AnalysisCheck` class per check.

### 4.2 Prerequisite: `EntryUrlBuilder` (lands in pages)

Nothing here is correct without one authoritative entry→URL function. Canonical tags,
sitemap `<loc>`, hreflang `href`, OG `url`, redirect targets and scan comparisons must
agree byte-for-byte, or the plugin emits the very canonical/sitemap conflicts it is
built to detect.

```
Magna\Pages\Routing\EntryUrlBuilder
    absoluteUrl(Entry $entry, ?string $locale = null): ?string
    relativePath(Entry $entry, ?string $locale = null): ?string
```

Rules it owns: base from `UrlSettings::frontend_url`, falling back to the request host;
the home-page entry maps to `/`, never `/home`; mounted collection types take their
prefix from `CollectionMounts`; locale prefixing via `LocalePrefix::urlFor()`; returns
`null` for content that is not publicly renderable. Non-`Entry` sources supply their
own URL through their adapter — docs already has `route('docs.web.show', $slug)`.

Small pages change; blocks S1.

### 4.3 The subject seam

```
Magna\Seo\Contracts\SeoSubject         // readonly value object
Magna\Seo\Contracts\SeoSubjectSource   // a registered content source
Magna\Seo\Registry\SeoSourceRegistry   // singleton, keyed by source handle
```

`SeoSubject` is deliberately **not** an interface models implement — `DocPage` is not
an `Entry` (§1.13) and a third-party source may not be Eloquent at all:

```
key          string      // "entry:page:01H…", "docs:getting-started"
type         SubjectType // article | page | doc | term | author | archive | home
url          string      // absolute, from the source's own builder
title        string
plainText    string      // body, tags stripped — feeds analysis and description fallback
excerpt      ?string
locale       string
alternates   array<string,string>   // locale => absolute url, for hreflang
updatedAt    DateTimeImmutable
publishedAt  ?DateTimeImmutable
images       list<SeoImage>         // id, url, width, height, alt — from Magna\Media
breadcrumbs  list<SeoCrumb>
author       ?SeoAuthor
indexable    bool                   // the source's own verdict, before overrides
raw          array<string,mixed>    // source extras: faq blocks, doc collection, feed url
```

`SeoSubjectSource` supplies a handle, a label, `resolve(string $id): ?SeoSubject`, a
`chunk(callable)` for sitemap and scan iteration, and the model class it maps to so
`magna_seo_meta` can attach. **Registering a source is the entire integration
surface** — a new plugin becomes SEO-aware with one class and zero edits to SEO.
Sources register in their own `boot()` via the container, guarded with
`class_exists(SeoSourceRegistry::class)` so no plugin hard-depends on SEO either.

Registry hardening, not optional: duplicate-handle rejection, deterministic ordering,
and an unresolvable-source path that degrades to "no meta" instead of throwing inside a
page render.

### 4.4 Store: `magna_seo_meta`

Polymorphic, unique on `(seoable_type, seoable_id)`, matching the table the scaffold's
manifest already declares for uninstall. Columns: `title`, `description`,
`canonical_url`, `robots_index`, `robots_follow`, `robots_advanced` (json —
`noarchive`, `nosnippet`, `max-snippet`, `max-image-preview`, `max-video-preview`),
`og_title`, `og_description`, `og_image_id`, `twitter_card`, `twitter_title`,
`twitter_description`, `twitter_image_id`, `focus_keywords` (json),
`schema_overrides` (json), `analysis_cache` (json), `analysis_computed_at`.

Two disciplines the draft misses:

- **No ad-hoc key bag.** The draft proposes WordPress-style arbitrary keys with
  "controlled public exposure". Rejected — that is how Yoast's meta table became
  unqueryable, and "controlled exposure" is how a private field leaks into delivery
  JSON. Typed columns for registered fields; if a third party later needs a custom
  field, add an explicitly registered extension mechanism then.
- **Bulk loading is the only public read path for collections.** Sitemaps and scans
  touch every row. `SeoMetaRepository::forMany(iterable $subjects)` returns a keyed
  map; a per-subject lazy load turns a 50 000-page sitemap into a timeout. Ship a
  regression test asserting query count on a 500-entry sitemap build.

### 4.5 Emission: one pipeline, three outlets

```
SeoSubject
  → MetaResolver     (type defaults → per-type template → per-entity override)
  → HeadPayload      (title, metas[], links[], jsonld[] — values already escaped)
  ├→ HeadHtmlRenderer → string for Blade      (pages, docs, plugin frontends)
  └→ DeliverySeoDecorator → { meta{}, links[], jsonld[], head_html } in delivery JSON
```

One resolver, one payload object, two serialisers. The JSON outlet ships `head_html`
**and** the structured form, so a Next.js app can drive its own `<Head>` primitives
rather than dangerously setting inner HTML.

JSON-LD escaping is not "call `json_encode`". It must be
`JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE`
so that a `</script>` inside a title cannot break out of the block. Cover it with an
explicit regression test whose fixture title contains
`</script><img src=x onerror=alert(1)>`.

**`robots.txt` and sitemaps are SEO's own routes** (§1.16), registered explicitly so
they beat pages' `Route::fallback` and work with no pages plugin installed:
`/robots.txt`, `/sitemap.xml`, `/sitemap-{source}-{page}.xml.gz`.

**The static `public/robots.txt` must go** (§1.15). On enable, `SeoPlugin::enable()`
renames it to `public/robots.txt.magna-backup` and records that it did so; on disable,
it restores it. The dynamic builder then serves an environment-aware default:
`Disallow: /` outside production, and in production an allow-all plus a `Sitemap:`
line pointing at `/sitemap.xml`. Never delete the file outright — a site owner may
have edited it.

### 4.6 The head seam (new core contract)

```
Magna\Contracts\ProvidesDocumentHead
    documentHead(DocumentHeadContext $context): ?DocumentHead
```

Core wires implementers into `magna.document_head_providers` in
`PluginContractWirer`, in exactly the shape already used for
`DecoratesDeliveryResponse` and `ExtendsEntryForm` — same file, same accumulate-in-
container idiom, no new mechanism invented. Core then ships a `@magnaHead` Blade
directive rendering every provider's output. It would be core's first Blade directive
(core currently only calls `Blade::render()`, in `LicensingServiceProvider:81`), so
register it in `MagnaServiceProvider`.

A renderer needs one line:

```blade
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @magnaHead
```

`@magnaHead` emits `<title>` too, so layouts drop their own
`<title>{{ $title }}</title>`. With no provider bound it falls back to a plain
`<title>` plus charset, so an SEO-less install still renders valid HTML.

A directive is not a style preference here — it is forced by §1.17: a `{!! $seoHead !!}`
in a theme view is rejected by `ThemeAuditor::RAW_ECHO_ALLOWLIST`.

**Theme omission (§1.11) — two-layer defence, both required:**

1. `Magna\Pages\Themes\ThemeAuditor::auditView()` already source-scans theme views with
   regex; add a check that a theme shipping `views/system/layout.blade.php` without
   `@magnaHead` fails the audit with an actionable message. Fail loud at install time.
2. An **opt-in, default-off** `HeadFallbackInjector` response middleware that inserts
   the fragment before `</head>` when the directive did not run — detected by the
   directive setting a request-scoped marker. Off by default because rewriting response
   bodies is a correctness hazard; on for people running third-party themes they cannot
   edit.

The injector is never the primary path.

### 4.7 Caching

- **Head fragments cache with the page, not separately.** `Magna\Pages\Cache\PageCache`
  already stores rendered HTML, so a cache hit never re-runs meta resolution;
  resolution cost only exists on a miss. Building a second fragment cache guarantees
  drift between the two.
- **Sitemaps** live in the tagged cache, purged through
  `SurrogateKeyCollector::addType()` / `addEntry()` keys via
  `EdgeCacheDispatcher::dispatch()`, so the CDN copy dies with the local one.
- **Any SEO purge path rides `Magna\Pages\Cache\PurgePageCache`** — one purge owner.
- **Content analysis is computed on save** into `analysis_cache`, never at render.

### 4.8 Outbound HTTP

Promote core's guard to a shared home:

```
Magna\Http\OutboundUrlGuard   (moved from Magna\Webhooks\Support\WebhookUrlGuard)
Magna\Http\SafeHttpClient     (guard → pin resolved IP → Http::withOptions)
```

Keep a deprecated `WebhookUrlGuard` alias for one release, per `CLAUDE.md` → "Public
API stability". Every SEO fetch — IndexNow, Search Console, PSI, the 1.1 crawler — goes
through `SafeHttpClient` with per-host rate limiting and a hard timeout. Do not vendor
Blog's copy; do not import from Blog.

### 4.9 Admin surface

Filament 5, panel mounted at `/` (no `/admin` prefix).

- **SEO Health** dashboard: issue counts by severity, indexation coverage, Search
  Console summary, last scan time.
- **Redirects** and **404 log** resources (D4).
- **Schema templates** resource.
- **Settings pages**: general (site name, separator, organisation/person identity,
  social profiles), per-content-type templates and defaults, sitemaps, `robots.txt`,
  webmaster verification tokens, integrations. Credentials use the settings `#[Secret]`
  attribute (`src/Magna/Settings/Attributes/Secret.php`) for at-rest encryption.
- **Entry form panel** via `ExtendsEntryForm` — SERP preview, focus keyword, content
  analysis, social overrides, schema summary, robots controls. Free for every
  entry-backed content type.
- **Pages Vue builder panel** — new `Magna\Pages` seam: a registry of builder sidebar
  panels, each declaring an API endpoint plus a mount point in the Vue app. SEO ships
  its panel as a pre-built asset, mirroring how docs ships pre-built CSS.
- **Docs editor panel** — the same section added to docs' `DocPageResource` via a
  docs-side hook.

Permissions, dot-separated, replacing the scaffold's single `seo.manage`:
`seo.meta.edit`, `seo.settings.manage`, `seo.redirects.manage`, `seo.scans.run`,
`seo.integrations.manage`.

Scheduled work (scans, Search Console sync, sitemap warm) registers with the repo's
existing idiom: `$this->callAfterResolving(Schedule::class, …)` in the plugin's
service provider, as `AuditServiceProvider` and `BackupServiceProvider` already do.

---

## 5. Integration contracts, per plugin

### 5.1 magna/pages

Pages provides:
- `EntryUrlBuilder` (§4.2) — new.
- `@magnaHead` in `resources/views/page.blade.php`, replacing its `<title>` line.
- `ThemeAuditor` check for `@magnaHead` — new.
- A builder sidebar panel registry — new.
- Its existing redirect engine, behind a thin `RedirectStore` facade (D4).
- Page-level `noindex` signals for maintenance mode and the not-found page. Pages
  already knows both states via `PagesSettings`; SEO must not guess them.

Pages consumes nothing from SEO and never imports `Magna\Seo`.

### 5.2 magna/docs

- Strip the hardcoded SEO block from `layout.blade.php`, replace with `@magnaHead`,
  keep the favicon and asset links. **This removes the hardcoded
  `<meta name="robots" content="index, follow">` (§1.10), a live staging-indexing bug.**
- `DocsSubjectSource`: `DocPage` → `SeoSubject`, with `alternates` from
  `docs_page_translations`, `images` from the featured image, breadcrumbs from the
  `DocCollection` hierarchy, `type: doc`.
- `/docs/sitemap.xml` becomes a 301 to `/sitemap-docs.xml` when SEO is enabled, so
  already-submitted sitemaps keep working; docs keeps serving its own when SEO is
  absent (conditional registration via `class_exists`). Do not simply delete the route.
- `route('docs.web.show', …)` stays the URL authority for doc subjects.
- Default schema for docs is `TechArticle` + `BreadcrumbList`, not `Article`.

### 5.3 magna/blog `[blog-unverified]`

Written so Blog can satisfy it without SEO knowing anything about Blog:

- Blog registers `BlogSubjectSource` in its own `boot()`, guarded by
  `class_exists(SeoSourceRegistry::class)`.
- Blog posts are `Entry`-backed (`magna_entries_blog_post`), so `locale` /
  `translation_group` hreflang and `EntryUrlBuilder` work with no blog-specific code —
  provided blog is mounted through `collection_mounts`.
- If Blog ships FAQ/HowTo structured blocks, they surface via `SeoSubject::$raw['faq']`
  and `['howto']`, and the schema engine reads documented keys. If they do not exist,
  schema degrades silently. No hard dependency either way.
- **Do not reimplement Blog's RSS.** If it exists, link it from `<head>` through
  `raw['feed_url']`. If it does not, SEO ships no feed in 1.0.
- Blog's `MetaRegistry`, `SafeHttpFetcher` and `CachesDeliveryResponse` are unused —
  SEO uses core's equivalents (§1.6, §4.7).

Action: when the Blog device syncs, diff its real surface against this section before
S2 ships.

### 5.4 Third-party and future plugins

The published contract is: implement `SeoSubjectSource`, register it, and put
`@magnaHead` in your layout if you render your own HTML. That is all of it. It ships as
a `DocPage` under an "SEO integration" collection, per `CLAUDE.md`'s documentation rule.

### 5.5 Core changes required

Small, and each justified beyond SEO:

1. `Magna\Contracts\ProvidesDocumentHead`, its wiring in `PluginContractWirer`, and the
   `@magnaHead` directive — any renderer benefits.
2. `Magna\Http\OutboundUrlGuard` / `SafeHttpClient` promoted out of `Webhooks` — any
   plugin making outbound calls benefits.
3. Nothing else. No `if (plugin === 'seo')` branch anywhere in `src/Magna/`.

---

## 6. Decisions — all locked

**D1 — magna-pages availability.** Not a blocker; it is at `plugins-dev/magna/pages`.
**Closed.**

**D2 — SSRF utilities.** Promote core's `WebhookUrlGuard` to `Magna\Http`, keep a
deprecated alias for one release. Blog's copy is not touched. **Closed.**

**D3 — Editor panel seam.** Three-part: entry forms use the existing `ExtendsEntryForm`
(free); the pages Vue builder gets a new panel-registry seam in S7; docs gets a small
resource hook in S7. **Closed.**

**D4 — Redirect ownership. Decided: pages keeps the engine for 1.0; SEO owns the UX;
redirects move to core in 1.1.**

For 1.0, `pages_redirects`, `RedirectManager`, the middleware and the slug-rename
listener stay exactly where they are, keeping their chain-collapse and loop-guard
behaviour. Pages exposes a thin `RedirectStore` facade. SEO ships the Filament
resource, CSV import/export, the 404 log, and "create a redirect from this 404" — the
parts users actually pay for elsewhere. No migration, no data risk, no duplicate
middleware, and a pages-without-SEO install keeps working unchanged.

The known gap: with pages absent, a docs-only or headless install gets no HTTP
redirects in 1.0. It still gets 404 logging and redirect hints in the delivery payload,
and the limitation is documented in the README rather than hidden.

**1.1 closes that gap** by promoting the engine to core `Magna\Http\Redirects` with a
migration from `pages_redirects`, at which point every install gets redirects. Core is
the right long-term owner — a redirect is an HTTP concern, not a pages concern and not
an SEO concern. Doing it in 1.1 rather than 1.0 respects `CLAUDE.md`'s rule against
redesigning an in-use architectural decision as a side effect of unrelated work: it
gets its own task, with its own migration and its own tests.

404 logging is new work either way and lands in SEO as `seo_not_found_log`, sampled,
capped, with a retention setting. An uncapped 404 table is a disk-fill vector on any
crawled site.

**D5 — Crawler scope. Decided: internal only.** 1.0 ships a **static scan** that reads
the database and makes zero HTTP requests (§7 S8). 1.1 adds an opt-in HTTP crawler for
link checking. No external backlink data ever — that is a paid-data business, not a CMS
feature, and pretending otherwise invites the Ahrefs comparison the plugin loses.

**D6 — Headless delivery SEO. Decided: keep it, and promote it to S2** alongside head
rendering. The dependency inversion in §3 makes headless-without-pages a first-class
supported configuration, not an edge case.

**D7 — AI provider. Decided: Phase 2 only, bring-your-own-key, contract-based provider
with Claude as the default.** No bundled credits in the first AI release — bundling
creates an unbounded cost liability on a self-hosted product. **Closed for Phase 1.**

**D8 — Multi-site / multi-domain. Decided: not supported in 1.0.** `UrlSettings` models
a single `frontend_url`. State this explicitly in the README rather than
half-supporting it. Revisit if core grows a site concept.

**D9 — Licensing. Decided: `magna/seo` is free and MIT, bundled as first-party.**

The stated goal is for Magna to be the most SEO-friendly CMS available. Pillar 1 —
"correct by construction" — is a claim about *every Magna install*, and §8's scorecard
is meant to be run in CI and published. Gating the technical-SEO layer behind a licence
makes that claim false for the installs that did not pay, which defeats the entire
positioning. The scaffold already declares `"license": "MIT"`; keep it.

Monetisation goes to a separate `magna/seo-pro` plugin after 1.0, through the existing
Marketplace and licensing machinery, carrying the Phase 2 work: the AI suite, the HTTP
crawler, the internal-link graph, OG image generation, and title/description A/B
testing. That gives a clean paid boundary later, with nothing re-licensed and no
feature ever removed from a free install.

**D10 — Docs sitemap takeover. Decided: 301 `/docs/sitemap.xml` to `/sitemap-docs.xml`
when SEO is enabled**, with docs keeping its own route when SEO is absent. Two sitemap
sources listing the same URLs is exactly the duplicate-signal problem this plugin
exists to prevent, and a 301 preserves every sitemap already submitted to Search
Console.

**D11 — Scan table naming. Decided: `seo_scans` / `seo_scan_issues`, service
`SiteScanner`** — `seo_audits` collides with core's `Magna\Audit` activity-log domain
(§1.18).

**D12 — Static `public/robots.txt`. Decided: back it up and remove it on enable,
restore on disable** (§4.5). Without this the robots editor is unreachable, because the
web server serves the file before PHP runs.

---

## 7. Phase 1 — road to 1.0, no AI

Every stage ends on the full repo gate. Ordered so something is verifiable in a browser
from S2 onward.

**S0 — Foundations.**
Manifest corrected: version `0.1.0`, dot-separated permissions, empty `requires`.
Core work: `ProvidesDocumentHead` + `@magnaHead` + wirer entry; `Magna\Http` guard
promotion. Pages work: `EntryUrlBuilder`, `ThemeAuditor` check. SEO work: `SeoSubject`
/ `SeoSubjectSource` / `SeoSourceRegistry`, `magna_seo_meta` migration and repository
with the bulk read path, `SeoSettings`, and a test harness with a fake source so SEO's
tests never require pages or docs to be installed.
*Exit: registry unit-tested; an SEO-less install still renders pages identically.*

**S1 — URL and indexability truth.**
Canonical resolution for every source. Indexability policy covering draft, scheduled,
maintenance mode, the not-found page, non-publicly-renderable content types,
non-production environments, and **preview-token requests** (`PreviewTokenService`
exists in core — a preview must always be `noindex`, no exceptions). Adapters for
pages, docs, and a stub blog source.
*Exit: a table-driven test asserting canonical + robots across ~30 content states.*

**S2 — Meta engine, head rendering, delivery payload.**
Template engine (`%%title%%`, `%%sitename%%`, `%%sep%%`, `%%excerpt%%`, `%%category%%`,
`%%date%%`, `%%locale%%`, plus source-registered custom tokens), per-type defaults,
per-entity overrides, `HeadPayload`, `HeadHtmlRenderer`, `DeliverySeoDecorator`.
`@magnaHead` wired into the pages and docs layouts; docs' hardcoded block removed.
*Exit: `curl` a page, a doc, and `/api/v1/content/{type}/{id}` — consistent meta on all
three. XSS regression test green.*

**S3 — Social.**
OpenGraph and Twitter cards, media picker integration, `og:image:width` /
`og:image:height` taken from `Magna\Media` (free, and it fixes the most common OG
failure in the wild), fallback chain (entity override → featured image → first content
image → site default), per-network overrides, `article:published_time` and
`article:modified_time`.
*Exit: snapshot test of emitted tags, plus a manual pass through the Facebook and X
card debuggers.*

**S4 — Structured data.**
`@graph` engine: `WebSite` (with `SearchAction` when a search route exists),
`Organization` or `Person` for site identity, `WebPage`, `Article` / `BlogPosting` /
`TechArticle` by subject type, `BreadcrumbList`, `ImageObject`, and `FAQPage` / `HowTo`
from `raw` when a source supplies them. Node `@id` linking so the output is one graph,
not five islands. Local schema.org shape validation, no network call. Filament schema
template builder with display conditions.
*Exit: Google Rich Results Test passes on a page, a post, and a doc.*

**S5 — Sitemaps, robots, hreflang.**
Sitemap index plus per-source child sitemaps, paginated at 5 000 URLs (not the 50 000
maximum — smaller files reprocess faster and isolate errors), `lastmod` from real
content change, image entries, gzip, tagged cache with surrogate-key purge. Dynamic
`robots.txt` with a `Sitemap:` reference and an environment-aware default, after the
static file is backed out (D12). hreflang from `Entry.locale` / `translation_group` and
from `docs_page_translations`, always emitting a self-referencing alternate and an
optional `x-default`.
*Exit: a 10 000-entry sitemap builds under a fixed query-count assertion; hreflang
reciprocity test proves every alternate points back.*

**S6 — Redirects and 404s.**
Per D4: SEO admin over pages' engine via `RedirectStore`, CSV import/export,
`seo_not_found_log` with sampling and a retention cap, one-click redirect from a logged
404, regex and query-aware rules, `410` support. Delivery API emits redirect hints for
headless frontends.
*Exit: pages' chain-collapse and loop-guard tests still green behind the facade; the
404 table cannot exceed its cap.*

**S7 — Editor experience.**
SERP preview with real pixel-width truncation (canvas measurement against Google's
actual font metrics, desktop and mobile). Focus keyword. **Deterministic content
analysis**: keyword in title / description / URL / H1 / first paragraph, keyword density
within a sane band, heading distribution, internal and outbound link counts, image alt
coverage, paragraph and sentence length, passive voice and transition words (English
first, other locales pluggable), Flesch reading ease. A score with per-check
explanations, never a bare number. Panels in the Filament entry form, the pages
builder, and the docs editor.
*Exit: analysis runs on save, is cached, and adds zero render-path cost; scoring rules
unit-tested against fixture text.*

**S8 — Static site scan (no HTTP).**
Database-driven checks: missing or duplicate titles and descriptions, thin content,
orphan pages (no internal inbound link), canonical conflicts, redirect chains and
loops, `noindex` pages present in a sitemap, hreflang gaps and non-reciprocal
alternates, missing image alt text, sitemap/`robots.txt` disagreement, schema
validation failures. Queued, scheduled and on-demand, writing `seo_scans` /
`seo_scan_issues`, surfaced on SEO Health with a "fix this" deep link per issue.
*Exit: a 5 000-entry site scans within a stated time budget; every check has a fixture
that trips it.*

**S9 — Search engines.**
IndexNow on `EntryPublished` / `EntryUpdated` / `EntryDeleted` — queued, deduplicated
and batched, never one ping per save — with the key file served from the site root.
Google Search Console OAuth, surfacing per-URL impressions, clicks and average position
inside the editor. Bing Webmaster. Verification meta tags for Google, Bing, Pinterest
and Yandex. Credentials encrypted with `#[Secret]`. All calls through `SafeHttpClient`.
*Exit: token refresh and revocation paths tested; a failing integration degrades to a
dashboard notice and never 500s a content save.*

**S10 — Migration, documentation, 1.0 hardening.**
Importers for Yoast, Rank Math, AIOSEO and SEOPress (WXR plus their REST shapes), each
with a dry-run diff before writing. Redirect import from the same sources. Role and
permission wiring. `DocPage` documentation: integration guide, token reference, schema
reference, headless usage for Next / Nuxt / Astro. README including the D8 single-site
limitation and the D4 pages-less redirect limitation. Full security pass: SSRF, XSS on
every emitted surface, permission checks on every action, encrypted credentials, and a
test proving unpublished content never leaks meta through delivery.
*Exit: the whole gate, plus a manual audit against a real site.*

---

## 8. The proof: "SEO-friendly by construction" scorecard

Pillar 1 is only real if it is measured. Fix this scorecard, run it in CI against a
seeded demo site, and publish the result. Every item is pass/fail and requires no
configuration by the site owner:

1. Exactly one canonical URL per piece of content; no query-parameter duplicates.
2. Every public URL returns 200; every removed URL returns 301 or 410; no soft-404.
3. `lastmod` changes only when content changes, never on a cache warm.
4. Every rendered image carries `width` and `height`.
5. No `noindex` page appears in any sitemap; no sitemap URL redirects.
6. Every hreflang alternate is reciprocal and self-referencing.
7. JSON-LD parses and validates on every page type.
8. Non-production environments emit `noindex` without being configured to.
9. `robots.txt` and the sitemaps never contradict each other.
10. Head SEO output adds no blocking request and no measurable render cost.

This is simultaneously the marketing claim and the regression suite. If a release
breaks an item, the claim is false and CI says so before a user does.

---

## 9. Phase 2 — after 1.0 is stable

Delivered as `magna/seo-pro` through the Marketplace (D9), except where noted.

**2.1 — HTTP crawler.** Opt-in, rate-limited, SSRF-guarded crawl of the live site:
broken internal and external links, redirect chains as actually served, mixed content,
response headers, real status codes. Core Web Vitals from PSI / CrUX field data. This
upgrades S8's static scan rather than replacing it.

**2.2 — Internal linking.** A link graph built from rendered content: orphan detection
with suggested parents, deterministic (non-AI) related-content suggestions from term
overlap, inbound-link counts per page, link-equity view. This is Yoast Premium's
flagship feature and it needs no AI at all.

**2.3 — AI suite.** Bring-your-own-key, contract-based provider, Claude as default.
Meta and OG description generation, alt text, schema auto-detection, content briefs
against a target keyword, semantic internal-link suggestions layered over 2.2's graph,
keyword clustering, SERP-intent classification, bulk operations with a review queue.
Non-negotiables: every generation is a *suggestion* a human accepts; results are cached
and content-hashed; a per-site token budget with a hard stop; the provider is swappable;
the plugin stays fully functional with AI switched off. Ship only after 1.0 has been
stable in the field — an AI layer on an unstable base is how the base never gets fixed.

**2.4 — Automatic OG image generation.** Template-driven, rendered server-side, cached,
invalidated on title change.

**2.5 — Advanced surfaces.** Google News and video sitemaps; `Product`, `Recipe`,
`Event`, `JobPosting`, `Course` schema; local SEO with `LocalBusiness` and
multi-location; ecommerce SEO once a commerce plugin exists.

**2.6 — Measurement.** Title and description A/B testing driven by Search Console CTR.
Reuse `Magna\Pages\Experiments` — do not build a second experiments framework. Rank
tracking is deliberately excluded: it requires paid SERP data.

**2.7 — Core, not Pro: redirects to core** (D4, shipped in 1.1) and **multi-site**
(D8), if core grows a site concept.

---

## 10. Risks, ranked

1. **Theme layouts omitting `@magnaHead`** — total, silent SEO loss on a custom theme.
   Mitigated by the ThemeAuditor check plus the opt-in injector (§4.6). Ranked first
   because the failure is invisible.
2. **Blog assumptions** (§1.12) — every Blog-derived feature is `[blog-unverified]`.
   None may become a build dependency before the diff in §5.3.
3. **Redirect duplication** (§1.7, D4) — two engines means production redirect loops.
   The `RedirectStore` facade must be the only write path SEO knows.
4. **Sitemap and scan performance at scale** — a 100 000-page site must not time out.
   Query-count assertions and chunked iteration from the first commit, not retrofitted.
5. **The 600-line ceiling** — the schema engine and the analysis engine both want to be
   god-classes. Designed as collaborator sets in §4.1 for exactly this reason.
6. **Scope** — Phase 1 is large. If it must shrink, cut S8 and S9's Search Console to
   1.1. Do not cut S1, S2, S5 or the §8 scorecard: those are the product.
7. **Delivery payload leaking unpublished content** — the decorator runs on every entry
   payload, including preview-token requests. Explicit test required (S1 + S10).
8. **`public/robots.txt` restoration** (D12) — a plugin that renames a file in `public/`
   must restore it on disable and must not fight a deploy process that recreates it.
   Detect and warn rather than silently re-renaming on every boot.

---

## 11. Reuse map (verified paths)

| Need | Use | Path |
| --- | --- | --- |
| Delivery payload injection | `DecoratesDeliveryResponse` | `src/Magna/Contracts/`, wired `Plugins/PluginContractWirer.php:117`, called `Delivery/EntryTransformer.php:135` |
| Entry form panel | `ExtendsEntryForm` | `src/Magna/Contracts/ExtendsEntryForm.php`, wired `PluginContractWirer.php:107` |
| Site base URL | `UrlSettings::frontend_url` | `src/Magna/Settings/UrlSettings.php` |
| SSRF-safe fetch | `WebhookUrlGuard` (promote to `Magna\Http`) | `src/Magna/Webhooks/Support/WebhookUrlGuard.php` |
| Encrypted credentials | `#[Secret]` | `src/Magna/Settings/Attributes/Secret.php` |
| Publish events for IndexNow | `EntryPublished` / `EntryUpdated` / `EntryDeleted` / `EntryUnpublished` | `src/Magna/Content/Events/` |
| Scheduling idiom | `callAfterResolving(Schedule::class, …)` | `src/Magna/Audit/AuditServiceProvider.php:33` |
| CDN + cache purge | `SurrogateKeyCollector`, `EdgeCacheDispatcher` | `src/Magna/Delivery/` |
| ETag / response cache | `ETagService`, `ResponseCacheService` | `src/Magna/Delivery/` |
| Preview tokens (force noindex) | `PreviewTokenService` | `src/Magna/Delivery/PreviewTokenService.php` |
| Media, dimensions, alt | `Magna\Media\Media` (`width`, `height`, `alt`), `MediaUrlResolver` | `src/Magna/Media/` |
| i18n / hreflang source | `Entry.locale`, `Entry.translation_group` | `src/Magna/Content/Entry.php:21` |
| Revisions | `magna_revisions` | `database/migrations/2026_07_03_200000_create_magna_revisions_table.php` |
| Soft-dependency notice | `Magna\Notices\DashboardNotice` | `src/Magna/Notices/` |
| Delivery endpoints | `/api/v1/content/{type}` and `/{id}` | `src/Magna/Delivery/routes/api.php` |
| Plugin dependency handling | `Manifest.requires`, `DependencyResolver` | `magna-plugin-sdk/src/Plugins/` |
| URL → entry | `PageRouteResolver::resolve()` | `plugins-dev/magna/pages/src/Routing/PageRouteResolver.php:27` |
| Locale URL prefixing | `LocalePrefix::urlFor()` | `plugins-dev/magna/pages/src/Routing/LocalePrefix.php:44` |
| Mounted content types | `CollectionMounts` | `plugins-dev/magna/pages/src/Collections/CollectionMounts.php` |
| Route precedence guarantee | `Route::fallback(PageController::class)` | `plugins-dev/magna/pages/routes/web.php` |
| Redirects | `RedirectManager`, `PageRedirect`, `pages_redirects` | `plugins-dev/magna/pages/src/Routing/` |
| Page HTML cache + purge | `PageCache`, `PurgePageCache` | `plugins-dev/magna/pages/src/Cache/` |
| Theme layout + audit | `ThemeViewResolver::layoutView()`, `ThemeAuditor::auditView()` | `plugins-dev/magna/pages/src/Themes/` |
| A/B testing (2.6) | `Magna\Pages\Experiments` | `plugins-dev/magna/pages/src/Experiments/` |
| Docs subjects | `DocPage`, `docs_page_translations`, `route('docs.web.show')` | `plugins-dev/magna/docs/` |

**Do not build:** a second redirect engine, a second URL resolver, a second HTTP guard,
a second cache-purge path, a second experiments framework, an RSS feed, or a second
audit-log domain.
