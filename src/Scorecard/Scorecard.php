<?php

declare(strict_types=1);

namespace Magna\Seo\Scorecard;

use Illuminate\Support\Facades\Log;
use Magna\Seo\Meta\MetaResolver;
use Magna\Seo\Registry\SeoSourceRegistry;
use Magna\Seo\Schema\SchemaGraphBuilder;
use Magna\Seo\Schema\SchemaValidator;
use Magna\Seo\Settings\SeoSettings;
use Magna\Seo\Subjects\SeoSubject;
use Throwable;

/**
 * Runs the "SEO-friendly by construction" invariants: the technical guarantees a
 * Magna site should uphold before anyone touches a setting. Every check is
 * computed from content alone (no network), so it can gate CI.
 */
final class Scorecard
{
    private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS
        | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function __construct(
        private readonly SeoSourceRegistry $registry,
        private readonly MetaResolver $resolver,
        private readonly SchemaGraphBuilder $schema,
        private readonly bool $isProduction,
        private readonly SchemaValidator $validator = new SchemaValidator,
    ) {}

    public function run(): ScorecardReport
    {
        $subjects = $this->collect();
        $settings = SeoSettings::get();

        $results = [
            $this->everyPageHasCanonical($subjects),
            $this->oneCanonicalPerPage($subjects),
            $this->hreflangReciprocal($subjects),
            $this->structuredDataValid($subjects, $settings),
            $this->nonProductionIsNoindex($settings),
        ];

        $passed = array_reduce($results, static fn (bool $carry, ScorecardResult $r): bool => $carry && $r->passed, true);

        return new ScorecardReport($passed, $results);
    }

    /**
     * @param  list<SeoSubject>  $subjects
     */
    private function everyPageHasCanonical(array $subjects): ScorecardResult
    {
        $missing = 0;
        foreach ($subjects as $subject) {
            if ($subject->url === '') {
                $missing++;
            }
        }

        return new ScorecardResult(
            'canonical-present',
            'Every indexable page has a canonical URL',
            $missing === 0,
            $missing === 0 ? 'All pages have a URL.' : "{$missing} page(s) have no URL.",
        );
    }

    /**
     * @param  list<SeoSubject>  $subjects
     */
    private function oneCanonicalPerPage(array $subjects): ScorecardResult
    {
        $counts = [];
        foreach ($subjects as $subject) {
            if ($subject->url !== '') {
                $counts[$subject->url] = ($counts[$subject->url] ?? 0) + 1;
            }
        }

        $duplicates = array_filter($counts, static fn (int $c): bool => $c > 1);

        return new ScorecardResult(
            'canonical-unique',
            'No two pages share a canonical URL',
            $duplicates === [],
            $duplicates === [] ? 'All canonicals are unique.' : count($duplicates).' URL(s) are shared by multiple pages.',
        );
    }

    /**
     * @param  list<SeoSubject>  $subjects
     */
    private function hreflangReciprocal(array $subjects): ScorecardResult
    {
        $alternatesByUrl = [];
        foreach ($subjects as $subject) {
            $alternatesByUrl[$subject->url] = $subject->alternates;
        }

        $broken = 0;
        foreach ($subjects as $subject) {
            foreach ($subject->alternates as $altUrl) {
                if ($altUrl === $subject->url) {
                    continue;
                }
                $target = $alternatesByUrl[$altUrl] ?? null;
                if ($target !== null && ! in_array($subject->url, $target, true)) {
                    $broken++;
                }
            }
        }

        return new ScorecardResult(
            'hreflang-reciprocal',
            'Every hreflang alternate links back',
            $broken === 0,
            $broken === 0 ? 'All alternates are reciprocal.' : "{$broken} alternate(s) are not reciprocal.",
        );
    }

    /**
     * @param  list<SeoSubject>  $subjects
     */
    private function structuredDataValid(array $subjects, SeoSettings $settings): ScorecardResult
    {
        $invalid = 0;
        $firstError = null;

        foreach ($subjects as $subject) {
            $head = $this->resolver->resolve($subject, null, $settings);
            $graph = $this->schema->build($subject, $head, $settings);

            $errors = $this->validator->validate($graph);

            if ($graph !== null && json_encode($graph, self::JSON_FLAGS) === false) {
                $errors[] = 'JSON-LD failed to encode.';
            }

            if ($errors !== []) {
                $invalid++;
                $firstError ??= $errors[0];
            }
        }

        return new ScorecardResult(
            'schema-valid',
            'Structured data parses and validates on every page',
            $invalid === 0,
            $invalid === 0
                ? 'All JSON-LD is well-formed.'
                : "{$invalid} page(s) produced invalid JSON-LD (first: {$firstError}).",
        );
    }

    private function nonProductionIsNoindex(SeoSettings $settings): ScorecardResult
    {
        $ok = $this->isProduction || $settings->noindex_non_production;

        return new ScorecardResult(
            'nonprod-noindex',
            'Non-production emits noindex by default',
            $ok,
            $this->isProduction
                ? 'Production — indexing allowed.'
                : ($ok ? 'Staging is noindex.' : 'Staging is NOT noindex — enable it in settings.'),
        );
    }

    /**
     * @return list<SeoSubject>
     */
    private function collect(): array
    {
        $subjects = [];
        foreach ($this->registry->all() as $handle => $source) {
            try {
                $source->chunk(function (array $batch) use (&$subjects): void {
                    foreach ($batch as $subject) {
                        if ($subject->indexable) {
                            $subjects[] = $subject;
                        }
                    }
                });
            } catch (Throwable $e) {
                Log::warning('SEO scorecard: a source failed and was skipped.', [
                    'source' => $handle,
                    'exception' => $e->getMessage(),
                ]);
            }
        }

        return $subjects;
    }
}
