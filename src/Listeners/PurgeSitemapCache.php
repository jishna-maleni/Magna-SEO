<?php

declare(strict_types=1);

namespace Magna\Seo\Listeners;

use Magna\Seo\Sitemap\SitemapGenerator;

/**
 * Drops the cached sitemaps whenever content changes, so a newly published page
 * is discoverable immediately instead of after the cache TTL expires.
 *
 * Purging is a handful of cache deletes, cheap enough to do inline on a content
 * save; the expensive rebuild happens lazily on the next crawler request rather
 * than in the editor's response.
 */
final class PurgeSitemapCache
{
    public function __construct(private readonly SitemapGenerator $sitemaps) {}

    public function handle(object $event): void
    {
        $this->sitemaps->purge();
    }
}
