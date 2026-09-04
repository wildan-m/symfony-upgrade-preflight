<?php

declare(strict_types=1);

namespace Preflight\Report;

use Preflight\Model\Finding;

/**
 * Renders the same audit as a Markdown document, which is what gets attached to the
 * change request and read by whoever approves the maintenance window.
 */
final class MarkdownReport
{
    /**
     * @param Finding[]                                                                   $findings
     * @param array<int, array{stage: string, action: string, reversible: bool, notes: string}> $plan
     */
    public function render(array $findings, array $plan, string $frameworkPackage, string $from, string $target): string
    {
        $lines = [];
        $lines[] = sprintf('# Upgrade preflight: %s %s to %s', $frameworkPackage, $from, $target);
        $lines[] = '';
        $lines[] = sprintf('Generated %s', gmdate('Y-m-d H:i \U\T\C'));
        $lines[] = '';

        $counts = array_count_values(array_map(static fn (Finding $f): string => $f->severity, $findings));

        $lines[] = sprintf(
            'Blockers: %d, warnings: %d, notices: %d.',
            $counts[Finding::SEVERITY_BLOCKER] ?? 0,
            $counts[Finding::SEVERITY_WARNING] ?? 0,
            $counts[Finding::SEVERITY_NOTICE] ?? 0,
        );
        $lines[] = '';

        $lines[] = '## Findings';
        $lines[] = '';

        if ($findings === []) {
            $lines[] = 'No package refuses the target version and no advisory matches an installed release.';
            $lines[] = '';
        } else {
            $lines[] = '| Severity | Package | Finding | Next step |';
            $lines[] = '| --- | --- | --- | --- |';

            foreach ($findings as $finding) {
                $lines[] = sprintf(
                    '| %s | `%s` | %s | %s |',
                    $finding->severity,
                    $finding->package,
                    self::escapeCell($finding->title . '. ' . $finding->detail),
                    self::escapeCell($finding->remediation ?? '-'),
                );
            }

            $lines[] = '';
        }

        $lines[] = '## Sequence';
        $lines[] = '';

        foreach ($plan as $index => $step) {
            $lines[] = sprintf(
                '%d. **[%s]** %s%s',
                $index + 1,
                $step['stage'],
                $step['action'],
                $step['reversible'] ? '' : ' _(not reversible)_',
            );
            $lines[] = sprintf('   %s', $step['notes']);
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    private static function escapeCell(string $text): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], $text);
    }
}
