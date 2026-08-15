<?php

declare(strict_types=1);

namespace Magna\Seo\Sitemap;

use Illuminate\Support\Facades\Cache;
use Magna\Seo\Registry\SeoSourceRegistry;
use Magna\Seo\Subjects\SeoSubject;

/**
 * Builds the sitemap index and per-source child sitemaps from the registered
 * content sources. Every source streams its subjects through chunk(), so a large
 * site never loads all its content at once; only indexable subjects with a real
 * URL are emitted. Output is cached, since crawlers hit these endpoints often and
 * the content changes far less often than it is requested.
 */
final class SitemapGenerator
{
    private const URLSET_NS = 'xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" '
        .'xmlns:xhtml="http://www.w3.org/1999/xhtml" '
        .'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"';

    public function __construct(private readonly SeoSourceRegistry $registry) {}

    /**
     * The sitemap index, listing one child sitemap per registered source.
     */
    public function index(): string
    {
        return Cache::remember('seo:sitemap:index', $this->ttl(), function (): string {
            $body = '';
            foreach ($this->registry->all() as $handle => $source) {
                $loc = $this->escape(url('sitemap-'.$handle.'.xml'));
                $body .= "  <sitemap>\n    <loc>{$loc}</loc>\n  </sitemap>\n";
            }

            return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
                .$body
                .'</sitemapindex>'."\n";
        });
    }

    /**
     * The child sitemap for one source, or null when the source is unknown.
     */
    public function child(string $handle): ?string
    {
        $source = $this->registry->get($handle);
        if ($source === null) {
            return null;
        }

        return Cache::remember('seo:sitemap:child:'.$handle, $this->ttl(), function () use ($source): string {
            $body = '';
            $source->chunk(function (array $subjects) use (&$body): void {
                foreach ($subjects as $subject) {
                    if ($subject->indexable && $subject->url !== '') {
                        $body .= $this->renderUrl($subject);
                    }
                }
            });

            return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<urlset '.self::URLSET_NS.'>'."\n"
                .$body
                .'</urlset>'."\n";
        });
    }

    private function renderUrl(SeoSubject $subject): string
    {
        $out = "  <url>\n";
        $out .= '    <loc>'.$this->escape($subject->url)."</loc>\n";
        $out .= '    <lastmod>'.$this->escape($subject->updatedAt->format('c'))."</lastmod>\n";

        foreach ($subject->alternates as $hreflang => $href) {
            $out .= '    <xhtml:link rel="alternate" hreflang="'.$this->escape($hreflang)
                .'" href="'.$this->escape($href).'"/>'."\n";
        }

        foreach ($subject->images as $image) {
            $out .= "    <image:image>\n      <image:loc>".$this->escape($image->url)
                ."</image:loc>\n    </image:image>\n";
        }

        return $out."  </url>\n";
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function ttl(): int
    {
        $ttl = config('seo.sitemap.cache_ttl');

        return is_int($ttl) ? $ttl : 3600;
    }
}
