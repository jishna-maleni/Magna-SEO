<?php

declare(strict_types=1);

namespace Magna\Seo\Subjects;

/**
 * An image associated with a subject, carrying the dimensions Open Graph and
 * structured data need. Width/height are what let the renderer emit
 * og:image:width / og:image:height and keep CLS near zero — supply them from
 * the media record whenever they are known.
 */
final readonly class SeoImage
{
    public function __construct(
        public string $url,
        public ?string $id = null,
        public ?int $width = null,
        public ?int $height = null,
        public ?string $alt = null,
    ) {}
}
