<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\HtmlString;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\CompilerEngine;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use Larena\Search\Contracts\SearchHit;
use Larena\Search\Http\PublicSearchPresenter;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

/**
 * R3 (show В1): the search page drawn by Blade, alone and in the site's template. The page shows each hit as «title ·
 * documentation · excerpt» with no tag of the page's text, and stands in the template the application gives.
 */
function public_search_render_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

// The application's helpers, as Laravel's foundation gives them, over the test's translator and addresses.
if (!function_exists('__')) {
    /** @param array<string, mixed> $replace */
    function __(string $key, array $replace = [], ?string $locale = null): string
    {
        return Container::getInstance()->make('translator')->get($key, $replace, $locale);
    }
}
if (!function_exists('route')) {
    /** @param array<string, mixed> $parameters */
    function route(string $name, array $parameters = []): string
    {
        return Container::getInstance()->make('url')->route($name, $parameters);
    }
}

$work = sys_get_temp_dir() . '/larena-search-render-' . bin2hex(random_bytes(4));
mkdir($work . '/compiled', 0777, true);
mkdir($work . '/shell', 0777, true);
// A site template as Layout draws one: the areas around $main.
file_put_contents($work . '/shell/site.blade.php', '<header data-test-header>{{ $areas[\'header\'] ?? \'\' }}</header><main data-test-main>{{ $main }}</main>');

try {
    $container = new Container();
    Container::setInstance($container);
    $lang = ['ru' => require dirname(__DIR__, 2) . '/resources/lang/ru/public.php'];
    $container->instance('translator', new class ($lang) {
        /** @param array<string, array<string, string>> $lang */
        public function __construct(private array $lang) {}
        /** @param array<string, mixed> $replace */
        public function get(string $key, array $replace = [], ?string $locale = null): string
        {
            $line = $this->lang['ru'][substr($key, strlen('larena-search::public.'))] ?? $key;
            foreach ($replace as $name => $value) {
                $line = str_replace(':' . $name, (string) $value, $line);
            }

            return $line;
        }
    });
    $container->instance('url', new class {
        /** @param array<string, mixed> $parameters */
        public function route(string $name, array $parameters = []): string
        {
            return '/search' . ($parameters === [] ? '' : '?' . http_build_query($parameters));
        }
    });
    $files = new Filesystem();
    $resolver = new EngineResolver();
    $resolver->register('blade', static fn (): CompilerEngine => new CompilerEngine(new BladeCompiler($files, $work . '/compiled'), $files));
    $finder = new FileViewFinder($files, []);
    $finder->addNamespace('larena-search', dirname(__DIR__, 2) . '/resources/views');
    $finder->addNamespace('test-shell', $work . '/shell');
    $views = new Factory($resolver, $finder, new Dispatcher($container));
    $views->setContainer($container);
    $container->instance('view', $views);

    $areas = PublicSearchPresenter::named([['area' => '/closed-docs/', 'title' => 'closed-docs']], ['/closed-docs' => 'Закрытая док']);
    $hit = (new PublicSearchPresenter())->hit(new SearchHit(
        'storage.site_pages', 'page:1', 1, 'Закрытая статья', '/closed-docs/article',
        '<p>Первая статья закрытой документации. Слово-метка: zakrytoeslovo42.</p>', 'ru', 'space:1', [],
    ), 'статья', $areas);
    $data = ['term' => 'статья', 'locale' => 'ru', 'locales' => ['ru', 'en'], 'page' => 1, 'result' => null, 'hits' => [$hit], 'state' => 'success', 'area' => null, 'areas' => $areas, 'assets' => [['kind' => 'css', 'path' => '/core.css', 'key' => 'simai.framework.core.css']]];
    $main = new HtmlString($views->make('larena-search::public.results', $data)->render());

    $alone = $views->make('larena-search::public.search', [...$data, 'main' => $main, 'shell' => null])->render();
    public_search_render_assert(!str_contains($alone, '&lt;p&gt;') && !str_contains($alone, '<p>Первая'), 'A snippet never shows the page\'s tags.');
    public_search_render_assert(str_contains($alone, 'Первая <mark>статья</mark> закрытой документации.'), 'The excerpt is the page\'s text with the query marked.');
    public_search_render_assert(!str_contains($alone, 'closed-docs</') && substr_count($alone, 'Закрытая док') === 2, 'The documentation is named by its title, in the filter and on the hit, never by its key.');
    public_search_render_assert(preg_match('#<h3[^>]*><a href="/closed-docs/article">Закрытая статья</a></h3>\s*<p[^>]*><span class="sr-only">Документация: </span>Закрытая док</p>\s*<p[^>]*>Первая#u', $alone) === 1, 'A hit reads «title · documentation · excerpt».');
    public_search_render_assert(str_contains($alone, '<main class="container p-y-2 m-inline-auto">') && str_contains($alone, 'data-larena-asset-key="simai.framework.core.css"'), 'Alone, the page stands in a Framework container with its runtime.');

    $inShell = $views->make('larena-search::public.search', [...$data, 'main' => $main, 'shell' => ['view' => 'test-shell::site', 'areas' => ['header' => new HtmlString('<nav>Меню сайта</nav>')], 'favicon' => '/favicon.svg']])->render();
    public_search_render_assert(str_contains($inShell, '<header data-test-header><nav>Меню сайта</nav></header><main data-test-main>'), 'In the site\'s template the results stand under its header and menu.');
    public_search_render_assert(substr_count($inShell, '<main') === 1 && str_contains($inShell, 'Первая <mark>статья</mark>'), 'The template\'s main holds the results; the page adds no main of its own.');
    public_search_render_assert(str_contains($inShell, '<link rel="icon" href="/favicon.svg">') && str_contains($inShell, 'data-larena-asset-key="simai.framework.core.css"'), 'The site\'s icon and the Framework runtime stay.');

    // In the site's template with the site's own assets, the page loads those, as the site's pages do, not its own runtime.
    $siteAssets = new HtmlString('<script>window.sfPath="/larena/assets/sf/b/ui/";</script><link rel="stylesheet" href="/larena/assets/sf/b/core.css"><link rel="stylesheet" href="/larena/assets/sf/b/ui/component/menu/css/menu.min.css"><script defer src="/larena/assets/sf/b/core.js"></script>');
    $withAssets = $views->make('larena-search::public.search', [...$data, 'main' => $main, 'shell' => ['view' => 'test-shell::site', 'areas' => ['header' => new HtmlString('<nav>Меню сайта</nav>')], 'favicon' => null, 'assets' => $siteAssets]])->render();
    public_search_render_assert(str_contains($withAssets, '<script>window.sfPath="/larena/assets/sf/b/ui/";</script>'), 'The site\'s boot settings come first, as on its pages.');
    public_search_render_assert(str_contains($withAssets, '<link rel="stylesheet" href="/larena/assets/sf/b/core.css">') && str_contains($withAssets, '<link rel="stylesheet" href="/larena/assets/sf/b/ui/component/menu/css/menu.min.css">') && str_contains($withAssets, '<script defer src="/larena/assets/sf/b/core.js"></script>'), 'The page loads every sheet and script the site\'s pages load.');
    public_search_render_assert(!str_contains($withAssets, 'data-larena-asset-key="simai.framework.core.css"'), 'With the site\'s assets the page does not load its own runtime a second time.');
    public_search_render_assert(str_contains($withAssets, '<header data-test-header><nav>Меню сайта</nav></header>'), 'The site\'s header stands above the results.');

    // The tab names the site (T-044): «Поиск — Docara», never the product's name for a site called otherwise.
    public_search_render_assert(str_contains($alone, '<title>Поиск</title>') && !str_contains($alone, 'Larena</title>'), 'Without a site name the tab reads «Поиск» alone.');
    $named = $views->make('larena-search::public.search', [...$data, 'main' => $main, 'shell' => ['view' => 'test-shell::site', 'areas' => [], 'favicon' => null, 'site' => 'Docara']])->render();
    public_search_render_assert(str_contains($named, '<title>Поиск — Docara</title>'), 'The tab reads «Поиск — <site name>».');
    $blank = $views->make('larena-search::public.search', [...$data, 'main' => $main, 'shell' => ['view' => 'test-shell::site', 'areas' => [], 'favicon' => null, 'site' => '  ']])->render();
    public_search_render_assert(str_contains($blank, '<title>Поиск</title>'), 'A blank site name is no name.');
} finally {
    (new Filesystem())->deleteDirectory($work);
    Container::setInstance(null);
}

echo "PublicSearchPageRenderTest passed.\n";
