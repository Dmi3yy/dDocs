<?php namespace Dmi3yy\dDocs\Support;

final class FileSearch
{
    protected FileDocumentRepository $documents;

    public function __construct(?FileDocumentRepository $documents = null)
    {
        $this->documents = $documents ?? new FileDocumentRepository();
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return list<array<string, mixed>>
     */
    public function filter(array $nodes, string $query): array
    {
        return trim($query) === '' ? $nodes : $this->withFolders($nodes, $this->matches($nodes, $query));
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @return list<string> ids of the nodes that contain the query
     */
    public function matches(array $nodes, string $query): array
    {
        $query = trim(mb_strtolower($query));
        $matches = array_filter($nodes, fn (array $node): bool => $query !== '' && $this->matchesNode($node, $query));

        return array_map(static fn (array $node): string => (string) $node['id'], array_values($matches));
    }

    /**
     * @param list<array<string, mixed>> $nodes
     * @param list<string> $ids
     * @return list<array<string, mixed>> the nodes with these ids and the folders above them, in tree order
     */
    public function withFolders(array $nodes, array $ids): array
    {
        $byId = array_column($nodes, null, 'id');
        $keep = [];

        foreach ($ids as $id) {
            while ($id !== null && isset($byId[$id]) && !isset($keep[$id])) {
                $keep[$id] = true;
                $id = $byId[$id]['parent_id'] ?? null;
            }
        }

        return array_values(array_filter($nodes, static fn (array $node): bool => isset($keep[(string) $node['id']])));
    }

    /**
     * @param array<string, mixed> $node
     */
    protected function matchesNode(array $node, string $query): bool
    {
        $haystack = mb_strtolower(implode(' ', [
            (string) ($node['title'] ?? ''),
            (string) ($node['relative_path'] ?? ''),
            (string) ($node['source_name'] ?? ''),
            (string) ($node['package_name'] ?? ''),
        ]));

        if (str_contains($haystack, $query)) {
            return true;
        }

        if (($node['type'] ?? '') !== 'document') {
            return false;
        }

        $content = $this->documents->read($node);
        if ($content === null) {
            return false;
        }

        return str_contains(mb_strtolower($content), $query);
    }
}
