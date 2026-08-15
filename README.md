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
- **Site scan** — a no-HTTP scan for missing/duplicate titles and descriptions,
  thin content and hreflang reciprocity.
- **Content analysis** — a deterministic 0–100 score against a focus keyword
  (keyword placement, density, content/title/description length, Flesch reading
  ease), each check with an actionable message.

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
php artisan seo:scan            # run the static site scan
php artisan seo:scan --strict   # non-zero exit if any issue is found (CI gate)
php artisan seo:analyse docs getting-started --keyword="focus keyword"
php artisan seo:robots          # move a static public/robots.txt aside (or --restore)
```

## Configuration

`config/seo.php` — the per-content-type field mapping used to derive meta from a
delivery payload (`entry.title_fields`, `excerpt_fields`, `body_fields`,
`image_fields`), the meta description length, the sitemap cache TTL, and the
scan's thin-content word threshold. Site-wide defaults (site name, title
separator, templates, knowledge-graph identity, default OG image) live in the
`SeoSettings` group.

## Security posture

Every input is treated as untrusted. `<head>` and sitemap output is escaped in
its correct context; JSON-LD is encoded so a `</script>` in any value cannot
break out. Canonical/og:url rejects a dangerous scheme and falls back to the safe
URL. The morph keys on `magna_seo_meta` are not mass-assignable. A content source
that throws never aborts a sitemap or scan — it is logged and skipped.

## Development

Run from the repository root.

```bash
vendor/bin/pint plugins-dev/magna-cms/seo
vendor/bin/phpstan analyse -c plugins-dev/magna-cms/seo/phpstan.neon --memory-limit=1G
php artisan test --testsuite=Plugins --filter='Magna\Seo'
```

Plugin migrations apply via `php artisan migrate --path=plugins-dev/magna-cms/seo/database/migrations`.

## Status

Headless core is complete and hardened: meta, structured data, social, sitemaps,
robots, hreflang, static scan and content analysis, all tested. Admin UI
(SEO Health dashboard, editor panels), search-engine integrations (IndexNow,
Search Console), on-site redirects and importers from other SEO plugins are
planned and depend on a rendering plugin, external credentials, or admin-panel
work.
