<?php

namespace Dmi3yy\dDocs\Support;

use Composer\InstalledVersions;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class AgentCatalog
{
    public function __construct(
        private DocsSourceRegistry $sources = new DocsSourceRegistry(),
        private DocsIndexer $indexer = new DocsIndexer(),
        private DocumentPath $paths = new DocumentPath(),
        private FileDocumentRepository $documents = new FileDocumentRepository(),
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(?string $language): array
    {
        $entries = [];
        foreach ($this->indexer->index($language) as $node) {
            if ($node['type'] === 'document' && $node['checksum'] !== null
                && $this->documents->isReadableDocument($node['absolute_path'], $node['docs_path'])) {
                $node['kind'] = basename($node['relative_path']) === 'SKILL.md' ? 'skill' : 'doc';
                $entries[$node['absolute_path']] = $node;
            }
        }

        foreach ($this->sources->components() as $component) {
            foreach ($this->skillFiles($component['path']) as $path) {
                if (isset($entries[$path]) || !$this->documents->isReadableDocument($path, $component['path'])) {
                    continue;
                }

                $relative = $this->paths->relativeTo($path, $component['path']);
                $checksum = sha1_file($path);
                if ($relative === null || $checksum === false) {
                    continue;
                }

                $entries[$path] = [
                    'id' => 'skill-' . substr(sha1($path), 0, 20),
                    'package_name' => $component['name'],
                    'title' => $relative === 'SKILL.md' ? $component['name'] : basename(dirname($relative)),
                    'kind' => 'skill',
                    'language' => 'neutral',
                    'relative_path' => $relative,
                    'absolute_path' => $path,
                    'docs_path' => $component['path'],
                    'checksum' => $checksum,
                ];
            }
        }

        return array_values($entries);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array<string, mixed>>
     */
    public function components(array $entries): array
    {
        $components = [];
        foreach ($this->sources->components() as $component) {
            $name = $component['name'];
            $components[$name] = [
                'name' => $name,
                'version' => class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($name)
                    ? InstalledVersions::getPrettyVersion($name)
                    : null,
                'documents' => 0,
                'skills' => [],
            ];
        }

        foreach ($entries as $entry) {
            $name = $entry['package_name'];
            if ($entry['kind'] === 'skill') {
                $components[$name]['skills'][] = $this->reference($entry);
            } else {
                $components[$name]['documents']++;
            }
        }

        ksort($components, SORT_NATURAL | SORT_FLAG_CASE);

        return array_values($components);
    }

    /**
     * @param array<string, mixed> $entry
     * @return array<string, string>
     */
    public function reference(array $entry): array
    {
        return [
            'id' => $entry['id'],
            'component' => $entry['package_name'],
            'kind' => $entry['kind'],
            'title' => $entry['title'],
            'path' => $entry['relative_path'],
            'language' => $entry['language'],
        ];
    }

    /**
     * @return iterable<string>
     */
    private function skillFiles(string $root): iterable
    {
        if (is_file($root . '/SKILL.md')) {
            yield $root . '/SKILL.md';
        }
        foreach (['skills', '.agents/skills', '.codex/skills', '.claude/skills'] as $folder) {
            $directory = $root . '/' . $folder;
            if (!is_dir($directory) || !$this->paths->isInside($directory, $root)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $directory, RecursiveDirectoryIterator::SKIP_DOTS,
            ));
            foreach ($files as $file) {
                if ($file->isFile() && $file->getFilename() === 'SKILL.md') {
                    yield $file->getPathname();
                }
            }
        }
    }
}
