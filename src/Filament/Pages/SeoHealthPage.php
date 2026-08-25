<?php

declare(strict_types=1);

namespace Magna\Seo\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Magna\Seo\Filament\Resources\SeoRedirectResource;
use Magna\Seo\Models\SeoScan;
use Magna\Seo\Models\SeoScanIssue;
use Magna\Seo\Scan\KeywordCoverage;
use Magna\Seo\Scan\ScanSummary;
use Magna\Seo\Scan\SiteScanner;
use Throwable;
use UnitEnum;

/**
 * SEO Health dashboard: the latest site-scan result, issue counts by severity and
 * by check, and the findings — with a button to run a fresh scan.
 */
class SeoHealthPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'SEO';

    protected static ?string $navigationLabel = 'Health';

    protected static ?string $title = 'SEO Health';

    protected static ?string $slug = 'seo-health';

    protected string $view = 'seo::filament.seo-health';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.scans.run') ?? false;
    }

    /**
     * Data for the view: the latest scan and its rollups, or a null scan when none
     * has run yet.
     *
     * @return array{scan: SeoScan|null, bySeverity: array<string, int>, byCheck: array<string, int>, issues: Collection<int, SeoScanIssue>}
     */
    public function summaryData(): array
    {
        $summary = app(ScanSummary::class);
        $scan = $summary->latest();

        if ($scan === null) {
            return ['scan' => null, 'bySeverity' => [], 'byCheck' => [], 'issues' => collect()];
        }

        return [
            'scan' => $scan,
            'bySeverity' => $summary->countsBySeverity($scan),
            'byCheck' => $summary->countsByCheck($scan),
            'issues' => $summary->recentIssues($scan, 50),
        ];
    }

    /**
     * Where to go to fix one finding.
     *
     * Checks that own an admin screen (redirects, robots) link straight to it.
     * Everything else links to the affected page itself: SEO has no map from a
     * content subject back to the admin form that edits it — that would have to
     * come from the source plugin — so opening the page is the honest, always
     * correct destination rather than a guessed admin URL that may 404.
     *
     * @return array{url: string, label: string, external: bool}|null
     */
    public function fixLink(SeoScanIssue $issue): ?array
    {
        if (str_starts_with($issue->check, 'redirect-') || $issue->check === 'sitemap-redirect') {
            try {
                return ['url' => SeoRedirectResource::getUrl('index'), 'label' => 'Redirects', 'external' => false];
            } catch (Throwable) {
                // The resource is not registered in this panel; fall through to
                // the page link rather than failing the whole dashboard.
            }
        }

        if ($issue->check === 'robots-sitemap-conflict') {
            return ['url' => url('robots.txt'), 'label' => 'robots.txt', 'external' => true];
        }

        $url = $issue->url;

        if (! is_string($url) || $url === '' || ! str_starts_with($url, 'http')) {
            return null;
        }

        return ['url' => $url, 'label' => 'Open page', 'external' => true];
    }

    /**
     * Site-wide keyword coverage: pages nobody decided a purpose for, and pages
     * competing with each other for the same one.
     *
     * @return array{total: int, covered: int, uncovered: list<array{source: string, title: string, url: string}>, cannibalised: array<string, list<array{source: string, title: string, url: string}>>}
     */
    public function keywordCoverage(): array
    {
        return app(KeywordCoverage::class)->report();
    }

    public function runScan(): void
    {
        $scan = app(SiteScanner::class)->scan();

        Notification::make()
            ->title("Scan complete — {$scan->url_count} URLs, {$scan->issue_count} issues.")
            ->success()
            ->send();
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('run_scan')
                ->label('Run scan')
                ->icon('heroicon-o-arrow-path')
                ->action(fn () => $this->runScan()),
        ];
    }
}
