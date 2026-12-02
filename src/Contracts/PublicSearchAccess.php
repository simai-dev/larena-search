<?php

declare(strict_types=1);

namespace Larena\Search\Contracts;

use Illuminate\Http\Request;

/**
 * What the reader of a public search request may find (Docara on Larena, stage «Э2»: a person finds only what they may
 * read). The application binds it over its sites and closed spaces; when it is bound it replaces PublicSearchScope.
 *
 * A document carries one access scope: its site's, or the space its page lies in. The reader's scopes are the site's
 * own and every space of that site they may read, so a change of a space's members or reading needs no reindex.
 */
interface PublicSearchAccess
{
    /**
     * Every access scope this request's reader reads on its site. An empty list finds nothing (fails closed).
     *
     * @return list<string>
     */
    public function scopes(Request $request): array;

    /**
     * The hits the reader may open now, in their order: the last check against the source itself, so a document
     * indexed before its page was closed is never shown.
     *
     * @param list<SearchHit> $hits
     * @return list<SearchHit>
     */
    public function admit(Request $request, array $hits): array;
}
