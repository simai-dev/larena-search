<?php

declare(strict_types=1);

namespace Larena\Search\Contracts;

use Illuminate\Http\Request;

/**
 * The documentations a reader may search on a site, each by its address subtree (Docara on Larena, stage «Э2»; vision
 * §10.1): the landing searches all of them, labels each hit with the one it is from and filters by one. The application
 * binds it; without a binding the page has no labels and no filter, and an area in the request still narrows it.
 */
interface PublicSearchAreas
{
    /** @return list<array{area: string, title: string}> */
    public function areas(Request $request): array;
}
