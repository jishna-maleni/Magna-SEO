<?php

declare(strict_types=1);

namespace Magna\Seo\Analysis;

use Magna\Seo\Subjects\SeoSubject;

/**
 * The plain text a content-analysis check works over: the focus keyword and the
 * resolved title / description / slug / body. Kept free of the SeoSubject model
 * so checks stay trivially unit-testable.
 */
final readonly class AnalysisInput
{
    public function __construct(
        public string $keyword,
        public string $title,
        public string $description,
        public string $slug,
        public string $plainText,
    ) {}

    /**
     * Build an input from a subject, its resolved SEO description and a focus
     * keyword. The slug is the last path segment of the subject URL.
     */
    public static function forSubject(SeoSubject $subject, string $description, string $keyword): self
    {
        $path = (string) parse_url($subject->url, PHP_URL_PATH);
        $slug = ($path !== '' && $path !== '/') ? basename($path) : '';

        return new self(
            keyword: trim($keyword),
            title: $subject->title,
            description: $description,
            slug: $slug,
            plainText: $subject->plainText,
        );
    }

    public function hasKeyword(): bool
    {
        return $this->keyword !== '';
    }

    public function wordCount(): int
    {
        return (int) preg_match_all('/\S+/u', $this->plainText);
    }
}
