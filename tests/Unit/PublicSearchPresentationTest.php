<?php

declare(strict_types=1);

use Larena\Search\Contracts\SearchHit;
use Larena\Search\Http\PublicSearchAssets;
use Larena\Search\Http\PublicSearchPresenter;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function public_search_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$presented = (new PublicSearchPresenter())->hit(new SearchHit(
    'docara.published_pages', 'private-internal-ref', 99,
    '<img src=x onerror=alert(1)> Needle', '/docs/safe',
    '<script>alert(1)</script> needle text', 'en', 'public',
    ['internal_id' => 42],
), 'needle');
$html = (string) $presented['snippet'];
public_search_assert(!str_contains($html, '<script') && !str_contains($html, 'script&gt;') && !str_contains($html, 'alert(1)'), 'A script in a snippet goes with its content, neither run nor shown.');
public_search_assert(str_contains($html, '<mark>needle</mark>'), 'Matched text must be highlighted after escaping.');
$publicShape = json_decode(json_encode($presented, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
public_search_assert(is_array($publicShape) && array_keys($publicShape) === ['title', 'locator', 'snippet', 'provider', 'area'], 'Presenter must not expose internal identifiers or payload.');

// R3: a snippet is the page's text, never its markup: tags gone before the cut and the escape, references read, spaces
// collapsed; the query stays marked and what was escaped text stays escaped.
$snippet = static fn (string $text, string $term = 'needle'): string => (string) (new PublicSearchPresenter())->hit(new SearchHit('storage.site_pages', 'r', 1, 'T', '/t', $text, 'ru', 'public', []), $term)['snippet'];
public_search_assert($snippet('<p>Первая статья.</p><p>Слово-метка: zakrytoeslovo42.</p>', 'zz') === 'Первая статья. Слово-метка: zakrytoeslovo42.', 'Paragraph tags never show in a snippet; a block\'s end leaves a space.');
public_search_assert($snippet('<p>A <b>needle</b>, <a href="/x">here</a>.</p>') === 'A <mark>needle</mark>, here.', 'An inline tag leaves nothing and the match is still marked.');
public_search_assert($snippet('<p>Tom &amp; Jerry&nbsp;&laquo;needle&raquo; &lt;b&gt;</p>') === 'Tom &amp; Jerry «<mark>needle</mark>» &lt;b&gt;', 'Character references are read, then escaped again.');
public_search_assert($snippet("<style>.x{}</style><!-- note --><ul>\n<li>one</li>\n<li>two</li></ul>", 'zz') === 'one two', 'Styles and comments go; spaces collapse.');
public_search_assert($snippet('<img src=x onerror=alert(1)><p>needle</p>') === '<mark>needle</mark>', 'An element\'s attributes never reach the reader.');
$long = $snippet('<p>' . str_repeat('filler words here ', 60) . 'the needle is far</p>');
public_search_assert(str_starts_with($long, '…') && str_contains($long, '<mark>needle</mark>') && mb_strlen(strip_tags($long)) <= PublicSearchPresenter::EXCERPT + 2, 'A long text shows the part around the match, cut at words with «…».');
$short = PublicSearchPresenter::excerpt(str_repeat('word ', 100), 'absent');
public_search_assert(str_ends_with($short, '…') && !str_starts_with($short, '…') && mb_strlen($short) <= PublicSearchPresenter::EXCERPT + 1, 'Without a match the text is cut from its start.');
public_search_assert(PublicSearchPresenter::plain('') === '' && str_starts_with(PublicSearchPresenter::plain("<p>caf\xC3</p>"), 'caf'), 'Broken text never fails the page.');

// R3: a documentation is named as its reader reads it (its root page's title), never by a system key.
$named = PublicSearchPresenter::named([['area' => '/closed/', 'title' => 'closed-docs'], ['area' => '/open/', 'title' => 'Open docs']], ['/closed' => 'Закрытая док']);
public_search_assert($named === [['area' => '/closed/', 'title' => 'Закрытая док'], ['area' => '/open/', 'title' => 'Open docs']], 'A documentation takes its root page\'s title, else keeps its name.');
public_search_assert(PublicSearchPresenter::rootsOf([['area' => '/closed/', 'title' => 'x'], ['area' => '/', 'title' => 'y']]) === ['/closed', '/closed/', '/'], 'A root page is looked for with and without the closing slash.');

$areas = [['area' => '/framework/', 'title' => 'Framework'], ['area' => '/framework/inside/', 'title' => 'Inside'], ['area' => '/partners/', 'title' => 'Partners']];
public_search_assert(PublicSearchPresenter::areaOf('/framework/start', $areas) === 'Framework', 'A hit is labelled with its documentation.');
public_search_assert(PublicSearchPresenter::areaOf('/framework/inside/a', $areas) === 'Inside', 'The deepest documentation wins.');
public_search_assert(PublicSearchPresenter::areaOf('/framework', $areas) === 'Framework', 'A documentation\'s own root is in it.');
public_search_assert(PublicSearchPresenter::areaOf('/frameworks/x', $areas) === null && PublicSearchPresenter::areaOf('/x', []) === null, 'A hit outside every documentation has no label.');
public_search_assert(str_contains($view = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/views/public/results.blade.php'), 'name="area"'), 'The page keeps its documentation filter.');

$assets = (new PublicSearchAssets())->all();
public_search_assert(count($assets) >= 4, 'Public Search must activate the pinned Simai Framework runtime pair.');
public_search_assert(in_array('simai.framework.core.css', array_column($assets, 'key'), true), 'Simai Framework core CSS must be activated.');
public_search_assert(in_array('simai.framework.core.js', array_column($assets, 'key'), true), 'Simai Framework core JavaScript must be activated.');

$view = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/views/public/search.blade.php');
$results = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/views/public/results.blade.php');
public_search_assert(str_contains($results, "{!! \$hit['snippet'] !!}") && str_contains($results, "{{ \$hit['title'] }}") && substr_count($view . $results, '{!!') === 1, 'Only the escaped presenter snippet may cross the raw HTML boundary.');
public_search_assert(str_contains($results, "{{ \$hit['area'] }}") && !str_contains($results, "\$hit['provider']"), 'A hit shows its documentation, never a provider or a key.');
public_search_assert(preg_match('/\\bstyle=|<style\\b/i', $view . $results) === 0 && str_contains($results, 'list-none'), 'The page adds no style of its own: Framework classes only.');
public_search_assert(str_contains($view, "@include(\$shell['view']") && str_contains($view, "'main' => \$main"), 'The results stand in the site\'s template when the application gives one.');
public_search_assert(!str_contains($view . $results, "source_ref") && !str_contains($view . $results, "payload"), 'Public view must not reference private index fields.');
public_search_assert(str_contains($view, 'content="noindex,follow"'), 'Internal search result pages must not be indexed by crawlers.');

echo "PublicSearchPresentationTest passed.\n";
