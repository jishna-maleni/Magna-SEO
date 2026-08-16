<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Entry field mapping
    |--------------------------------------------------------------------------
    |
    | Content entries have no fixed "title"/"excerpt"/"image" column — every
    | content type defines its own fields. When SEO derives meta from a delivery
    | payload it looks for the first present handle in each list below, so a site
    | with unconventional field names can retune the mapping without code.
    |
    */

    'entry' => [
        'title_fields' => ['title', 'name', 'heading'],
        'excerpt_fields' => ['excerpt', 'summary', 'description', 'dek', 'subtitle'],
        'body_fields' => ['body', 'content', 'text'],
        'image_fields' => ['og_image', 'featured_image', 'image', 'cover', 'thumbnail'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Meta description length
    |--------------------------------------------------------------------------
    |
    | Word-safe truncation length for a description auto-derived from body text
    | when no explicit description/excerpt exists.
    |
    */

    'description_length' => 155,

    /*
    |--------------------------------------------------------------------------
    | Sitemaps
    |--------------------------------------------------------------------------
    |
    | Rendered sitemap XML is cached for this many seconds. A short-to-medium
    | window keeps the endpoint cheap; content changes surface on expiry. (A
    | surrogate-key purge on publish is a later refinement.)
    |
    */

    'sitemap' => [
        'cache_ttl' => 3600,
    ],

    /*
    |--------------------------------------------------------------------------
    | Site scan
    |--------------------------------------------------------------------------
    |
    | The static scan flags pages whose body falls below this word count as thin.
    | Tune it for content that is legitimately terse (e.g. reference docs).
    |
    */

    'scan' => [
        'thin_content_words' => 100,
    ],

    /*
    |--------------------------------------------------------------------------
    | IndexNow
    |--------------------------------------------------------------------------
    |
    | The endpoint URLs are submitted to for instant indexing. A single, fixed,
    | trusted host — submissions only ever POST the site's own URLs to it.
    |
    */

    'indexnow' => [
        'endpoint' => 'https://api.indexnow.org/indexnow',
    ],

];
