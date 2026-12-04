<?php

declare(strict_types=1);

namespace Larena\Search\Http\Controllers;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Throwable;
use Larena\Search\Contracts\PublicSearchAccess;
use Larena\Search\Contracts\PublicSearchAreas;
use Larena\Search\Contracts\PublicSearchScope;
use Larena\Search\Contracts\PublicSearchShell;
use Larena\Search\Contracts\SearchCursor;
use Larena\Search\Contracts\SearchQuery;
use Larena\Search\Exceptions\SearchPersistenceFailed;
use Larena\Search\Http\PublicSearchPresenter;
use Larena\Search\Http\PublicSearchAssets;
use Larena\Search\Persistence\DatabaseSearchIndex;

final readonly class PublicSearchController
{
    public function __construct(
        private DatabaseSearchIndex $index,
        private PublicSearchPresenter $presenter,
        private PublicSearchAssets $assets,
        private Factory $views,
        private Config $config,
        private Translator $translator,
        private ?PublicSearchScope $scopes = null,
        private ?PublicSearchAccess $access = null,
        private ?PublicSearchAreas $areas = null,
        private ?PublicSearchShell $shell = null,
    ) {
    }

    public function __invoke(Request $request): mixed
    {
        $locales = array_values(array_filter((array) $this->config->get('larena-search.public.locales', ['ru', 'en']), 'is_string'));
        $defaultLocale = (string) $this->config->get('larena-search.public.default_locale', 'ru');
        $minimumTermLength = max(1, min(20, (int) $this->config->get('larena-search.public.minimum_term_length', 2)));
        $request->merge(['q' => trim((string) $request->input('q', ''))]);
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'min:' . $minimumTermLength, 'max:200'],
            'locale' => ['nullable', 'string', 'in:' . implode(',', $locales)],
            'page' => ['nullable', 'integer', 'min:1', 'max:' . (int) $this->config->get('larena-search.public.maximum_page', 500)],
            // The next page's position (SearchCursor): the page starts after it instead of at an offset.
            'after' => ['nullable', 'string', 'max:' . SearchCursor::MAX_ENCODED_LENGTH, 'regex:/^[A-Za-z0-9_-]+$/'],
            // The documentation to search in, by its address subtree: its own search window, or the landing's filter.
            'area' => ['nullable', 'string', 'max:512', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (!is_string($value) || !SearchQuery::isArea($value)) {
                    $fail('search_query_area_invalid');
                }
            }],
            'format' => ['nullable', 'string', 'in:html,json'],
        ]);
        $area = isset($validated['area']) && $validated['area'] !== '' ? (string) $validated['area'] : null;
        $areas = $this->areas?->areas($request) ?? [];
        $term = trim((string) ($validated['q'] ?? ''));
        $locale = (string) ($validated['locale'] ?? $defaultLocale);
        $this->translator->setLocale($locale);
        $page = (int) ($validated['page'] ?? 1);
        $perPage = max(1, min(50, (int) $this->config->get('larena-search.public.per_page', 20)));
        $state = $term === '' ? 'empty' : 'success';
        $result = null;
        $hits = [];

        $scopes = $this->access?->scopes($request) ?? [$this->scopes?->accessScope($request) ?? 'public'];
        $scopes = array_slice(array_values(array_unique(array_filter($scopes, static fn (string $scope): bool => $scope !== ''))), 0, SearchQuery::MAX_ACCESS_SCOPES);
        // Each documentation by its own root page's title as the reader reads it (R3: never a system key); only the
        // documentations already offered to the reader, read under the reader's scopes.
        if ($areas !== [] && $scopes !== []) {
            try {
                $areas = PublicSearchPresenter::named($areas, $this->index->titlesAt(PublicSearchPresenter::rootsOf($areas), $locale, $scopes));
            } catch (SearchPersistenceFailed) {
            }
        }

        if ($term !== '') {
            try {
                if ($scopes !== []) {
                    $result = $this->index->queryPage($this->query($scopes, $term, $locale, $perPage, $page, $validated['after'] ?? null, $area));
                    $found = $this->access?->admit($request, $result->hits) ?? $result->hits;
                    $hits = array_map(fn ($hit): array => $this->presenter->hit($hit, $term, $areas), $found);
                }
                if ($hits === []) {
                    $state = 'no_results';
                }
            } catch (SearchPersistenceFailed) {
                $state = 'error';
            }
        }

        // What a reader finds depends on who they are: no shared cache may keep it.
        $headers = ['Cache-Control' => 'private, no-store'];
        if (($validated['format'] ?? null) === 'json' || $request->wantsJson()) {
            return new JsonResponse([
                'state' => $state,
                'term' => $term,
                'locale' => $locale,
                'area' => $area,
                'page' => $page,
                'next' => $result?->hasNext === true ? $result->nextCursor : null,
                'hits' => array_map(static fn (array $hit): array => [...$hit, 'snippet' => (string) $hit['snippet']], $hits),
            ], $state === 'error' ? 503 : 200, $headers);
        }

        // The results in the site's template, where a documentation's article stands, when the application gives one.
        try {
            $shell = $this->shell?->around($request, $locale);
        } catch (Throwable) {
            $shell = null;
        }
        $assets = $this->assets->all();
        $main = new HtmlString($this->views->make('larena-search::public.results', compact('term', 'locale', 'locales', 'page', 'result', 'hits', 'state', 'area', 'areas'))->render());
        $response = $this->views->make('larena-search::public.search', compact('term', 'locale', 'locales', 'page', 'result', 'hits', 'state', 'assets', 'area', 'areas', 'main', 'shell'));

        return new Response($response->render(), $state === 'error' ? 503 : 200, $headers);
    }

    /** The query of a page; a cursor that does not decode is ignored and the page read by its number. */
    /** @param list<string> $scopes */
    private function query(array $scopes, string $term, string $locale, int $perPage, int $page, mixed $after, ?string $area): SearchQuery
    {
        $query = static fn (?string $cursor): SearchQuery => new SearchQuery(
            term: $term,
            locale: $locale,
            accessScopes: $scopes,
            limit: $perPage,
            offset: ($page - 1) * $perPage,
            after: $cursor,
            area: $area,
        );
        if (is_string($after) && $after !== '' && $page > 1) {
            try {
                return $query($after);
            } catch (InvalidArgumentException) {
            }
        }

        return $query(null);
    }
}
