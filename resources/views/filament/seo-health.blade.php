<x-filament-panels::page>
    @php
        // Block form throughout this file, never the inline directive: an inline
        // opener placed before a later block makes Blade pair it with that
        // block's closing tag and swallow everything between as raw PHP.
        $data = $this->summaryData();
    @endphp

    @if ($data['scan'] === null)
        <div class="rounded-xl border border-dashed p-8 text-center text-sm text-gray-500 dark:border-gray-700">
            No scan has run yet. Use <strong>Run scan</strong> above to check the site.
        </div>
    @else
        <div class="flex flex-wrap items-center gap-4 text-sm text-gray-600 dark:text-gray-300">
            <span>Last scan {{ $data['scan']->created_at?->diffForHumans() }}</span>
            <span>·</span>
            <span>{{ $data['scan']->url_count }} URLs</span>
            <span>·</span>
            <span>{{ $data['scan']->issue_count }} issues</span>
        </div>

        <div class="mt-4 flex flex-wrap gap-3">
            @foreach ($data['bySeverity'] as $severity => $count)
                <span @class([
                    'inline-flex items-center gap-2 rounded-lg px-3 py-1 text-sm font-medium',
                    'bg-danger-50 text-danger-700 dark:bg-danger-400/10 dark:text-danger-400' => $severity === 'error',
                    'bg-warning-50 text-warning-700 dark:bg-warning-400/10 dark:text-warning-400' => $severity === 'warning',
                    'bg-gray-100 text-gray-700 dark:bg-white/5 dark:text-gray-300' => $severity === 'notice',
                ])>
                    {{ ucfirst($severity) }}: {{ $count }}
                </span>
            @endforeach
        </div>

        @if ($data['issues']->isNotEmpty())
            <div class="mt-6 overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-white/5">
                        <tr>
                            <th class="px-4 py-2">Source</th>
                            <th class="px-4 py-2">Check</th>
                            <th class="px-4 py-2">Severity</th>
                            <th class="px-4 py-2">Detail</th>
                            <th class="px-4 py-2">Fix</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($data['issues'] as $issue)
                            <tr>
                                <td class="px-4 py-2">{{ $issue->source }}</td>
                                <td class="px-4 py-2 font-mono text-xs">{{ $issue->check }}</td>
                                <td class="px-4 py-2">{{ $issue->severity->value }}</td>
                                <td class="px-4 py-2 text-gray-600 dark:text-gray-300">
                                    {{ $issue->message }}
                                    @if ($issue->url)
                                        <div class="text-xs text-gray-400">{{ $issue->url }}</div>
                                    @endif

                                    @php
                                        $fix = \Magna\Seo\Support\FixInstructions::for($issue->check);
                                    @endphp

                                    @if ($fix)
                                        <details class="mt-1">
                                            <summary class="cursor-pointer text-xs font-medium text-primary-600 dark:text-primary-400">
                                                How to fix this
                                            </summary>
                                            <p class="mt-1 max-w-prose text-xs text-gray-500 dark:text-gray-400">{{ $fix }}</p>
                                        </details>
                                    @endif
                                </td>
                                <td class="px-4 py-2 whitespace-nowrap">
                                    @php
                                        $fix = $this->fixLink($issue);
                                    @endphp

                                    @if ($fix)
                                        <a href="{{ $fix['url'] }}"
                                           @if ($fix['external']) target="_blank" rel="noopener noreferrer" @endif
                                           class="text-primary-600 hover:underline dark:text-primary-400">
                                            {{ $fix['label'] }}
                                        </a>
                                    @else
                                        <span class="text-xs text-gray-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="mt-6 rounded-xl border border-dashed p-6 text-center text-sm text-success-600 dark:border-gray-700">
                No issues found. The site is clean.
            </div>
        @endif
    @endif

    @php
        $coverage = $this->keywordCoverage();
    @endphp

    @if ($coverage['total'] > 0)
        <div class="mt-8">
            <h3 class="text-base font-semibold text-gray-950 dark:text-white">Keyword coverage</h3>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ $coverage['covered'] }} of {{ $coverage['total'] }} indexable pages have a focus keyword.
                A page with none is a page nobody decided the purpose of.
            </p>

            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                    <h4 class="text-sm font-medium text-gray-950 dark:text-white">
                        No focus keyword ({{ count($coverage['uncovered']) }})
                    </h4>

                    @if ($coverage['uncovered'] === [])
                        <p class="mt-2 text-xs text-success-600">Every page has one.</p>
                    @else
                        <ul class="mt-2 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                            @foreach (array_slice($coverage['uncovered'], 0, 10) as $page)
                                <li class="truncate">{{ $page['title'] }} <span class="text-gray-400">— {{ $page['url'] }}</span></li>
                            @endforeach
                        </ul>

                        @if (count($coverage['uncovered']) > 10)
                            <p class="mt-2 text-xs text-gray-400">and {{ count($coverage['uncovered']) - 10 }} more.</p>
                        @endif
                    @endif
                </div>

                <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                    <h4 class="text-sm font-medium text-gray-950 dark:text-white">
                        Competing for the same keyword ({{ count($coverage['cannibalised']) }})
                    </h4>

                    @if ($coverage['cannibalised'] === [])
                        <p class="mt-2 text-xs text-success-600">No two pages target the same keyword.</p>
                    @else
                        <ul class="mt-2 space-y-2 text-xs text-gray-600 dark:text-gray-300">
                            @foreach (array_slice($coverage['cannibalised'], 0, 5, true) as $keyword => $pages)
                                <li>
                                    <span class="font-medium text-gray-950 dark:text-white">“{{ $keyword }}”</span>
                                    — {{ count($pages) }} pages
                                    <div class="text-gray-400">
                                        {{ implode(', ', array_map(fn ($page) => $page['title'], $pages)) }}
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            Pick one page to own each keyword and point the others at it, or give them keywords of their own.
                        </p>
                    @endif
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
