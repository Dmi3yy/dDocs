<?php

namespace Dmi3yy\dDocs\Console;

use Dmi3yy\dDocs\Support\AgentCatalog;
use Dmi3yy\dDocs\Support\FileDocumentRepository;
use Dmi3yy\dDocs\Support\FileSearchIndexCache;
use Dmi3yy\dDocs\Support\LanguageResolver;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

final class DocsCommand extends Command
{
    protected $signature = 'ddocs
        {action=components : components, search, show, or index}
        {value? : Search words or an exact document ID}
        {--component= : Filter by the exact component name}
        {--kind= : Filter search results to doc or skill}
        {--language= : Documentation locale, for example uk or en}
        {--limit=10 : Maximum number of search results}
        {--json : Return machine-readable JSON}';

    protected $description = 'Discover Evolution component docs and skills, search them, or read Markdown.';

    public function handle(
        AgentCatalog $catalog,
        FileSearchIndexCache $index,
        FileDocumentRepository $documents,
        LanguageResolver $languages,
    ): int {
        $action = $this->argument('action');
        if (!in_array($action, ['components', 'search', 'show', 'index'], true)) {
            $this->error('Choose components, search, show, or index.');

            return self::INVALID;
        }

        $value = trim((string) $this->argument('value'));
        $kind = $this->option('kind');
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($action === 'search' && ($index->terms($value) === [] || $limit === false
            || ($kind !== null && !in_array($kind, ['doc', 'skill'], true)))) {
            $this->error('Pass search words, a positive --limit, and optionally --kind=doc or --kind=skill.');

            return self::INVALID;
        }

        $language = $languages->normalize((string) ($this->option('language') ?: $languages->managerLanguage()));
        $entries = $catalog->entries($language);
        $component = $this->option('component');

        if ($action === 'index') {
            $count = $index->rebuild($language, $entries);
            if ($count === null) {
                $this->error('The dDocs search cache could not be written.');

                return self::FAILURE;
            }

            $this->emit(['language' => $language, 'indexed' => $count], "Indexed {$count} Markdown files ({$language}).");

            return self::SUCCESS;
        }

        if ($action === 'components') {
            $components = array_values(array_filter(
                $catalog->components($entries),
                static fn (array $row): bool => $component === null || strcasecmp($component, $row['name']) === 0,
            ));
            if ($this->option('json')) {
                $this->emit($components);

                return self::SUCCESS;
            }

            $this->table(['Component', 'Version', 'Docs', 'Skills'], array_map(static fn (array $row): array => [
                $row['name'], $row['version'] ?? '—', $row['documents'],
                implode("\n", array_map(static fn (array $skill): string => $skill['path'] . ' [' . $skill['id'] . ']', $row['skills'])),
            ], $components));

            return self::SUCCESS;
        }

        if ($action === 'show') {
            foreach ($entries as $entry) {
                if ($entry['id'] === $value && ($markdown = $documents->read($entry)) !== null) {
                    $this->emit($catalog->reference($entry) + ['markdown' => $markdown], $markdown);

                    return self::SUCCESS;
                }
            }

            $this->error('Document ID not found. Use the same --language as the search.');

            return self::FAILURE;
        }

        $cached = $index->load($language);
        $query = $index->terms($value);
        $results = [];
        foreach ($entries as $entry) {
            if (($component !== null && strcasecmp($component, $entry['package_name']) !== 0)
                || ($kind !== null && $kind !== $entry['kind'])) {
                continue;
            }

            $heading = $index->terms($entry['title'] . ' ' . $entry['relative_path'] . ' ' . $entry['package_name']);
            $body = $index->documentTerms($entry, $cached);
            if (array_diff_key($query, $heading, $body) !== []) {
                continue;
            }

            $results[] = $catalog->reference($entry) + [
                'score' => 4 * count(array_intersect_key($query, $heading)) + count(array_intersect_key($query, $body)),
            ];
        }
        usort($results, static fn (array $a, array $b): int => $b['score'] <=> $a['score']
            ?: [$a['component'], $a['path'], $a['id']] <=> [$b['component'], $b['path'], $b['id']]);
        $results = array_slice($results, 0, $limit);

        if ($this->option('json')) {
            $this->emit($results);
        } else {
            $this->table(['ID', 'Component', 'Kind', 'Language', 'Path', 'Title'], array_map(
                static fn (array $row): array => [
                    $row['id'], $row['component'], $row['kind'], $row['language'], $row['path'], $row['title'],
                ],
                $results,
            ));
        }

        return self::SUCCESS;
    }

    private function emit(array $result, string $text = ''): void
    {
        $response = $this->option('json')
            ? json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)
            : $text;
        $this->output->writeln($response, OutputInterface::OUTPUT_RAW);
    }
}
