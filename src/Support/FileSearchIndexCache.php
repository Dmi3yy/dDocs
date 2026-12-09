<?php

namespace Dmi3yy\dDocs\Support;

final class FileSearchIndexCache
{
    private const SCHEMA = 1;

    public function __construct(
        private FileIndexCache $navigation = new FileIndexCache(),
        private FileDocumentRepository $documents = new FileDocumentRepository(),
    ) {}

    /**
     * @return array<string, array{checksum: string, terms: array<string, true>}>
     */
    public function load(string $language): array
    {
        $path = $this->path($language);
        if ($path === null || !is_file($path)) {
            return [];
        }

        $payload = json_decode((string) @file_get_contents($path), true);
        if (($payload['schema'] ?? null) !== self::SCHEMA || !is_array($payload['documents'] ?? null)) {
            return [];
        }

        return $payload['documents'];
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    public function rebuild(string $language, array $entries): ?int
    {
        $path = $this->path($language);
        if ($path === null) {
            return null;
        }

        $documents = [];
        foreach ($entries as $entry) {
            $content = $this->documents->read($entry);
            if ($content !== null) {
                $documents[$entry['id']] = [
                    'checksum' => sha1($content),
                    'terms' => $this->terms($content),
                ];
            }
        }

        $json = json_encode(['schema' => self::SCHEMA, 'documents' => $documents], JSON_INVALID_UTF8_SUBSTITUTE);
        $temporary = @tempnam(dirname($path), '.ddocs-search-');
        if ($temporary === false) {
            return null;
        }

        try {
            if ($json === false || @file_put_contents($temporary, $json) !== strlen($json) || !@rename($temporary, $path)) {
                return null;
            }

            return count($documents);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $cached
     * @return array<string, true>
     */
    public function documentTerms(array $entry, array $cached): array
    {
        $record = $cached[$entry['id']] ?? [];
        if (($record['checksum'] ?? null) === $entry['checksum'] && is_array($record['terms'] ?? null)) {
            return $record['terms'];
        }

        return $this->terms($this->documents->read($entry) ?? '');
    }

    /**
     * @return array<string, true>
     */
    public function terms(string $text): array
    {
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), $matches);

        return array_fill_keys($matches[0] ?? [], true);
    }

    private function path(string $language): ?string
    {
        $navigation = $this->navigation->cachePath();

        return $navigation === null ? null : dirname($navigation) . '/ddocs-search-' . hash('sha256', $language) . '.json';
    }
}
