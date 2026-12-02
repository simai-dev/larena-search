<?php

declare(strict_types=1);

namespace Larena\Search\Contracts;

use InvalidArgumentException;

final readonly class SearchQuery
{
    /** @var list<string> */
    public array $accessScopes;

    /** The decoded `after` cursor, or null for an offset page. */
    public ?SearchCursor $cursor;

    /** How many access scopes one query may carry: a site, its public part and the spaces a reader reads in it. */
    public const MAX_ACCESS_SCOPES = 200;

    /**
     * @param array<mixed> $accessScopes
     * @param string|null $after A page's `nextCursor`: the page starts after it, and `offset` then only numbers the page.
     * @param string|null $area A subtree of addresses (`/framework/`): only documents whose locator starts with it, so a
     *        documentation searches itself and nothing else. It narrows the access scopes, never widens them.
     */
    public function __construct(
        public string $term,
        public ?string $providerId = null,
        public ?string $locale = null,
        array $accessScopes = ['public'],
        public int $limit = 20,
        public int $offset = 0,
        public ?string $after = null,
        public ?string $area = null,
    ) {
        if (trim($this->term) === '' || mb_strlen($this->term) > 200) {
            throw new InvalidArgumentException('search_query_term_invalid');
        }
        if ($this->providerId !== null && preg_match('/^[a-z][a-z0-9_.-]{1,119}$/', $this->providerId) !== 1) {
            throw new InvalidArgumentException('search_query_provider_invalid');
        }
        if ($this->locale !== null && preg_match('/^[A-Za-z]{2,3}(?:[-_][A-Za-z0-9]{2,8})?$/', $this->locale) !== 1) {
            throw new InvalidArgumentException('search_query_locale_invalid');
        }
        if ($this->area !== null && !self::isArea($this->area)) {
            throw new InvalidArgumentException('search_query_area_invalid');
        }
        if ($accessScopes === [] || count($accessScopes) > self::MAX_ACCESS_SCOPES || $this->limit < 1 || $this->limit > 100 || $this->offset < 0 || $this->offset > 10000) {
            throw new InvalidArgumentException('search_query_bounds_invalid');
        }
        $safeScopes = [];
        foreach ($accessScopes as $scope) {
            if (!is_string($scope) || trim($scope) === '' || strlen($scope) > 120) {
                throw new InvalidArgumentException('search_query_access_scope_invalid');
            }
            $safeScopes[] = $scope;
        }

        $this->accessScopes = $safeScopes;
        $this->cursor = $this->after === null ? null : SearchCursor::decode($this->after);
    }

    /** An area is an address subtree: it starts with one slash and carries no control character, backslash or query. */
    public static function isArea(string $area): bool
    {
        return strlen($area) <= 512
            && str_starts_with($area, '/')
            && !str_starts_with($area, '//')
            && preg_match('/[\x00-\x20\x7F\\\\?#]/', $area) !== 1;
    }
}
