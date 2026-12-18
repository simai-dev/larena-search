<?php

declare(strict_types=1);

namespace Larena\Search\Contracts;

use Illuminate\Http\Request;

/**
 * What stands around the site's search page (Docara on Larena, show В1, R3): the site's template with its areas (the
 * header and its menu, the footer), so the results stand where a documentation's article stands. The application binds it
 * (Root's SitePageShell, as its «page not found» does); without a binding, or with null, the page stands alone. The
 * request's `area` names the documentation the search is in: the application may answer that documentation's template.
 *
 * `view` is a template that draws `$areas` around `$main` (Layout's site templates); `favicon` is the site's icon;
 * `assets` is what the site's pages load, as the markup of their head (the Framework's boot settings, its sheets and its
 * scripts; HtmlString): given, the page puts it in its head instead of its own SIMAI Framework runtime
 * (PublicSearchAssets), so the areas look as they do on the site's pages; without it the page loads its own, whose
 * loader brings what the areas draw with. `site` is the site's name: the page's tab reads «Поиск — <site>»; without it
 * only «Поиск» (no product name stands for a site that is not called so).
 */
interface PublicSearchShell
{
    /**
     * @return array{view: string, areas: array<string, \Stringable|string>, favicon?: string|null, assets?: \Illuminate\Contracts\Support\Htmlable|null, site?: string|null}|null
     */
    public function around(Request $request, string $locale): ?array;
}
