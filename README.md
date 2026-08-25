# Magna SEO

One SEO layer for every surface a Magna site exposes — server-rendered HTML, the
delivery JSON API, and XML sitemaps — driven from a single per-subject meta store
through a single resolver, so the same content never emits conflicting or
duplicate metadata.

The plugin is **capability-detected**: it hard-depends on no other plugin, and no
plugin is required to depend on it. Content plugins describe their content to SEO
by registering a source; everything else — meta, structured data, sitemaps, scans
— flows from that.

## How it fits together

```
Content plugin ──registers──► SeoSourceRegistry
      │                              │
      ▼                              ▼
 SeoSubjectSource ──produces──► SeoSubject (value object)
                                     │
                                     ▼
                               MetaResolver ──► HeadPayload ──┬─► HeadHtmlRenderer  (rendered <head>)
      per-entity overrides ────────┘             │           ├─► DeliverySeoDecorator (delivery `seo` JSON)
      (magna_seo_meta)                            │           └─► SchemaGraphBuilder  (JSON-LD @graph)
                                                  ▼
                                        SitemapGenerator, SiteScanner, ContentAnalyser
```

One `SeoSubject` in, identical meta out on every surface.

## Integrating a content source

Implementing and registering a [`SeoSubjectSource`](src/Contracts/SeoSubjectSource.php)
is the **entire** integration surface. With one class and zero edits to this
plugin, a content type gains meta, Open Graph, structured data, sitemap entries,
hreflang and scan coverage.

```php
use Magna\Seo\Contracts\SeoSubjectSource;
use Magna\Seo\Registry\SeoSourceRegistry;

final class ArticleSubjectSource implements SeoSubjectSource
{
    public function handle(): string { return 'articles'; }
    public function label(): string { return 'Articles'; }

    public function resolve(string $id): ?SeoSubject { /* model -> SeoSubject */ }
    public function chunk(callable $callback, int $size = 500): void { /* stream subjects */ }
    public function modelClass(): ?string { return Article::class; }
}
```

Register it from your own plugin's `boot()`, guarded so you never hard-depend on
SEO being installed:

```php
if (class_exists(SeoSourceRegistry::class)) {
    $this->app->afterResolving(
        SeoSourceRegistry::class,
        fn (SeoSourceRegistry $registry) => $registry->has('articles')
            ?: $registry->register(new ArticleSubjectSource),
    );
}
```

Rendered surfaces call [`SeoHeadRenderer::render($subject, $override)`](src/Head/SeoHeadRenderer.php)
and drop the returned fragment into their `<head>`. The docs plugin is a worked
example (`plugins-dev/magna-cms/docs/src/Seo/DocsSubjectSource.php`).

## What it produces

- **Meta** — title (template engine with `%%title%%` / `%%sitename%%` / `%%sep%%`
  / `%%excerpt%%` / … tokens), description, canonical, robots, Open Graph and
  Twitter cards, with a clear **override → template → default** precedence.
- **Structured data** — a schema.org `@graph` (WebSite, Organization/Person,
  WebPage, Article, BreadcrumbList, ImageObject) cross-linked by `@id`.
- **Social images** — resolves an og:image with a fallback chain (per-entity
  override → the subject's own image → a site-default), carrying width/height/alt.
- **Sitemaps + robots** — `/sitemap.xml` index and `/sitemap-{source}.xml`
  children with `lastmod`, hreflang and image entries; an environment-aware
  `/robots.txt` (staging is disallowed by default).
- **hreflang** — emitted on the rendered head, the delivery payload and the
  sitemap, from the subject's alternates.
- **AI platforms** — per-purpose crawler control in `robots.txt` (training,
  AI search, live user fetches, decided separately), plus `/llms.txt` and an
  optional `/llms-full.txt` built from the same content set as the sitemaps.
  See [AI platforms](docs/ai-platforms.md) for which of those actually affects
  indexing — only one of them does.
- **Redirects and 404s** — exact, query-specific and regex rules with 301/302/
  307/308/410, chains collapsed and loops broken, CSV import/export (including
  Yoast and Rank Math exports), and a bounded 404 log with one-click "redirect
  this".
- **Site scan** — a no-HTTP scan covering missing and duplicate titles and
  descriptions, thin content, hreflang reciprocity, orphan pages, canonical
  conflicts, missing image alt text, redirect chains and loops, sitemap URLs that
  redirect, structured-data validity, and a static `robots.txt` shadowing the
  generated one. Runs on demand, on the queue, or on a schedule.
- **Content analysis** — a deterministic 0–100 score against a focus keyword:
  keyword placement (title, description, slug, first paragraph, headings),
  density, content/title/description length, heading structure, internal and
  outbound links, alt-text coverage, paragraph and sentence length, passive voice,
  transition words and Flesch reading ease — each with an actionable message.
- **Editor panel** — per-page overrides on every content type's form, a SERP
  preview that truncates by pixel width the way Google does, and Search Console
  performance for that exact URL.
- **Search engines** — IndexNow submission (automatic on publish when enabled,
  batched rather than one request per save), Google Search Console reporting,
  Bing Webmaster submission, and verification meta tags for Google, Bing,
  Pinterest and Yandex.
- **Scorecard** — the ten "SEO-friendly by construction" invariants, runnable in
  CI (`seo:scorecard` exits non-zero on any failure).
- **Dashboard** — site health with its trend, Search Console clicks and
  impressions, an on-page pass rate per check, a "start here" card naming the
  single most common problem and its remedy, and the queries ranking 11–20 that
  are closest to page one.
- **Content overview** — every indexable page across every source with its SEO
  and readability scores, filterable ("no meta description", "needs work",
  "noindex"), with title and description editable in place.
- **Notifications** — new errors since the last scan, never the running total;
  a publish-time warning that advises and never blocks.
- **Editorial depth** — per-content-type defaults, cornerstone content, internal
  link suggestions built from the site's own link graph, prominent-word insight,
  and a first-run setup checklist.
- **Page speed** — page-weight checks measured from markup with no network call,
  plus optional Core Web Vitals field data from the Chrome UX Report.

## Delivery payload

Every entry in the delivery API gains a `seo` object (added with zero extra
queries per entry):

```json
{
  "seo": {
    "title": "…",
    "meta": { "description": "…", "robots": "index, follow", "twitter:card": "…" },
    "properties": { "og:title": "…", "og:type": "article" },
    "links": { "canonical": "https://…" },
    "alternates": [ { "hreflang": "en", "href": "https://…" } ],
    "jsonld": [ { "@context": "https://schema.org", "@graph": [ … ] } ],
    "head_html": "<title>…</title>…"
  }
}
```

A headless frontend can drive its own `<Head>` primitives from the structured
fields, or inject `head_html` directly.

## Commands

```bash
php artisan seo:scan                 # run the static site scan
php artisan seo:scan --strict        # non-zero exit if any issue is found (CI gate)
php artisan seo:scan --queue         # run it on the queue instead of inline
php artisan seo:scorecard            # the ten by-construction invariants (CI gate)
php artisan seo:analyse docs getting-started --keyword="focus keyword"
php artisan seo:robots               # move a static public/robots.txt aside (or --restore)
php artisan seo:indexnow             # submit every indexable URL to IndexNow
php artisan seo:bing                 # submit to Bing Webmaster Tools
php artisan seo:redirects export redirects.csv
php artisan seo:redirects import redirects.csv
php artisan seo:import export.xml --type=post          # dry run
php artisan seo:import export.xml --type=post --apply  # write the overrides
```

## Configuration

`config/seo.php` holds what is a property of the *install*: the per-content-type
field mapping used to derive meta from a delivery payload (`entry.title_fields`,
`excerpt_fields`, `body_fields`, `image_fields`), the **entry URL patterns**, the
meta description length, sitemap cache TTL and page size, the scan's thin-content
threshold and schedule, the redirect hop ceiling, and the 404 log's sample rate
and row cap.

Entry URL patterns deserve a note. Core owns no entry-to-URL map — the frontend
that renders an entry does — so you declare it:

```php
'url_patterns' => [
    'post' => '/blog/{slug}',
    'news' => '/{year}/{month}/{slug}',
    '*'    => '/{type}/{slug}',
],
```

A content type with no pattern has no public URL, which SEO reads as "not
publicly renderable": no canonical, no sitemap entry, `noindex`. Removing `*`
makes the mapping strictly opt-in.

Site-wide *editorial* defaults — site name, title separator, templates,
knowledge-graph identity, default social image, verification tokens, and the
Search Console and Bing credentials — live in the `SeoSettings` group and are
edited in the admin. Credentials are encrypted at rest.

## Documentation

- [The admin screens](docs/admin.md)
- [AI platforms: llms.txt and crawler control](docs/ai-platforms.md)
- [Integrating a content plugin](docs/integration.md)
- [Template tokens](docs/tokens.md)
- [Structured data](docs/schema.md)
- [Headless usage (Next / Nuxt / Astro)](docs/headless.md)

## Security posture

Every input is treated as untrusted. `<head>` and sitemap output is escaped in
its correct context; JSON-LD is encoded so a `</script>` in any value cannot
break out. Canonical, `og:url` and redirect targets reject dangerous schemes and
fall back to a safe URL. Entry URL tokens are encoded before substitution, so a
hostile slug cannot escape its path segment. The morph keys on `magna_seo_meta`
are not mass-assignable. Outbound integrations post only to fixed, constant hosts,
and the one site-supplied value reaches Google URL-encoded inside Google's own
path — there is no user-controlled destination. Credentials are stored with
`#[Secret]` (encrypted at rest) and never appear in a request body. The 404 log is
bounded by a sample rate and a row cap, because anyone can request unlimited
distinct URLs. A content source that throws never aborts a sitemap or scan — it is
logged and skipped.

These are assertions, not intentions: see `tests/Feature/SecurityTest.php`.

## Known limitations

- **Single site.** Settings, sitemaps and the redirect table are per-install.
  A multi-site setup needs one install per site.
- **Entry URLs are configured, not discovered.** Core has no route map for
  entries, so `url_patterns` must be kept in step with the frontend that serves
  them. Getting it wrong produces canonicals that 404, which the scan will flag
  but cannot fix.
- **English-only readability.** Reading ease, passive voice and transition words
  are English heuristics. They report, and score, only what English prose looks
  like; other locales get the structural checks but not these.
- **Search Console needs an offline refresh token.** There is no in-app OAuth
  flow; you generate the token once and paste it in.
- **The importer matches by slug.** A WordPress post is paired with a Magna entry
  by slug, which is a guess — run it as a dry run first, which is the default.

## Development

Run from the repository root.

```bash
vendor/bin/pint plugins-dev/magna-cms/seo
vendor/bin/phpstan analyse -c plugins-dev/magna-cms/seo/phpstan.neon --memory-limit=1G
vendor/bin/pest --testsuite=Plugins -d memory_limit=1G
```

The suite needs more than PHP's default 128M; `php artisan test` shells out and
drops the flag, so run Pest directly.

Plugin migrations apply via `php artisan migrate --path=plugins-dev/magna-cms/seo/database/migrations`.

## Status

Feature-complete against both the original plan and the dashboard/editor plan
([docs/DASHBOARD-PLAN.md](docs/DASHBOARD-PLAN.md)). Meta, structured data, social images,
sitemaps, robots, hreflang, redirects and 404s, the static scan, content
analysis, the editor panel, the search-engine integrations, the importers and the
ten-invariant scorecard are all implemented and tested.

Two areas are deliberately out of scope for 1.0: AI-assisted suggestions, and an
HTTP crawler (everything here is computed from the database, so the scan and the
scorecard run in CI with no network).
