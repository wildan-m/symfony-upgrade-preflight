<?php

declare(strict_types=1);

namespace Preflight\Command;

use Preflight\AdvisoryScanner;
use Preflight\CompatibilityAuditor;
use Preflight\LockFileReader;
use Preflight\Model\Finding;
use Preflight\Report\ConsoleReport;
use Preflight\Report\MarkdownReport;
use Preflight\UpgradePlanner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Yaml;

#[AsCommand(
    name: 'audit',
    description: 'Audit an installed application against a target framework version',
)]
final class AuditCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('project', null, InputOption::VALUE_REQUIRED, 'Path to the application root', getcwd())
            ->addOption('profile', null, InputOption::VALUE_REQUIRED, 'Path to the profile file', 'config/collections-intranet.yaml')
            ->addOption('target', null, InputOption::VALUE_REQUIRED, 'Override the target version from the profile')
            ->addOption('markdown', null, InputOption::VALUE_REQUIRED, 'Write the report to this Markdown file as well');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $projectRoot = rtrim((string) $input->getOption('project'), '/');
        $profile = Yaml::parseFile((string) $input->getOption('profile'));

        $frameworkPackage = (string) $profile['framework']['package'];
        $target = (string) ($input->getOption('target') ?? $profile['framework']['target']);

        $packages = (new LockFileReader())->read($projectRoot . '/composer.lock');

        if (!isset($packages[$frameworkPackage])) {
            $output->writeln(sprintf('<fg=red>%s is not present in the lock file.</>', $frameworkPackage));

            return Command::FAILURE;
        }

        $installedFrameworkVersion = $packages[$frameworkPackage]->version;

        $auditor = new CompatibilityAuditor($frameworkPackage, $target);
        $findings = $auditor->audit($packages);

        $advisoryPath = $profile['advisories']['database'] ?? null;

        if (is_string($advisoryPath)) {
            $findings = array_merge($findings, AdvisoryScanner::fromFile($advisoryPath)->scan($packages));
        }

        $findings = Finding::sort($findings);

        $plan = (new UpgradePlanner())->plan($packages, $findings, $frameworkPackage, $target);

        (new ConsoleReport())->render($output, $findings, $plan, $target);

        $markdownPath = $input->getOption('markdown');

        if (is_string($markdownPath)) {
            file_put_contents(
                $markdownPath,
                (new MarkdownReport())->render($findings, $plan, $frameworkPackage, $installedFrameworkVersion, $target),
            );

            $output->writeln(sprintf('<fg=gray>Report written to %s</>', $markdownPath));
        }

        $hasBlocker = array_filter($findings, static fn (Finding $f): bool => $f->severity === Finding::SEVERITY_BLOCKER) !== [];

        // A non-zero exit is what lets this run in a pipeline gate rather than as a report
        // somebody has to remember to read.
        return $hasBlocker ? Command::FAILURE : Command::SUCCESS;
    }
}
