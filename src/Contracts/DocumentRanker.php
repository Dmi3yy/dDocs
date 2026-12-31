<?php namespace Dmi3yy\dDocs\Contracts;

/**
 * Optional search engine behind the sidebar search. A package binds it in the container;
 * its answer is listed as best matches above the results of the built-in search.
 */
interface DocumentRanker
{
    /**
     * Called when the search text changes, so it should answer quickly.
     *
     * @param list<array<string, mixed>> $documents document nodes the manager may see
     * @return list<string>|null ids of matching documents, best first; null when it cannot answer
     */
    public function rank(string $query, array $documents, int $limit): ?array;
}
