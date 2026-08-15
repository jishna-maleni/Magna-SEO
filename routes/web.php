<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Magna\Seo\Http\Controllers\RobotsController;
use Magna\Seo\Http\Controllers\SitemapController;

// SEO owns these public URLs explicitly so they win over any renderer plugin's
// catch-all and work on a headless or docs-only install.
Route::get('/robots.txt', RobotsController::class)->name('seo.robots');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('seo.sitemap.index');

Route::get('/sitemap-{source}.xml', [SitemapController::class, 'child'])
    ->where('source', '[a-z0-9-]+')
    ->name('seo.sitemap.child');
