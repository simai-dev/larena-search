<?php

declare(strict_types=1);

namespace Larena\Search\Contracts;

use Illuminate\Http\Request;

/**
 * What stands around the site's search page (Docara on Larena, show В1, R3): the site's template with its areas (the
 * header and its menu, the footer), so the results stand where a documentation's article stands. The application binds it
 * (Root's SitePageShell, as its «page not found» does); without a binding, or with null, the page stands alone. Either
 * way the page loads its own SIMAI Framework runtime (PublicSearchAssets), whose loader brings what the areas draw with.
 *
 * `view` is a template that draws `$areas` around `$main` (Layout's site templates); `favicon` is the site's icon.
 */
interface PublicSearchShell
{
    /**
     * @return array{view: string, areas: array<string, \Stringable|string>, favicon?: string|null}|null
     */
    public function around(Request $request, string $locale): ?array;
}
