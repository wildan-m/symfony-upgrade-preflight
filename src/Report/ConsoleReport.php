<?php

declare(strict_types=1);

namespace Preflight\Report;

use Preflight\Model\Finding;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints the audit to a terminal, loudest finding first.
 */
final class ConsoleReport
{
    private const TAGS = [
        Finding::SEVERITY_BLOCKER => 'fg=red;options=bold',
        Finding::SEVERITY_WARNING => 'fg=yellow',
        Finding::SEVERITY_NOTICE => 'fg=cyan',
    ];

    /**
     * @param Finding[]                                                                   $findings
     * @param array<int, array{stage: string, action: string, reversible: bool, notes: string}> $plan
     */
    public function render(OutputInterface $output, array $findings, array $plan, string $target): void
    {
        $output->writeln(sprintf('<options=bold>Upgrade preflight -> %s</>', $target));
        $output->writeln('');

        if ($findings === []) {
            $output->writeln('<fg=green>Nothing blocks the target version.</>');
        }

        foreach ($findings as $finding) {
            $tag = self::TAGS[$finding->severity] ?? 'fg=default';

            $output->writeln(sprintf('<%s>[%s]</> %s', $tag, strtoupper($finding->severity), $finding->package));
            $output->writeln(sprintf('    %s', $finding->title));
            $output->writeln(sprintf('    %s', $finding->detail));

            if ($finding->remediation !== null) {
                $output->writeln(sprintf('    <fg=gray>-> %s</>', $finding->remediation));
            }

            $output->writeln('');
        }

        $output->writeln('<options=bold>Planned sequence</>');

        foreach ($plan as $index => $step) {
            $marker = $step['reversible'] ? ' ' : '!';

            $output->writeln(sprintf(
                ' %s %2d. [%s] %s',
                $marker,
                $index + 1,
                $step['stage'],
                $step['action'],
            ));
            $output->writeln(sprintf('        <fg=gray>%s</>', $step['notes']));
        }

        $output->writeln('');
        $output->writeln('<fg=gray>Steps marked with ! cannot be undone without restoring the snapshot.</>');
    }
}
