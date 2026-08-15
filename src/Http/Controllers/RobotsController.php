<?php

declare(strict_types=1);

namespace Magna\Seo\Http\Controllers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Response;

/**
 * Serves a dynamic, environment-aware robots.txt: everything is disallowed
 * outside production so staging never gets indexed, and in production crawling is
 * allowed with a pointer to the sitemap index.
 *
 * NOTE: a static public/robots.txt is served by the web server before PHP runs
 * and shadows this route. The `seo:robots` command backs that file out so this
 * endpoint can take effect.
 */
final class RobotsController
{
    public function __invoke(Application $app): Response
    {
        $lines = ['User-agent: *'];

        if ($app->isProduction()) {
            $lines[] = 'Allow: /';
            $lines[] = '';
            $lines[] = 'Sitemap: '.url('sitemap.xml');
        } else {
            $lines[] = 'Disallow: /';
        }

        return response(
            implode("\n", $lines)."\n",
            200,
            ['Content-Type' => 'text/plain; charset=UTF-8'],
        );
    }
}
