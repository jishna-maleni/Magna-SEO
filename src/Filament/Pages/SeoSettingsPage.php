<?php

declare(strict_types=1);

namespace Magna\Seo\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Magna\Seo\Settings\SeoSettings;
use UnitEnum;

/**
 * Admin screen for the site-wide SEO defaults held in {@see SeoSettings}. Per-page
 * overrides always win; these are the fallbacks.
 *
 * @property Schema $form Filament's default form, resolved via the HasForms magic accessor.
 */
class SeoSettingsPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static string|UnitEnum|null $navigationGroup = 'SEO';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'SEO Settings';

    protected static ?string $slug = 'seo-settings';

    protected string $view = 'seo::filament.seo-settings';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('seo.settings.manage') ?? false;
    }

    public function mount(): void
    {
        $settings = SeoSettings::get();

        $this->form->fill([
            'site_name' => $settings->site_name,
            'title_separator' => $settings->title_separator,
            'default_title_template' => $settings->default_title_template,
            'default_description_template' => $settings->default_description_template,
            'knowledge_graph_type' => $settings->knowledge_graph_type,
            'organization_name' => $settings->organization_name,
            'person_name' => $settings->person_name,
            'social_profiles' => $settings->social_profiles,
            'twitter_site' => $settings->twitter_site,
            'default_og_image' => $settings->default_og_image,
            'noindex_non_production' => $settings->noindex_non_production,
            'indexnow_key' => $settings->indexnow_key,
            'google_site_verification' => $settings->google_site_verification,
            'bing_site_verification' => $settings->bing_site_verification,
            'pinterest_site_verification' => $settings->pinterest_site_verification,
            'yandex_site_verification' => $settings->yandex_site_verification,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('General')
                    ->columns(2)
                    ->schema([
                        TextInput::make('site_name')
                            ->label('Site name')
                            ->helperText('Used by the %%sitename%% token. Falls back to the CMS site name.')
                            ->maxLength(120),
                        TextInput::make('title_separator')
                            ->label('Title separator')
                            ->helperText('Rendered for the %%sep%% token.')
                            ->maxLength(5),
                        TextInput::make('default_title_template')
                            ->label('Default title template')
                            ->helperText('Tokens: %%title%% %%sitename%% %%sep%% %%excerpt%%')
                            ->columnSpanFull()
                            ->maxLength(255),
                        TextInput::make('default_description_template')
                            ->label('Default description template')
                            ->helperText('%%excerpt%% falls back to the page body.')
                            ->columnSpanFull()
                            ->maxLength(255),
                    ]),

                Section::make('Site identity')
                    ->description('Drives the Organization / Person node in structured data.')
                    ->columns(2)
                    ->schema([
                        Select::make('knowledge_graph_type')
                            ->label('This site represents')
                            ->options(['organization' => 'An organization', 'person' => 'A person'])
                            ->default('organization')
                            ->selectablePlaceholder(false),
                        TextInput::make('twitter_site')
                            ->label('Twitter/X @handle')
                            ->helperText('With or without the leading @.')
                            ->maxLength(50),
                        TextInput::make('organization_name')
                            ->label('Organization name')
                            ->maxLength(150),
                        TextInput::make('person_name')
                            ->label('Person name')
                            ->maxLength(150),
                        TagsInput::make('social_profiles')
                            ->label('Social profile URLs')
                            ->helperText('Absolute URLs, emitted as schema sameAs.')
                            ->columnSpanFull(),
                        TextInput::make('default_og_image')
                            ->label('Default social image (media id)')
                            ->helperText('Media library id used when a page has no image of its own.')
                            ->columnSpanFull()
                            ->maxLength(64),
                    ]),

                Section::make('Indexing')
                    ->schema([
                        Toggle::make('noindex_non_production')
                            ->label('noindex on non-production environments')
                            ->helperText('Keeps staging out of search results.'),
                        TextInput::make('indexnow_key')
                            ->label('IndexNow key')
                            ->helperText('Served at /{key}.txt. Generated automatically on first submission if left blank.')
                            ->maxLength(128),
                    ]),

                Section::make('Search-engine verification')
                    ->description('Paste the verification token each service gives you. Emitted as a meta tag on every page.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('google_site_verification')->label('Google')->maxLength(255),
                        TextInput::make('bing_site_verification')->label('Bing')->maxLength(255),
                        TextInput::make('pinterest_site_verification')->label('Pinterest')->maxLength(255),
                        TextInput::make('yandex_site_verification')->label('Yandex')->maxLength(255),
                    ]),
            ]);
    }

    public function save(): void
    {
        /** @var array<string, mixed> $data */
        $data = $this->form->getState();

        $string = static fn (string $key): string => trim((string) ($data[$key] ?? ''));

        $settings = SeoSettings::get();
        $settings->site_name = $string('site_name');
        $settings->title_separator = $string('title_separator');
        $settings->default_title_template = $string('default_title_template');
        $settings->default_description_template = $string('default_description_template');
        $settings->knowledge_graph_type = $string('knowledge_graph_type') === 'person' ? 'person' : 'organization';
        $settings->organization_name = $string('organization_name');
        $settings->person_name = $string('person_name');
        $settings->social_profiles = array_values(array_filter(
            (array) ($data['social_profiles'] ?? []),
            static fn (mixed $v): bool => is_string($v) && trim($v) !== '',
        ));
        $settings->twitter_site = $string('twitter_site');
        $settings->default_og_image = $string('default_og_image');
        $settings->noindex_non_production = (bool) ($data['noindex_non_production'] ?? false);
        $settings->indexnow_key = $string('indexnow_key');
        $settings->google_site_verification = $string('google_site_verification');
        $settings->bing_site_verification = $string('bing_site_verification');
        $settings->pinterest_site_verification = $string('pinterest_site_verification');
        $settings->yandex_site_verification = $string('yandex_site_verification');
        $settings->save();

        Notification::make()->title('SEO settings saved.')->success()->send();
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')
                ->label('Save settings')
                ->icon('heroicon-o-check')
                ->action(fn () => $this->save()),
        ];
    }
}
