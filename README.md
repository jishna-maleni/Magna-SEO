# Magna SEO

One SEO layer for every surface a Magna site exposes — rendered pages, rendered
docs, and the delivery JSON API — driven from a single per-subject meta store
through a single resolver, so the same content never emits conflicting or
duplicate metadata.

> **Status:** early development (`0.1.0`). This repository currently contains
> **S0 — Foundations**: the content-source seam, the meta store, and settings.
> Meta rendering, structured data, sitemaps, redirects and the editor experience
> land in later stages (see `docs/PLAN.md`).

## Design in one paragraph

Content plugins describe their indexable content to SEO by implementing
[`SeoSubjectSource`](src/Contracts/SeoSubjectSource.php) and registering it into
the [`SeoSourceRegistry`](src/Registry/SeoSourceRegistry.php) from their own
`boot()`. Each source turns its models into immutable
[`SeoSubject`](src/Subjects/SeoSubject.php) value objects. The SEO pipeline reads
only subjects, never model types, so **a new content type becomes SEO-aware with
one class and zero edits to this plugin**. Per-subject overrides live in
[`magna_seo_meta`](database/migrations/2026_08_14_000000_create_magna_seo_meta_table.php),
read and written exclusively through
[`SeoMetaRepository`](src/Support/SeoMetaRepository.php).

## Capability-detected, never a hard dependency

SEO requires no other plugin, and no plugin is required to know about SEO.
Sources self-register behind a `class_exists()` guard; where no HTML renderer is
installed, meta is still served through the delivery API and sitemaps. On-site
head rendering (canonical tags in themed page layouts, the `@magnaHead` seam,
redirect UI) integrates with a rendering plugin when one is present.

## Development

Run all commands from the repository root.

Static analysis (Larastan, level 8):

```bash
vendor/bin/phpstan.bat analyse -c plugins-dev/magna-cms/seo/phpstan.neon --memory-limit=1G
```

Code style:

```bash
vendor/bin/pint.bat plugins-dev/magna-cms/seo
```

Tests:

```bash
php artisan test --testsuite=Plugins
```

## Security posture

Every input is treated as untrusted. The morph keys on `magna_seo_meta` are not
mass-assignable, so caller input can never re-point a meta row at another entity.
Later stages add context-correct output escaping (HTML attributes, `<title>`,
JSON-LD), SSRF-guarded outbound HTTP through core's shared guard, and
authorization on every admin and API action.
