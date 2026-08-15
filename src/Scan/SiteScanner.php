<?php

declare(strict_types=1);

namespace Magna\Seo\Scan;

use Illuminate\Support\Facades\DB;
use Magna\Seo\Contracts\ScanCheck;
use Magna\Seo\Models\SeoScan;
use Magna\Seo\Models\SeoScanIssue;
use Magna\Seo\Registry\SeoSourceRegistry;

/**
 * Runs the static (no-HTTP) site scan: it streams every source's indexable
 * subjects into memory once, runs each registered check over the whole set
 * (checks may be per-subject or cross-subject), and persists the run and its
 * issues. Reads nothing over the network; every finding comes from the database.
 */
final class SiteScanner
{
    /**
     * @param  list<ScanCheck>  $checks
     */
    public function __construct(
        private readonly SeoSourceRegistry $registry,
        private readonly array $checks,
    ) {}

    public function scan(): SeoScan
    {
        $subjects = $this->collect();

        $issues = [];
        foreach ($this->checks as $check) {
            foreach ($check->run($subjects) as $issue) {
                $issues[] = $issue;
            }
        }

        return DB::transaction(function () use ($subjects, $issues): SeoScan {
            $scan = SeoScan::create([
                'url_count' => count($subjects),
                'issue_count' => count($issues),
            ]);

            if ($issues !== []) {
                SeoScanIssue::insert($this->rows($scan->id, $issues));
            }

            return $scan;
        });
    }

    /**
     * @param  list<ScanIssue>  $issues
     * @return list<array<string, mixed>>
     */
    private function rows(int $scanId, array $issues): array
    {
        $now = now();

        return array_map(fn (ScanIssue $issue): array => [
            'seo_scan_id' => $scanId,
            'source' => $issue->source,
            'subject_key' => $issue->subjectKey,
            'url' => $issue->url,
            'check' => $issue->check,
            'severity' => $issue->severity->value,
            'message' => $issue->message,
            'created_at' => $now,
            'updated_at' => $now,
        ], $issues);
    }

    /**
     * @return list<ScannedSubject>
     */
    private function collect(): array
    {
        $subjects = [];
        foreach ($this->registry->all() as $handle => $source) {
            $source->chunk(function (array $batch) use (&$subjects, $handle): void {
                foreach ($batch as $subject) {
                    if ($subject->indexable) {
                        $subjects[] = new ScannedSubject($handle, $subject);
                    }
                }
            });
        }

        return $subjects;
    }
}
