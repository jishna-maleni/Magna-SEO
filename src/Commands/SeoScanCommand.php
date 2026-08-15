<?php

declare(strict_types=1);

namespace Magna\Seo\Commands;

use Illuminate\Console\Command;
use Magna\Seo\Scan\SiteScanner;

/**
 * Runs the static site scan and reports a one-line summary. The full findings are
 * persisted for the SEO Health dashboard.
 */
final class SeoScanCommand extends Command
{
    protected $signature = 'seo:scan';

    protected $description = 'Run the static SEO site scan over all registered content sources.';

    public function handle(SiteScanner $scanner): int
    {
        $scan = $scanner->scan();

        $this->info("Scanned {$scan->url_count} URLs; found {$scan->issue_count} issues (scan #{$scan->id}).");

        return self::SUCCESS;
    }
}
