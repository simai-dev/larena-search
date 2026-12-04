<?php

declare(strict_types=1);

namespace Larena\Search\Http;

use Illuminate\Support\HtmlString;
use Larena\Search\Contracts\SearchHit;

final class PublicSearchPresenter
{
    /** The longest excerpt of a page a hit shows, in characters. */
    public const EXCERPT = 280;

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

    /**
     * The documentations named as their readers see them: each by the title of its own root page in the index (the
     * reader's locale and scopes, asked by the caller), else by the name it came with. Nothing is added: only the
     * documentations already offered to the reader are renamed.
     *
     * @param list<array{area: string, title: string}> $areas
     * @param array<string, string> $titles locator => title of the page there
     * @return list<array{area: string, title: string}>
     */
    public static function named(array $areas, array $titles): array
    {
        return array_map(static function (array $area) use ($titles): array {
            $title = $titles[rtrim($area['area'], '/')] ?? $titles[$area['area']] ?? null;

            return is_string($title) && trim($title) !== '' ? ['area' => $area['area'], 'title' => trim($title)] : $area;
        }, $areas);
    }

    /**
     * The addresses of the documentations' root pages, as the index may keep them: with and without the closing slash.
     *
     * @param list<array{area: string, title: string}> $areas
     * @return list<string>
     */
    public static function rootsOf(array $areas): array
    {
        $roots = [];
        foreach ($areas as $area) {
            $trimmed = rtrim($area['area'], '/');
            array_push($roots, ...array_filter([$trimmed, $trimmed . '/'], static fn (string $root): bool => $root !== ''));
        }

        return array_values(array_unique($roots));
    }

    /**
     * The text of an indexed snippet as a reader reads it: the page's markup gone (a block's end leaves a space, an
     * inline tag nothing; what a script or a style holds goes with it), its character references read, its spaces
     * collapsed. Done before the snippet is cut and escaped, so no tag is ever shown as text nor cut in two.
     */
    public static function plain(string $snippet): string
    {
        $text = mb_scrub($snippet, 'UTF-8');
        $text = preg_replace('#<(script|style|template|noscript|svg)\b[^>]*>.*?</\1\s*>#isu', ' ', $text) ?? '';
        $text = preg_replace('#<!--.*?-->#su', ' ', $text) ?? '';
        $text = preg_replace('#</?(?:p|div|br|hr|li|ul|ol|dl|dt|dd|h[1-6]|table|thead|tbody|tfoot|tr|td|th|caption|section|article|header|footer|aside|nav|main|blockquote|pre|figure|figcaption|details|summary)\b[^>]*>#iu', ' ', $text) ?? '';
        $text = preg_replace('#</?[a-z][^>]*>#iu', '', $text) ?? '';
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\s\x{00A0}\x{200B}]+/u', ' ', $text) ?? '';

        return trim($text);
    }

    /**
     * A part of the text no longer than the limit, at a word's edge: from the start, or around the first match when it
     * lies further on, so the reader sees why the page was found. A cut is shown with «…».
     */
    public static function excerpt(string $text, string $term, int $limit = self::EXCERPT): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        $at = $term === '' ? false : mb_stripos($text, $term);
        $start = 0;
        if ($at !== false && $at + mb_strlen($term) > $limit - 20) {
            $start = max(0, $at - intdiv($limit, 4));
            $space = mb_strpos($text, ' ', $start);
            $start = $space !== false && $space < $at ? $space + 1 : $start;
        }
        $part = mb_substr($text, $start, $limit);
        if ($start + $limit < mb_strlen($text)) {
            $space = mb_strrpos($part, ' ');
            $part = ($space !== false && $space > intdiv($limit, 2) ? mb_substr($part, 0, $space) : $part) . '…';
        }

        return ($start > 0 ? '…' : '') . $part;
    }

    private function highlight(string $text, string $term): string
    {
        $term = trim($term);
        $text = self::excerpt(self::plain($text), $term);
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
