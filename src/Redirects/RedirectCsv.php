<?php

declare(strict_types=1);

namespace Magna\Seo\Redirects;

use Magna\Seo\Models\SeoRedirect;

/**
 * CSV import and export for redirect rules — the format every other SEO tool
 * exports, and the only practical way to move thousands of rules off a legacy
 * site.
 *
 * Import is validating and non-destructive: a malformed row is reported and
 * skipped rather than aborting the batch, and an existing rule for the same
 * source is updated in place instead of duplicated.
 */
final class RedirectCsv
{
    private const HEADER = ['source', 'target', 'status', 'match_type', 'preserve_query', 'is_active', 'notes'];

    /**
     * @param  list<array<int, string>>  $rows  Parsed CSV rows, header included.
     * @return array{imported: int, updated: int, skipped: int, errors: list<string>}
     */
    public function import(array $rows): array
    {
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            if ($index === 0 && $this->looksLikeHeader($row)) {
                continue;
            }

            $line = $index + 1;
            $source = trim($row[0] ?? '');
            $target = trim($row[1] ?? '');
            $status = (int) ($row[2] ?? 301);
            $matchType = trim($row[3] ?? '') !== '' ? trim($row[3]) : MatchType::Exact->value;

            if ($source === '') {
                $errors[] = "Line {$line}: source is empty.";
                $skipped++;

                continue;
            }

            if (MatchType::tryFrom($matchType) === null) {
                $errors[] = "Line {$line}: unknown match type \"{$matchType}\".";
                $skipped++;

                continue;
            }

            if (! in_array($status, [301, 302, 307, 308, 410], true)) {
                $errors[] = "Line {$line}: status {$status} is not a redirect or gone status.";
                $skipped++;

                continue;
            }

            if ($status !== 410 && $target === '') {
                $errors[] = "Line {$line}: a {$status} needs a target.";
                $skipped++;

                continue;
            }

            $normalised = $matchType === MatchType::Exact->value
                ? RedirectStore::normaliseSource($source)
                : $source;

            $existing = SeoRedirect::query()
                ->where('match_type', $matchType)
                ->where('source_path', $normalised)
                ->first();

            $attributes = [
                'source_path' => $source,
                'match_type' => $matchType,
                'target' => $status === 410 ? null : $target,
                'status_code' => $status,
                'preserve_query' => $this->flag($row[4] ?? '1', true),
                'is_active' => $this->flag($row[5] ?? '1', true),
                'notes' => trim($row[6] ?? '') !== '' ? mb_substr(trim($row[6]), 0, 500) : null,
            ];

            if ($existing instanceof SeoRedirect) {
                $existing->fill($attributes)->save();
                $updated++;

                continue;
            }

            SeoRedirect::query()->create($attributes);
            $imported++;
        }

        return ['imported' => $imported, 'updated' => $updated, 'skipped' => $skipped, 'errors' => $errors];
    }

    /**
     * Every rule as CSV rows, header first.
     *
     * @return list<list<string>>
     */
    public function export(): array
    {
        $rows = [self::HEADER];

        SeoRedirect::query()->orderBy('id')->each(function (SeoRedirect $redirect) use (&$rows): void {
            $rows[] = [
                $redirect->source_path,
                (string) $redirect->target,
                (string) $redirect->status_code,
                $redirect->match_type,
                $redirect->preserve_query ? '1' : '0',
                $redirect->is_active ? '1' : '0',
                (string) $redirect->notes,
            ];
        });

        return $rows;
    }

    /**
     * A leading cell reading "source" marks a header row; anything else is data,
     * so a file exported elsewhere without headers still imports.
     *
     * @param  array<int, string>  $row
     */
    private function looksLikeHeader(array $row): bool
    {
        return strtolower(trim($row[0] ?? '')) === 'source';
    }

    private function flag(string $value, bool $default): bool
    {
        $value = strtolower(trim($value));

        return match ($value) {
            '1', 'true', 'yes', 'y' => true,
            '0', 'false', 'no', 'n' => false,
            default => $default,
        };
    }
}
