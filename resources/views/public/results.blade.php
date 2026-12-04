{{-- The search and its results (R3, show В1): the form, then each hit as «title · documentation · excerpt». Drawn with the
     SIMAI Framework's own classes, no style of its own; the snippet is the presenter's: plain text, escaped, the query in
     <mark>. Stands alone in search.blade.php or in the site's template ($shell) where a documentation's article stands. --}}
<div id="search-results" class="flex flex-col gap-2" tabindex="-1">
    <h1 class="m-0">{{ __('larena-search::public.heading') }}</h1>
    <form method="get" action="{{ route('larena.search.public') }}" role="search" class="flex flex-wrap items-cross-end gap-1">
        <label class="flex flex-col gap-1/3" for="search-query"><span>{{ __('larena-search::public.query') }}</span>
            <input id="search-query" name="q" type="search" value="{{ $term }}" maxlength="200" required></label>
        <label class="flex flex-col gap-1/3" for="search-locale"><span>{{ __('larena-search::public.locale') }}</span>
            <select id="search-locale" name="locale">@foreach($locales as $choice)<option value="{{ $choice }}" @selected($locale === $choice)>{{ strtoupper($choice) }}</option>@endforeach</select></label>
        @if(($areas ?? []) !== [])
        <label class="flex flex-col gap-1/3" for="search-area"><span>{{ __('larena-search::public.area') }}</span>
            <select id="search-area" name="area"><option value="">{{ __('larena-search::public.all_areas') }}</option>@foreach(($areas ?? []) as $choice)<option value="{{ $choice['area'] }}" @selected(($area ?? null) === $choice['area'])>{{ $choice['title'] }}</option>@endforeach</select></label>
        @elseif(($area ?? null) !== null)
        <input type="hidden" name="area" value="{{ $area }}">
        @endif
        <button type="submit" class="sf-button">{{ __('larena-search::public.submit') }}</button>
    </form>

    <section class="flex flex-col gap-2" aria-live="polite">
        @if($state === 'empty')<p class="m-0">{{ __('larena-search::public.empty') }}</p>@endif
        @if($state === 'no_results')<p class="m-0">{{ __('larena-search::public.no_results') }}</p>@endif
        @if($state === 'error')<p class="m-0" role="alert">{{ __('larena-search::public.error') }}</p>@endif
        @if($state === 'success')
            <h2 class="m-0">{{ __('larena-search::public.results') }}</h2>
            <ol class="list-none m-0 p-0 flex flex-col gap-2">@foreach($hits as $hit)
                <li><article class="flex flex-col gap-1/3">
                    <h3 class="m-0"><a href="{{ $hit['locator'] }}">{{ $hit['title'] }}</a></h3>
                    @if(($hit['area'] ?? null) !== null)<p class="m-0 text-small color-on-surface-variant"><span class="sr-only">{{ __('larena-search::public.in_area') }} </span>{{ $hit['area'] }}</p>@endif
                    @if((string) $hit['snippet'] !== '')<p class="m-0">{!! $hit['snippet'] !!}</p>@endif
                </article></li>
            @endforeach</ol>
            @if($page > 1 || $result?->hasNext)
            <nav class="flex flex-wrap justify-between gap-1" aria-label="{{ __('larena-search::public.pagination') }}">
                @if($page > 1)<a rel="prev" href="{{ route('larena.search.public', array_filter(['q' => $term, 'locale' => $locale, 'area' => $area ?? null, 'page' => $page - 1], static fn ($value): bool => $value !== null)) }}">← {{ __('larena-search::public.previous') }}</a>@else<span></span>@endif
                @if($result?->hasNext)<a rel="next" href="{{ route('larena.search.public', array_filter(['q' => $term, 'locale' => $locale, 'area' => $area ?? null, 'page' => $page + 1, 'after' => $result->nextCursor], static fn ($value): bool => $value !== null)) }}">{{ __('larena-search::public.next') }} →</a>@endif
            </nav>
            @endif
        @endif
    </section>
</div>
