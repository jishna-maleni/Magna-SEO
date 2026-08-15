<?php

declare(strict_types=1);

namespace Magna\Seo\Commands;

use Illuminate\Console\Command;
use Magna\Seo\Analysis\AnalysisInput;
use Magna\Seo\Analysis\ContentAnalyser;
use Magna\Seo\Meta\MetaResolver;
use Magna\Seo\Registry\SeoSourceRegistry;
use Magna\Seo\Settings\SeoSettings;

/**
 * Runs the content analysis for a single subject and prints its score and the
 * per-check findings — a live surface for the analysis engine, useful from CI or
 * a shell before the editor panel exists.
 */
final class SeoAnalyseCommand extends Command
{
    protected $signature = 'seo:analyse {source : Source handle, e.g. docs} {id : Subject id/slug} {--keyword= : Focus keyword}';

    protected $description = 'Analyse a page for on-page SEO against a focus keyword.';

    public function handle(SeoSourceRegistry $registry, MetaResolver $resolver, ContentAnalyser $analyser): int
    {
        $subject = $registry->resolve((string) $this->argument('source'), (string) $this->argument('id'));

        if ($subject === null) {
            $this->error('Subject not found.');

            return self::FAILURE;
        }

        $head = $resolver->resolve($subject, null, SeoSettings::get());
        $description = $head->metaNames['description'] ?? '';

        $report = $analyser->analyse(
            AnalysisInput::forSubject($subject, $description, (string) $this->option('keyword')),
        );

        $this->info("SEO score: {$report->score}/100");
        foreach ($report->results as $result) {
            $this->line("  [{$result->status->value}] {$result->check}: {$result->message}");
        }

        return self::SUCCESS;
    }
}
