<?php

declare(strict_types=1);

namespace Larena\Search\Http;

use Illuminate\Support\HtmlString;
use Larena\Search\Contracts\SearchHit;

final class PublicSearchPresenter
{
    /**
     * @param list<array{area: string, title: string}> $areas the documentations the hit may be from
     * @return array{title:string,locator:string,snippet:HtmlString,provider:string,area:?string}
     */
    public function hit(SearchHit $hit, string $term, array $areas = []): array
    {
        return [
            'title' => $hit->title,
            'locator' => $hit->locator,
            'snippet' => new HtmlString($this->highlight($hit->snippet, $term)),
            'provider' => match ($hit->providerId) {
                'docara.published_pages' => 'Docara',
                'content.published_items' => 'Content',
                default => 'Larena',
            },
            'area' => self::areaOf($hit->locator, $areas),
        ];
    }

    /**
     * The documentation a locator is in: the title of the longest area it starts with, or null.
     *
     * @param list<array{area: string, title: string}> $areas
     */
    public static function areaOf(string $locator, array $areas): ?string
    {
        $best = null;
        $length = 0;
        foreach ($areas as $area) {
            $prefix = $area['area'];
            if ($prefix !== '' && strlen($prefix) > $length && (str_starts_with($locator, $prefix) || $locator === rtrim($prefix, '/'))) {
                $best = $area['title'];
                $length = strlen($prefix);
            }
        }

        return $best === '' ? null : $best;
    }

    private function highlight(string $text, string $term): string
    {
        $text = mb_substr(trim($text), 0, 600);
        $term = trim($term);
        if ($text === '' || $term === '') {
            return e($text);
        }

        $parts = preg_split('/(' . preg_quote($term, '/') . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return e($text);
        }

        return implode('', array_map(
            static fn (string $part, int $index): string => $index % 2 === 1 ? '<mark>' . e($part) . '</mark>' : e($part),
            $parts,
            array_keys($parts),
        ));
    }
}
