<?php

declare(strict_types=1);

namespace Preflight\Command;

use Preflight\BackupManifest;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'snapshot:manifest',
    description: 'Record or verify the digests of a pre-upgrade snapshot',
)]
final class SnapshotCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('mode', InputArgument::REQUIRED, 'Either "build" or "verify"')
            ->addOption('manifest', null, InputOption::VALUE_REQUIRED, 'Manifest file to write or read', 'snapshot-manifest.json')
            ->addOption('label', null, InputOption::VALUE_REQUIRED, 'Label stored with a new manifest', 'pre-upgrade')
            ->addOption('artefact', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Snapshot file to record (repeatable)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $manifests = new BackupManifest();
        $manifestPath = (string) $input->getOption('manifest');

        if ($input->getArgument('mode') === 'build') {
            $manifest = $manifests->build((array) $input->getOption('artefact'), (string) $input->getOption('label'));

            file_put_contents($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            $output->writeln(sprintf('<fg=green>Recorded %d artefact(s) in %s.</>', count($manifest['artefacts']), $manifestPath));

            return Command::SUCCESS;
        }

        $manifest = json_decode((string) file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
        $problems = $manifests->verify($manifest);

        if ($problems === []) {
            $output->writeln('<fg=green>Snapshot matches the manifest.</>');

            return Command::SUCCESS;
        }

        foreach ($problems as $problem) {
            $output->writeln(sprintf('<fg=red>%s</>', $problem));
        }

        return Command::FAILURE;
    }
}
