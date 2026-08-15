<?php

declare(strict_types=1);

namespace Magna\Seo\Analysis;

/**
 * The full analysis of a page: a 0–100 score plus the per-check results that
 * explain it.
 */
final readonly class AnalysisReport
{
    /**
     * @param  list<AnalysisResult>  $results
     */
    public function __construct(
        public int $score,
        public array $results,
    ) {}

    /**
     * @return array{score: int, results: list<array{check: string, status: string, message: string}>}
     */
    public function toArray(): array
    {
        return [
            'score' => $this->score,
            'results' => array_map(
                static fn (AnalysisResult $r): array => [
                    'check' => $r->check,
                    'status' => $r->status->value,
                    'message' => $r->message,
                ],
                $this->results,
            ),
        ];
    }
}
