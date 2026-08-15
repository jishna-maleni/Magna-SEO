<?php

declare(strict_types=1);

namespace Magna\Seo\Tests\Feature;

use Magna\Testing\PluginTestCase;

final class RobotsTest extends PluginTestCase
{
    protected string $plugin = 'magna/seo';

    public function test_non_production_disallows_everything(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
        $response->assertSee('Disallow: /', false);
        $response->assertDontSee('Sitemap:', false);
    }

    public function test_production_allows_and_points_at_the_sitemap(): void
    {
        $this->app['env'] = 'production';

        $response = $this->get('/robots.txt');

        $response->assertOk();
        $response->assertSee('Allow: /', false);
        $response->assertSee('Sitemap:', false);
        $response->assertSee('/sitemap.xml', false);
    }
}
