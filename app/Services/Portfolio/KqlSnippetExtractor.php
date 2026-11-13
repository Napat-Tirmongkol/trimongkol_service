<?php

namespace App\Services\Portfolio;

/**
 * Extracts executable KQL (Kusto Query Language) snippets and metadata
 * from Second Brain notes without requiring separate database storage.
 *
 * Supports fenced code blocks (```kql / ```kusto), comment-headed blocks
 * ("// Title" + pipeline lines), and tagged/titled KQL notes with bare queries.
 */
class KqlSnippetExtractor
{
    private const KQL_PIPE_PATTERN = '/^\s*\|\s*(where|summarize|project|project-away|project-keep|project-rename|project-reorder|extend|join|sort|order|top|take|limit|distinct|make-series|parse|mv-expand|evaluate|render|count|invoke|lookup|union|as|let|fork|facet|range|sample)\b/mi';
    private const KQL_STATEMENT_PATTERN = '/^\s*(let|search|union|find|datatable|print)\b/mi';
    private const NON_TABLE_KEYWORDS = [
        'let', 'search', 'union', 'find', 'datatable', 'print', 'range', 'externaldata',
        'where', 'summarize', 'project', 'extend', 'join', 'sort', 'order', 'by',
    ];

    /**
     * Extract all KQL snippets across an iterable of notes and index them by note ID.
     *
     * @return array{
     *     snippets: list<array<string, mixed>>,
     *     by_note: array<int|string, list<array<string, mixed>>>,
     *     tables: list<string>,
     * }
     */
    public static function extractAll(iterable $notes): array
    {
        $snippets = [];
        $byNote = [];
        $tableCounts = [];

        foreach ($notes as $note) {
            $noteSnippets = self::extractFromNote($note);
            if ($noteSnippets === []) {
                continue;
            }

            $noteId = $note->id ?? spl_object_id((object) $note);
            $byNote[$noteId] = $noteSnippets;

            foreach ($noteSnippets as $snippet) {
                $snippets[] = $snippet;
                foreach ($snippet['tables'] as $table) {
                    $tableCounts[$table] = ($tableCounts[$table] ?? 0) + 1;
                }
            }
        }

        arsort($tableCounts);

        return [
            'snippets' => $snippets,
            'by_note'  => $byNote,
            'tables'   => array_keys($tableCounts),
        ];
    }

    /**
     * Extract KQL snippets from a single BrainNote model or object/array.
     *
     * @return list<array<string, mixed>>
     */
    public static function extractFromNote(mixed $note): array
    {
        $content = (string) (is_array($note) ? ($note['content'] ?? '') : ($note->content ?? ''));
        if (trim($content) === '') {
            return [];
        }

        $noteId = is_array($note) ? ($note['id'] ?? 0) : ($note->id ?? 0);
        $noteTitle = (string) (is_array($note) ? ($note['title'] ?? '') : ($note->title ?? ''));
        $noteType = (string) (is_array($note) ? ($note['type'] ?? 'resource') : ($note->type ?? 'resource'));
        $rawTags = is_array($note) ? ($note['tags'] ?? []) : ($note->tags ?? []);
        $tags = is_array($rawTags) ? array_values($rawTags) : [];

        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $rawBlocks = self::parseBlocks($normalized, $noteTitle, $tags);

        if ($rawBlocks === []) {
            return [];
        }

        $snippets = [];
        $seenQueries = [];

        foreach ($rawBlocks as $index => $block) {
            $query = trim($block['query']);
            if ($query === '' || isset($seenQueries[$query])) {
                continue;
            }
            $seenQueries[$query] = true;

            $tables = self::detectTables($query);
            $placeholders = self::detectPlaceholders($query);
            $title = trim($block['title']) !== '' ? trim($block['title']) : ($noteTitle !== '' ? $noteTitle : 'KQL Query #' . ($index + 1));

            $snippets[] = [
                'id'           => "note-{$noteId}-kql-" . ($index + 1),
                'note_id'      => $noteId,
                'note_title'   => $noteTitle,
                'note_type'    => $noteType,
                'tags'         => $tags,
                'title'        => $title,
                'query'        => $query,
                'tables'       => $tables,
                'placeholders' => $placeholders,
                'search_text'  => mb_strtolower(implode(' ', array_merge(
                    [$title, $noteTitle, $query],
                    $tags,
                    $tables,
                    $placeholders
                ))),
            ];
        }

        return $snippets;
    }

    /**
     * Parse both fenced ```kql/kusto blocks and plain-text KQL sections in source order.
     *
     * @return list<array{title: string, query: string}>
     */
    private static function parseBlocks(string $text, string $noteTitle, array $tags): array
    {
        $blocks = [];
        $fencedStore = [];

        // 1. Replace fenced code blocks with ordered tokens so relative order is preserved
        $isKqlNote = self::looksLikeKqlNote($noteTitle, $tags);
        $tokenized = preg_replace_callback(
            '/```(kql|kusto)?[ \t]*\n([\s\S]*?)```/i',
            function (array $m) use (&$fencedStore, $isKqlNote): string {
                $lang = strtolower(trim((string) ($m[1] ?? '')));
                $body = trim((string) ($m[2] ?? ''));
                if ($body !== '' && ($lang === 'kql' || $lang === 'kusto' || ($isKqlNote && self::hasKqlSignal($body)))) {
                    $idx = count($fencedStore);
                    $fencedStore[$idx] = $body;
                    return "__KQL_FENCED_BLOCK_{$idx}__";
                }

                return $m[0];
            },
            $text
        ) ?? $text;

        // 2. Walk line-by-line keeping Markdown / // headings attached to the next KQL chunk or fenced block
        $lines = explode("\n", $tokenized);
        $lineCount = count($lines);
        $i = 0;
        $pendingHeading = '';

        while ($i < $lineCount) {
            $trimmed = trim($lines[$i]);

            if ($trimmed === '') {
                $i++;
                continue;
            }

            if (preg_match('/^__KQL_FENCED_BLOCK_(\d+)__$/', $trimmed, $fm)) {
                $idx = (int) $fm[1];
                if (isset($fencedStore[$idx])) {
                    $blocks[] = [
                        'title' => $pendingHeading,
                        'query' => $fencedStore[$idx],
                    ];
                }
                $pendingHeading = '';
                $i++;
                continue;
            }

            if (preg_match('/^#{1,4}\s+(.+)$/', $trimmed, $m)) {
                $pendingHeading = trim($m[1]);
                $i++;
                continue;
            }

            if (str_starts_with($trimmed, '//')) {
                $commentTitle = trim(substr($trimmed, 2));
                if ($commentTitle !== '') {
                    $pendingHeading = $commentTitle;
                }
                $i++;
                continue;
            }

            // Collect a contiguous non-empty chunk up to next blank line, // header, or fenced marker
            $chunkLines = [];
            while ($i < $lineCount) {
                $cur = $lines[$i];
                $curTrim = trim($cur);
                if (
                    $curTrim === ''
                    || str_starts_with($curTrim, '//')
                    || preg_match('/^__KQL_FENCED_BLOCK_\d+__$/', $curTrim) === 1
                ) {
                    break;
                }
                $chunkLines[] = rtrim($cur);
                $i++;
            }

            $chunk = trim(implode("\n", $chunkLines));
            if ($chunk !== '' && self::hasKqlSignal($chunk)) {
                $blocks[] = [
                    'title' => $pendingHeading,
                    'query' => $chunk,
                ];
                $pendingHeading = '';
            } elseif (! $isKqlNote) {
                $pendingHeading = '';
            }
        }

        return $blocks;
    }

    private static function looksLikeKqlNote(string $noteTitle, array $tags): bool
    {
        if (stripos($noteTitle, 'kql') !== false || stripos($noteTitle, 'sentinel') !== false) {
            return true;
        }

        foreach ($tags as $tag) {
            $t = strtolower((string) $tag);
            if (in_array($t, ['#kql', '#kusto', '#sentinel', '#microsoft-sentinel', '#defender', '#threat-hunting'], true)) {
                return true;
            }
        }

        return false;
    }

    private static function hasKqlSignal(string $chunk): bool
    {
        if (preg_match(self::KQL_PIPE_PATTERN, $chunk) === 1) {
            return true;
        }

        if (preg_match(self::KQL_STATEMENT_PATTERN, $chunk) === 1 && str_contains($chunk, '|')) {
            return true;
        }

        return false;
    }

    /**
     * Detect leading KQL table identifiers (e.g., IdentityLogonEvents, DeviceProcessEvents).
     *
     * @return list<string>
     */
    private static function detectTables(string $query): array
    {
        $tables = [];
        foreach (explode("\n", $query) as $line) {
            // Continuation arguments inside summarize/extend are indented or assign via '='
            if ($line === '' || preg_match('/^\s/', $line) === 1) {
                continue;
            }

            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '//') || str_starts_with($trimmed, '|')) {
                continue;
            }

            if (preg_match('/^([A-Za-z][A-Za-z0-9_]{2,})\s*(?:$|\|)/', $trimmed, $m)) {
                $ident = $m[1];
                if (! in_array(strtolower($ident), self::NON_TABLE_KEYWORDS, true)) {
                    $tables[] = $ident;
                }
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * Detect angle-bracket placeholders like <user_email> or <target_ip> for quick substitution.
     *
     * @return list<string>
     */
    private static function detectPlaceholders(string $query): array
    {
        if (preg_match_all('/<([A-Za-z][A-Za-z0-9_.-]{1,40})>/', $query, $matches) > 0) {
            return array_values(array_unique($matches[0]));
        }

        return [];
    }
}
