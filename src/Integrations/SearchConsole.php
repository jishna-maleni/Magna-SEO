<?php

declare(strict_types=1);

namespace Magna\Seo\Integrations;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Magna\Seo\Settings\SeoSettings;
use Throwable;

/**
 * Google Search Console: how a URL is actually performing in search — clicks,
 * impressions, click-through rate and average position — surfaced next to the
 * page an editor is working on.
 *
 * Both hosts are fixed constants, and the only site-controlled value (the
 * property URL) is URL-encoded into Google's own path, so there is no
 * user-controlled destination and no SSRF surface.
 *
 * Credentials are stored encrypted (see SeoSettings). This uses an offline
 * refresh token rather than an interactive login: the CMS is not a browser, and
 * an editor should not have to re-authorise to see their own numbers.
 *
 * Every failure degrades to null. Search Console being unreachable must never
 * break an editor screen, so the caller shows "no data" and the reason is logged.
 */
final class SearchConsole
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const API_HOST = 'https://searchconsole.googleapis.com';

    private const TOKEN_CACHE_KEY = 'seo:gsc:access-token';

    public function __construct(private readonly int $metricsTtl = 21600) {}

    public function isConfigured(): bool
    {
        $settings = SeoSettings::get();

        return $settings->search_console_site !== ''
            && $settings->search_console_client_id !== ''
            && $settings->search_console_client_secret !== ''
            && $settings->search_console_refresh_token !== '';
    }

    /**
     * Performance for one URL over the trailing window, or null when the
     * integration is unconfigured or unavailable.
     *
     * @return array{clicks: int, impressions: int, ctr: float, position: float}|null
     */
    public function metricsFor(string $url, int $days = 28): ?array
    {
        if (! $this->isConfigured() || trim($url) === '') {
            return null;
        }

        $cacheKey = 'seo:gsc:url:'.hash('sha256', $url.'|'.$days);
        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            /** @var array{clicks: int, impressions: int, ctr: float, position: float} $cached */
            return $cached;
        }

        $token = $this->accessToken();

        if ($token === null) {
            return null;
        }

        $site = rawurlencode(SeoSettings::get()->search_console_site);

        try {
            $response = Http::withToken($token)
                ->timeout(15)
                ->acceptJson()
                ->post(self::API_HOST."/webmasters/v3/sites/{$site}/searchAnalytics/query", [
                    'startDate' => now()->subDays($days)->toDateString(),
                    'endDate' => now()->toDateString(),
                    'dimensions' => ['page'],
                    'dimensionFilterGroups' => [[
                        'filters' => [[
                            'dimension' => 'page',
                            'operator' => 'equals',
                            'expression' => $url,
                        ]],
                    ]],
                    'rowLimit' => 1,
                ]);
        } catch (Throwable $e) {
            Log::warning('Search Console query failed.', ['exception' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Search Console query rejected.', ['status' => $response->status()]);

            return null;
        }

        $row = $response->json('rows.0');

        $metrics = [
            'clicks' => (int) (is_array($row) ? ($row['clicks'] ?? 0) : 0),
            'impressions' => (int) (is_array($row) ? ($row['impressions'] ?? 0) : 0),
            'ctr' => (float) (is_array($row) ? ($row['ctr'] ?? 0) : 0),
            'position' => (float) (is_array($row) ? ($row['position'] ?? 0) : 0),
        ];

        // Cached even when the row is empty: a page with no impressions yet would
        // otherwise re-query on every editor load.
        Cache::put($cacheKey, $metrics, $this->metricsTtl);

        return $metrics;
    }

    /**
     * Exchange the stored refresh token for an access token, cached until shortly
     * before it expires. A revoked token surfaces here as a failure, and every
     * caller degrades rather than throwing.
     */
    public function accessToken(): ?string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $settings = SeoSettings::get();

        try {
            $response = Http::asForm()->timeout(15)->post(self::TOKEN_URL, [
                'client_id' => $settings->search_console_client_id,
                'client_secret' => $settings->search_console_client_secret,
                'refresh_token' => $settings->search_console_refresh_token,
                'grant_type' => 'refresh_token',
            ]);
        } catch (Throwable $e) {
            Log::warning('Search Console token refresh failed.', ['exception' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Search Console refused the refresh token.', ['status' => $response->status()]);

            return null;
        }

        $token = $response->json('access_token');
        $expires = (int) ($response->json('expires_in') ?? 3600);

        if (! is_string($token) || $token === '') {
            return null;
        }

        // Expire the cache a minute early so a token is never used at the moment
        // it lapses.
        Cache::put(self::TOKEN_CACHE_KEY, $token, max(60, $expires - 60));

        return $token;
    }

    /**
     * Forget the cached access token — used when credentials change or are
     * revoked, so the next call re-authorises instead of retrying a dead token.
     */
    public function forgetToken(): void
    {
        Cache::forget(self::TOKEN_CACHE_KEY);
    }
}
