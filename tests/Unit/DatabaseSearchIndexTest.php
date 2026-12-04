<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Larena\Search\Contracts\SearchProjection;
use Larena\Search\Contracts\SearchQuery;
use Larena\Search\Exceptions\SearchPersistenceFailed;
use Larena\Search\Exceptions\SearchRevisionConflict;
use Larena\Search\Persistence\DatabaseSearchIndex;
use Larena\Search\Tests\Support\SearchTestDatabase;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

function search_index_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$database = SearchTestDatabase::create();

try {
    $index = new DatabaseSearchIndex($database->connection());
    $first = new SearchProjection(
        providerId: 'docara.pages',
        sourceRef: 'page:welcome',
        sourceRevision: 1,
        title: 'Welcome Page',
        locator: '/docs/welcome',
        snippet: 'Public introduction',
        locale: 'en',
        accessScope: 'public',
        searchableText: 'Literal 100% underscore_value and durable content',
        payload: ['slug' => 'welcome', 'status' => 'published'],
    );
    search_index_assert($index->upsert($first)->changed, 'First projection must be indexed.');
    search_index_assert(count($index->query(new SearchQuery('WELCOME'))) === 1, 'Query must be case-insensitive.');
    search_index_assert(count($index->query(new SearchQuery('100%'))) === 1, 'Percent must be matched literally.');
    search_index_assert(count($index->query(new SearchQuery('underscore_'))) === 1, 'Underscore must be matched literally.');
    search_index_assert(count($index->query(new SearchQuery('welcome', providerId: 'other.pages'))) === 0, 'Provider filter must fail closed.');
    search_index_assert(count($index->query(new SearchQuery('welcome', locale: 'ru'))) === 0, 'Locale filter must fail closed.');
    search_index_assert(count($index->query(new SearchQuery('welcome', accessScopes: ['staff']))) === 0, 'Access scope filter must fail closed.');
    for ($number = 1; $number <= 3; $number++) {
        $index->upsert(new SearchProjection(
            providerId: 'docara.pages', sourceRef: 'page:pagination-' . $number, sourceRevision: 1,
            title: sprintf('Pagination %02d', $number), locator: '/docs/pagination-' . $number,
            locale: 'en', accessScope: 'public', searchableText: 'bounded pagination',
        ));
    }
    // Docara on Larena «Э2»: a documentation searches its own address subtree, a reader only the scopes they read.
    foreach ([
        ['page:fw-1', '/framework/start', 'public'],
        ['page:fw-2', '/framework/inside/kitchen', 'space:inside'],
        ['page:pt-1', '/partners/prices', 'space:partners'],
        ['page:fwx-1', '/frameworks-other/start', 'public'],
        ['page:pct-1', '/100%_docs/start', 'public'],
    ] as [$ref, $locator, $scope]) {
        $index->upsert(new SearchProjection(
            providerId: 'storage.site_pages', sourceRef: $ref, sourceRevision: 1, title: 'Area ' . $ref,
            locator: $locator, locale: 'en', accessScope: $scope, searchableText: 'subtree needle',
        ));
    }
    $found = static function (SearchQuery $query) use ($index): array {
        $locators = array_map(static fn ($hit): string => $hit->locator, $index->queryPage($query)->hits);
        sort($locators);

        return $locators;
    };
    search_index_assert($found(new SearchQuery('subtree needle', locale: 'en', accessScopes: ['public'])) === ['/100%_docs/start', '/framework/start', '/frameworks-other/start'], 'A guest finds only the public documents.');
    search_index_assert(count($found(new SearchQuery('subtree needle', locale: 'en', accessScopes: ['public', 'space:inside', 'space:partners']))) === 5, 'A reader of both spaces finds them all.');
    search_index_assert($found(new SearchQuery('subtree needle', locale: 'en', accessScopes: ['public', 'space:inside', 'space:partners'], area: '/framework/')) === ['/framework/inside/kitchen', '/framework/start'], 'An area keeps to its subtree, not to a sibling with the same start.');
    search_index_assert($found(new SearchQuery('subtree needle', locale: 'en', accessScopes: ['public'], area: '/framework/')) === ['/framework/start'], 'An area never widens the scopes.');
    search_index_assert($found(new SearchQuery('subtree needle', locale: 'en', accessScopes: ['public'], area: '/100%_docs/')) === ['/100%_docs/start'], 'An area matches its characters literally.');
    search_index_assert(count($found(new SearchQuery('subtree needle', locale: 'en', accessScopes: ['public'], area: '/'))) === 3, 'The root area is the whole site.');
    // R3: a documentation is named by its own root page, as the reader reads it (locale and scopes).
    $index->upsert(new SearchProjection(providerId: 'storage.site_pages', sourceRef: 'page:fw-root', sourceRevision: 1, title: 'Framework guide', locator: '/framework', locale: 'en', accessScope: 'public', searchableText: 'root'));
    $index->upsert(new SearchProjection(providerId: 'storage.site_pages', sourceRef: 'page:fw-root-ru', sourceRevision: 1, title: 'Руководство', locator: '/framework', locale: 'ru', accessScope: 'public', searchableText: 'root'));
    $index->upsert(new SearchProjection(providerId: 'storage.site_pages', sourceRef: 'page:pt-root', sourceRevision: 1, title: 'Partners hub', locator: '/partners', locale: 'en', accessScope: 'space:partners', searchableText: 'root'));
    search_index_assert($index->titlesAt(['/framework', '/framework/', '/partners', '/partners/'], 'en', ['public']) === ['/framework' => 'Framework guide'], 'A root page is named only in the reader\'s scopes.');
    search_index_assert($index->titlesAt(['/framework', '/partners'], 'en', ['public', 'space:partners']) === ['/framework' => 'Framework guide', '/partners' => 'Partners hub'], 'A reader of the space reads its name.');
    search_index_assert($index->titlesAt(['/framework'], 'ru', ['public']) === ['/framework' => 'Руководство'], 'A root page is named in the reader\'s locale.');
    search_index_assert($index->titlesAt([], 'en', ['public']) === [] && $index->titlesAt(['/framework'], 'en', []) === [], 'No address or no scope names nothing.');
    foreach (['framework/', '//evil/', "/a\nb", '/a b', '/a?x=1'] as $badArea) {
        $refused = false;
        try {
            new SearchQuery('subtree needle', area: $badArea);
        } catch (InvalidArgumentException $exception) {
            $refused = $exception->getMessage() === 'search_query_area_invalid';
        }
        search_index_assert($refused, 'An area that is not an address subtree is refused: ' . $badArea);
    }
    search_index_assert(count((new SearchQuery('x', accessScopes: array_map(static fn (int $n): string => 'space:' . $n, range(1, SearchQuery::MAX_ACCESS_SCOPES))))->accessScopes) === SearchQuery::MAX_ACCESS_SCOPES, 'A reader of many spaces is one query.');
    foreach (['page:fw-1', 'page:fw-2', 'page:pt-1', 'page:fwx-1', 'page:pct-1'] as $ref) {
        $index->remove('storage.site_pages', $ref, 2);
    }

    $firstPage = $index->queryPage(new SearchQuery('bounded pagination', locale: 'en', limit: 2));
    $secondPage = $index->queryPage(new SearchQuery('bounded pagination', locale: 'en', limit: 2, offset: 2));
    search_index_assert(count($firstPage->hits) === 2 && $firstPage->hasNext, 'First bounded page must expose a deterministic next-page signal.');
    search_index_assert(count($secondPage->hits) === 1 && !$secondPage->hasNext && $secondPage->page === 2, 'Second bounded page must be deterministic and terminal.');
    $unsafeLocatorRejected = false;
    try {
        new SearchProjection('docara.pages', 'unsafe:1', 1, 'Unsafe', '//attacker.example/path');
    } catch (InvalidArgumentException $exception) {
        $unsafeLocatorRejected = $exception->getMessage() === 'search_projection_locator_unsafe';
    }
    search_index_assert($unsafeLocatorRejected, 'Protocol-relative result locators must fail closed.');

    $second = new SearchProjection(
        providerId: 'docara.pages', sourceRef: 'page:welcome', sourceRevision: 2,
        title: 'Welcome Updated', locator: '/docs/welcome', snippet: 'Updated', locale: 'en',
        accessScope: 'public', searchableText: 'Second immutable public revision', payload: ['slug' => 'welcome'],
    );
    search_index_assert($index->upsert($second)->status === 'indexed', 'Higher revision must replace the current document.');
    search_index_assert($index->upsert($first)->status === 'stale_revision', 'Lower revision must be ignored.');

    $conflicting = new SearchProjection(
        providerId: 'docara.pages', sourceRef: 'page:welcome', sourceRevision: 2,
        title: 'Conflicting title', locator: '/docs/welcome', searchableText: 'different hash',
    );
    $conflictRejected = false;
    try {
        $index->upsert($conflicting);
    } catch (SearchRevisionConflict $exception) {
        $conflictRejected = $exception->getMessage() === 'search_revision_conflict';
    }
    search_index_assert($conflictRejected, 'Equal revision with a different projection must fail closed.');

    search_index_assert($index->remove('docara.pages', 'page:welcome', 2)->status === 'removed', 'Equal-revision tombstone must win.');
    search_index_assert($index->upsert($second)->status === 'tombstone_wins', 'Equal-revision upsert must not resurrect a tombstone.');
    $third = new SearchProjection(
        providerId: 'docara.pages', sourceRef: 'page:welcome', sourceRevision: 3,
        title: 'Welcome Republished', locator: '/docs/new-welcome', searchableText: 'Third public revision',
    );
    $index->upsert($third);
    $database->connection()->table('larena_search_documents')->where('source_ref', 'page:welcome')->delete();
    search_index_assert($index->upsert($third)->status === 'repaired', 'Same-revision retry must self-heal a missing document row.');

    $reconnected = $database->reconnect();
    $restartedIndex = new DatabaseSearchIndex($reconnected);
    $hits = $restartedIndex->query(new SearchQuery('republished'));
    search_index_assert(count($hits) === 1 && $hits[0]->locator === '/docs/new-welcome', 'Index state must survive a fresh connection.');
    $restartedFence = $reconnected->table('larena_search_provider_states')->where('provider_id', 'docara.pages')->first();
    search_index_assert(
        $restartedFence !== null
        && $restartedFence->active_run_ref === null
        && $restartedFence->active_generation_ref === null,
        'The permanent provider fence row must survive a fresh connection.',
    );

    $database->rollback();
    search_index_assert(!Schema::hasTable('larena_search_documents'), 'Rollback must remove Search documents.');
    search_index_assert(!Schema::hasTable('larena_search_document_texts'), 'Rollback must remove the search texts.');
    search_index_assert(!Schema::hasTable('larena_search_source_states'), 'Rollback must remove source-state tombstones.');
    search_index_assert(!Schema::hasTable('larena_search_reindex_runs'), 'Rollback must remove reindex runs.');
    search_index_assert(!Schema::hasTable('larena_search_provider_states'), 'Rollback must remove durable provider fences.');
    $persistenceFailed = false;
    try {
        $restartedIndex->query(new SearchQuery('republished'));
    } catch (SearchPersistenceFailed $exception) {
        $persistenceFailed = $exception->getMessage() === 'search_persistence_failed'
            && !str_contains($exception->getMessage(), 'SQL');
    }
    search_index_assert($persistenceFailed, 'Database errors must cross the public boundary only as a sanitized Search exception.');

    $database->reapply();
    search_index_assert(Schema::hasTable('larena_search_documents'), 'Reapply must recreate Search documents.');
    search_index_assert(Schema::hasTable('larena_search_provider_states'), 'Reapply must recreate durable provider fences.');

    $fenceMigration = require dirname(__DIR__, 2) . '/database/migrations/2026_07_13_000004_create_larena_search_provider_states.php';
    $fenceMigration->down();
    $createdAt = '2026-07-13 00:00:03';
    $updatedAt = '2026-07-13 00:03:03';
    $database->connection()->table('larena_search_reindex_runs')->insert([
        'run_ref' => 'upgrade-active-run',
        'provider_id' => 'upgrade.pages',
        'active_provider_id' => 'upgrade.pages',
        'generation_ref' => 'upgrade-generation',
        'state' => 'failed',
        'cursor' => 'page:10',
        'processed_count' => 10,
        'batch_count' => 2,
        'requested_by' => 'user:upgrade',
        'correlation_id' => 'upgrade-active-run',
        'error_code' => 'search_reindex_source_failed',
        'created_at' => $createdAt,
        'updated_at' => $updatedAt,
    ]);
    $database->connection()->table('larena_search_reindex_runs')->insert([
        'run_ref' => 'upgrade-null-timestamp-run',
        'provider_id' => 'upgrade.null-timestamps',
        'active_provider_id' => 'upgrade.null-timestamps',
        'generation_ref' => 'upgrade-null-timestamp-generation',
        'state' => 'failed',
        'cursor' => null,
        'processed_count' => 0,
        'batch_count' => 0,
        'requested_by' => 'user:upgrade',
        'correlation_id' => 'upgrade-null-timestamp-run',
        'error_code' => 'search_reindex_source_failed',
        'created_at' => null,
        'updated_at' => null,
    ]);
    $oneSidedTimestamp = '2026-07-13 00:06:04';
    $database->connection()->table('larena_search_reindex_runs')->insert([
        'run_ref' => 'upgrade-created-missing-run',
        'provider_id' => 'upgrade.created-missing',
        'active_provider_id' => 'upgrade.created-missing',
        'generation_ref' => 'upgrade-created-missing-generation',
        'state' => 'failed',
        'cursor' => null,
        'processed_count' => 0,
        'batch_count' => 0,
        'requested_by' => 'user:upgrade',
        'correlation_id' => 'upgrade-created-missing-run',
        'error_code' => 'search_reindex_source_failed',
        'created_at' => null,
        'updated_at' => $oneSidedTimestamp,
    ]);
    $fenceMigration->up();
    $backfilledFence = $database->connection()->table('larena_search_provider_states')
        ->where('provider_id', 'upgrade.pages')
        ->first();
    search_index_assert(
        $backfilledFence !== null
        && (string) $backfilledFence->active_run_ref === 'upgrade-active-run'
        && (string) $backfilledFence->active_generation_ref === 'upgrade-generation'
        && (string) $backfilledFence->created_at === $createdAt
        && (string) $backfilledFence->updated_at === $updatedAt,
        'The additive provider-fence migration must preserve active failed/resumable runs during upgrade.',
    );
    $fallbackFence = $database->connection()->table('larena_search_provider_states')
        ->where('provider_id', 'upgrade.null-timestamps')
        ->first();
    search_index_assert(
        $fallbackFence !== null
        && (string) $fallbackFence->created_at === '2026-07-13 00:00:04'
        && (string) $fallbackFence->updated_at === '2026-07-13 00:00:04',
        'Legacy active runs without timestamps must use the canonical migration fallback.',
    );
    $oneSidedFence = $database->connection()->table('larena_search_provider_states')
        ->where('provider_id', 'upgrade.created-missing')
        ->first();
    search_index_assert(
        $oneSidedFence !== null
        && (string) $oneSidedFence->created_at === $oneSidedTimestamp
        && (string) $oneSidedFence->updated_at === $oneSidedTimestamp,
        'A retained timestamp must win over the migration fallback for one-sided legacy runs.',
    );
    $canonicalFenceRows = static function () use ($database): array {
        return array_map(
            static fn (object $row): array => (array) $row,
            $database->connection()->table('larena_search_provider_states')
                ->orderBy('provider_id')
                ->get(['provider_id', 'active_run_ref', 'active_generation_ref', 'created_at', 'updated_at'])
                ->all(),
        );
    };
    $firstBackfill = $canonicalFenceRows();
    $fenceMigration->down();
    $fenceMigration->up();
    search_index_assert(
        $canonicalFenceRows() === $firstBackfill,
        'Provider-state backfill must remain byte-equivalent after rollback and reapply.',
    );
} finally {
    $database->close();
}

echo "DatabaseSearchIndexTest passed.\n";
