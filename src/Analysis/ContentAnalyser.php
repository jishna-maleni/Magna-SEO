<?php

declare(strict_types=1);

namespace Magna\Seo\Analysis;

use Magna\Seo\Contracts\AnalysisCheck;

/**
 * Runs the content-analysis checks over a page and rolls their verdicts into a
 * 0–100 score. Deterministic and stateless: the same input always yields the
 * same score and the same per-check explanations, so results are reproducible
 * and never a black box.
 */
final class ContentAnalyser
{
    /**
     * @param  list<AnalysisCheck>  $checks
     */
    public function __construct(private readonly array $checks) {}

    public function analyse(AnalysisInput $input): AnalysisReport
    {
        $results = [];
        foreach ($this->checks as $check) {
            $results[] = $check->analyse($input);
        }

        return new AnalysisReport($this->score($results), $results);
    }

    /**
     * @param  list<AnalysisResult>  $results
     */
    private function score(array $results): int
    {
        if ($results === []) {
            return 0;
        }

        $sum = 0.0;
        foreach ($results as $result) {
            $sum += $result->status->weight();
        }

        return (int) round($sum / count($results) * 100);
    }
}
