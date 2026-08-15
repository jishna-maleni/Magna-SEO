<?php

declare(strict_types=1);

namespace Magna\Seo\Tests\Support;

use Magna\Seo\Contracts\SeoSubjectSource;
use Magna\Seo\Subjects\SeoSubject;
use RuntimeException;

/**
 * In-memory {@see SeoSubjectSource} for tests, so the SEO plugin's own tests
 * never require another content plugin to be installed.
 */
final class FakeSeoSubjectSource implements SeoSubjectSource
{
    /**
     * @param  array<string, SeoSubject>  $subjects  keyed by id
     */
    public function __construct(
        private readonly string $handle = 'fake',
        private array $subjects = [],
        private readonly bool $throwOnResolve = false,
        private readonly bool $throwOnChunk = false,
    ) {}

    public function handle(): string
    {
        return $this->handle;
    }

    public function label(): string
    {
        return 'Fake';
    }

    public function resolve(string $id): ?SeoSubject
    {
        if ($this->throwOnResolve) {
            throw new RuntimeException('resolve failed');
        }

        return $this->subjects[$id] ?? null;
    }

    public function chunk(callable $callback, int $size = 500): void
    {
        if ($this->throwOnChunk) {
            throw new RuntimeException('chunk failed');
        }

        foreach (array_chunk(array_values($this->subjects), max(1, $size)) as $batch) {
            $callback($batch);
        }
    }

    public function modelClass(): ?string
    {
        return null;
    }
}
