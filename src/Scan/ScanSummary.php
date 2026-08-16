<?php

declare(strict_types=1);

namespace Magna\Seo\Scan;

use Illuminate\Support\Collection;
use Magna\Seo\Models\SeoScan;
use Magna\Seo\Models\SeoScanIssue;

/**
 * Read-side rollups of scan results for the SEO Health dashboard. Kept separate
 * from the scanner so the presentation queries are testable on their own.
 */
final class ScanSummary
{
    public function latest(): ?SeoScan
    {
        return SeoScan::query()->latest('id')->first();
    }

    /**
     * Issue counts keyed by severity value (error/warning/notice).
     *
     * @return array<string, int>
     */
    public function countsBySeverity(SeoScan $scan): array
    {
        $counts = [];
        foreach ($scan->issues()->get(['severity']) as $issue) {
            $key = $issue->severity->value;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Issue counts keyed by check slug, most frequent first.
     *
     * @return array<string, int>
     */
    public function countsByCheck(SeoScan $scan): array
    {
        $counts = [];
        foreach ($scan->issues()->get(['check']) as $issue) {
            $counts[$issue->check] = ($counts[$issue->check] ?? 0) + 1;
        }

        arsort($counts);

        return $counts;
    }

    /**
     * @return Collection<int, SeoScanIssue>
     */
    public function recentIssues(SeoScan $scan, int $limit = 50): Collection
    {
        return $scan->issues()->orderByDesc('id')->limit($limit)->get();
    }
}
