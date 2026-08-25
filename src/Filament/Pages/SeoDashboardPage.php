<?php

declare(strict_types=1);

namespace Magna\Seo\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Magna\Seo\Dashboard\DashboardSummary;
use Magna\Seo\Jobs\RunSiteScanJob;
use UnitEnum;

/**
 * The SEO overview: how the site is doing, what is wrong with it, and what to do
 * next — in that order, because that is the order the questions are asked in.
 *
 * Every number here is either already stored or already cached. The page makes
 * no live third-party call, so it renders at the same speed whether or not
 * Search Console is reachable.
 */
class SeoDashboardPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|UnitEnum|null $navigationGroup = 'SEO';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = 0;

    protected static ?string $title = 'SEO Dashboard';

    protected static ?string $slug = 'seo-dashboard';

    protected string $view = 'seo::filament.seo-dashboard';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.scans.run') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $summary = app(DashboardSummary::class);
        $search = $summary->search();

        return [
            'health' => $summary->health(),
            'issues' => $summary->issues(),
            'checklist' => $summary->checklist(),
            'search' => $search,
            'striking' => $summary->strikingDistance($search['queries']),
            'notFound' => $summary->notFoundCount(),
        ];
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('scan')
                ->label('Run scan')
                ->icon('heroicon-o-arrow-path')
                ->action(function (): void {
                    // Queued: a large site's scan should not hold an admin
                    // request open, and the result lands as a notification.
                    RunSiteScanJob::dispatch();

                    Notification::make()
                        ->title('Scan queued')
                        ->body('You will be notified if it finds anything new.')
                        ->success()
                        ->send();
                }),
        ];
    }
}
