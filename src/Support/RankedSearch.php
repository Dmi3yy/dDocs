<?php namespace Dmi3yy\dDocs\Support;

use Dmi3yy\dDocs\Contracts\DocumentRanker;

/**
 * Asks the optional ranker and keeps only what dDocs can show. A ranker that is missing,
 * fails or cannot answer leaves the built-in search as it is.
 */
final class RankedSearch
{
    public const LIMIT = 8;
    private const MIN_LENGTH = 3;

    /**
     * @param (\Closure(): ?DocumentRanker)|null $ranker called only when there is something to rank
     */
    public function __construct(private ?\Closure $ranker = null) {}

    /**
     * @param list<array<string, mixed>> $nodes
     * @return list<string>
     */
    public function ids(array $nodes, string $query): array
    {
        $query = trim($query);
        if ($this->ranker === null || mb_strlen($query) < self::MIN_LENGTH) {
            return [];
        }

        $documents = array_values(array_filter($nodes, static fn (array $node): bool => ($node['type'] ?? '') === 'document'));

        try {
            $ids = ($this->ranker)()?->rank($query, $documents, self::LIMIT) ?? [];
        } catch (\Throwable $exception) {
            if (function_exists('report')) {
                report($exception);
            }

            return [];
        }

        $known = array_flip(array_map(static fn (array $node): string => (string) $node['id'], $documents));
        $ids = array_filter(array_unique(array_map('strval', $ids)), static fn (string $id): bool => isset($known[$id]));

        return array_slice(array_values($ids), 0, self::LIMIT);
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @param list<string> $ids
     * @return list<array<string, mixed>> the documents in the order of $ids, each with its folders as "location"
     */
    public function documents(array $nodes, array $ids): array
    {
        $byId = array_column($nodes, null, 'id');
        $documents = [];

        foreach ($ids as $id) {
            $document = $byId[$id] ?? null;
            if ($document === null || ($document['type'] ?? '') !== 'document') {
                continue;
            }

            $folders = [];
            $parent = $document['parent_id'] ?? null;
            while ($parent !== null && isset($byId[$parent])) {
                array_unshift($folders, (string) ($byId[$parent]['title'] ?? ''));
                $parent = $byId[$parent]['parent_id'] ?? null;
            }

            $documents[] = $document + ['location' => implode(' / ', array_filter($folders))];
        }

        return $documents;
    }
}
