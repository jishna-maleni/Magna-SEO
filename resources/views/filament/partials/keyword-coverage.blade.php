{{--
    Keyword coverage: pages nobody set a purpose for, and pages competing with
    each other for the same one. Shared by the dashboard and the Health page.
    Expects $coverage from KeywordCoverage::report().
--}}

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
