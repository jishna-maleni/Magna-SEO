<?php

declare(strict_types=1);

namespace Magna\Seo\Filament\Pages;

use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Magna\Seo\Jobs\RunSiteScanJob;
use Magna\Seo\Models\SeoScan;
use Magna\Seo\Registry\SeoSourceRegistry;
use Magna\Seo\Settings\SeoSettings;
use Magna\Seo\Support\PanelUrl;
use Magna\Settings\UrlSettings;
use UnitEnum;

/**
 * First-run setup.
 *
 * A plugin that needs configuring before it does anything useful, and never asks
 * for it, ends up unconfigured — which is how sites end up with a perfectly good
 * SEO plugin installed and no site name, no templates and no scan ever run.
 *
 * This is a checklist rather than a linear wizard: every step reports whether it
 * is already done, so someone arriving halfway through a migration sees what is
 * left instead of being walked through decisions they already made.
 */
class SeoSetupPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static string|UnitEnum|null $navigationGroup = 'SEO';

    protected static ?string $navigationLabel = 'Setup';

    protected static ?int $navigationSort = 9;

    protected static ?string $title = 'SEO Setup';

    protected static ?string $slug = 'seo-setup';

    protected string $view = 'seo::filament.seo-setup';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.settings.manage') ?? false;
    }

    /**
     * Hide the nav entry once setup is finished, so it stops competing with the
     * screens people use daily.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && ! SeoSettings::get()->setup_completed;
    }

    /**
     * @return list<array{id: string, title: string, done: bool, detail: string, url: string|null, action: string|null}>
     */
    public function steps(): array
    {
        $settings = SeoSettings::get();
        $urls = UrlSettings::get();
        $sources = app(SeoSourceRegistry::class)->all();

        return [
            [
                'id' => 'site-url',
                'title' => 'Set the site URL',
                'done' => trim((string) $urls->frontend_url) !== '',
                'detail' => 'Canonical URLs, sitemaps and structured data are all built from this. Nothing else works properly without it.',
                'url' => null,
                'action' => null,
            ],
            [
                'id' => 'identity',
                'title' => 'Name the site and who is behind it',
                'done' => $settings->site_name !== ''
                    && ($settings->organization_name !== '' || $settings->person_name !== ''),
                'detail' => 'Used in titles and in the Organization or Person node search engines use to identify the site.',
                'url' => PanelUrl::for(SeoSettingsPage::class),
                'action' => 'Open settings',
            ],
            [
                'id' => 'sources',
                'title' => 'Content is registered with SEO',
                'done' => $sources !== [],
                'detail' => $sources === []
                    ? 'No content plugin has registered a source yet, so there is nothing to optimise. Enable a content plugin first.'
                    : count($sources).' source(s) registered: '.implode(', ', array_keys($sources)).'.',
                'url' => null,
                'action' => null,
            ],
            [
                'id' => 'ai',
                'title' => 'Decide your AI crawler policy',
                'done' => $settings->setup_completed,
                'detail' => 'Training, AI search and live user fetches are three separate decisions. Blocking AI search removes you from assistant answers; blocking training does not.',
                'url' => PanelUrl::for(SeoSettingsPage::class),
                'action' => 'Choose',
            ],
            [
                'id' => 'robots',
                'title' => 'Let the generated robots.txt take effect',
                'done' => ! is_file(public_path('robots.txt')),
                'detail' => 'A static public/robots.txt is served before the application and overrides everything here. Run "php artisan seo:robots" to move it aside — it renames, never deletes.',
                'url' => null,
                'action' => null,
            ],
            [
                'id' => 'scan',
                'title' => 'Run the first scan',
                'done' => SeoScan::query()->exists(),
                'detail' => 'Checks every page for the problems that keep good content from ranking, and tells you what to fix first.',
                'url' => null,
                'action' => 'Run now',
            ],
        ];
    }

    public function runScan(): void
    {
        RunSiteScanJob::dispatch();

        Notification::make()
            ->title('Scan queued')
            ->body('Results appear on the SEO dashboard shortly.')
            ->success()
            ->send();
    }

    /**
     * Dismissing hides the checklist rather than pretending the work is done —
     * the remaining steps stay visible on the dashboard either way.
     */
    public function markComplete(): void
    {
        $settings = SeoSettings::get();
        $settings->setup_completed = true;
        $settings->save();

        Notification::make()->title('Setup marked complete.')->success()->send();
    }
}
