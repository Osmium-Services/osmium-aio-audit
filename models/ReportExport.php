<?php

declare(strict_types=1);

namespace Osmium\Services\AioAudit\Models;

/**
 * One run as a Markdown file: the score, then the fixes from Critical down, each with how to fix it and every affected
 * page. Written for a person and for an assistant that is asked to suggest or make the fixes. Pure: takes arrays.
 */
class ReportExport
{
    private const MAX_PAGES_PER_CHECK = 200;

    /**
     * @param array<string, mixed> $run a finished run row
     * @param array<int, array{check_key: string, severity: string, page_url: ?string, detail: ?string}> $findings ordered most serious first
     */
    public static function markdown(array $run, array $findings, string $siteUrl): string
    {
        $counts = AioAuditReport::severityCounts($findings);
        $score = $run['score'] === null ? null : (int) $run['score'];
        $rating = Scoring::rating($score, $counts['critical'], $counts['high']);
        $lines = [
            '# AI visibility audit: ' . $siteUrl,
            '',
            'Run ' . (int) $run['id'] . ' on ' . \date('d M Y H:i', (int) \strtotime((string) $run['started_at'])) . '. '
                . (int) $run['pages_checked'] . ' pages checked. Site score: ' . ($score === null ? 'n/a' : $score . '/100 (' . $rating . ')') . '.',
            '',
            'Fix in the order below, Critical first. A blocked AI crawler can be deliberate, so check that it is unintended before changing it. Page paths are relative to the site.',
            '',
            '| Priority | Findings |',
            '|---|---|',
        ];
        foreach ($counts as $severity => $count) {
            $lines[] = '| ' . \ucfirst($severity) . ' | ' . $count . ' |';
        }

        $summary = CheckSummary::rows($findings, CheckSummary::decode($run['coverage'] ?? null));

        return \implode("\n", [...$lines, '', ...self::checkedTable($summary), '', ...self::sections($findings)]) . "\n";
    }

    /**
     * @param array<int, array<string, mixed>> $summary from CheckSummary::rows()
     * @return string[]
     */
    private static function checkedTable(array $summary): array
    {
        $lines = ['## What was checked', '', '| Check | Result | Detail |', '|---|---|---|'];
        foreach ($summary as $row) {
            $lines[] = '| ' . $row['label'] . ' | ' . $row['statusLabel'] . ' | ' . \str_replace('|', '/', (string) $row['detail']) . ' |';
        }

        return $lines;
    }

    /**
     * @return string[]
     * @param array<int, array<string, mixed>> $findings
     */
    private static function sections(array $findings): array
    {
        $byCheck = [];
        foreach ($findings as $finding) {
            $byCheck[$finding['check_key']][] = $finding;
        }

        if ($byCheck === []) return ['Nothing to fix.'];

        $lines = [];
        $currentSeverity = '';
        foreach ($byCheck as $checkKey => $items) {
            $check = Checks::CATALOGUE[$checkKey];
            if ($check['severity'] !== $currentSeverity) {
                $currentSeverity = $check['severity'];
                $lines[] = '## ' . \ucfirst($currentSeverity);
                $lines[] = '';
            }
            $lines = [...$lines, ...self::checkSection($check, $items)];
        }

        return $lines;
    }

    /**
     * @return string[]
     * @param array<string, mixed> $check
     * @param list<array<string, mixed>> $items
     */
    private static function checkSection(array $check, array $items): array
    {
        $lines = ['### ' . $check['label'] . ' (' . \count($items) . ')', '', '**' . $check['group'] . '.** ' . $check['fix'], ''];

        foreach (\array_slice($items, 0, self::MAX_PAGES_PER_CHECK) as $item) {
            $page = $item['page_url'] === null ? 'Whole site' : '`' . $item['page_url'] . '`';
            $lines[] = '- ' . $page . ($item['detail'] === null || $item['detail'] === '' ? '' : ' - ' . $item['detail']);
        }

        $extra = \count($items) - self::MAX_PAGES_PER_CHECK;
        if ($extra > 0) $lines[] = "- ...and {$extra} more";

        return [...$lines, ''];
    }
}
