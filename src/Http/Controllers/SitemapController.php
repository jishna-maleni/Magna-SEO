<?php

declare(strict_types=1);

namespace Magna\Seo\Http\Controllers;

use Illuminate\Http\Response;
use Magna\Seo\Sitemap\SitemapGenerator;

/**
 * Serves the sitemap index and per-source child sitemaps. SEO registers these as
 * explicit routes so they resolve regardless of any renderer plugin's catch-all,
 * and work on a docs-only or headless install.
 */
final class SitemapController
{
    public function index(SitemapGenerator $generator): Response
    {
        return $this->xml($generator->index());
    }

    public function child(string $source, SitemapGenerator $generator): Response
    {
        $xml = $generator->child($source);

        abort_if($xml === null, 404);

        return $this->xml($xml);
    }

    private function xml(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
