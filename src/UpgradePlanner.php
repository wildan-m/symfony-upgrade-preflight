<?php

declare(strict_types=1);

namespace Preflight;

use Preflight\Model\Finding;
use Preflight\Model\InstalledPackage;

/**
 * Turns the audit into an ordered set of steps someone can actually execute during a
 * maintenance window, with the irreversible ones fenced off behind the reversible ones.
 */
final class UpgradePlanner
{
    /**
     * @param InstalledPackage[] $packages
     * @param Finding[]          $findings
     *
     * @return array<int, array{stage: string, action: string, reversible: bool, notes: string}>
     */
    public function plan(array $packages, array $findings, string $frameworkPackage, string $targetVersion): array
    {
        $blockers = array_values(array_filter(
            $findings,
            static fn (Finding $f): bool => $f->severity === Finding::SEVERITY_BLOCKER,
        ));

        $extensions = array_values(array_filter(
            $packages,
            static fn (InstalledPackage $p): bool => $p->isExtension() && !$p->devOnly,
        ));

        $steps = [];

        $steps[] = [
            'stage' => 'preparation',
            'action' => 'Snapshot the database and the application directory, then verify the restore path',
            'reversible' => true,
            'notes' => 'A snapshot nobody has restored is not a snapshot. Restore it into the staging database once before touching production.',
        ];

        $steps[] = [
            'stage' => 'preparation',
            'action' => 'Record the current schema version and the list of enabled extensions',
            'reversible' => true,
            'notes' => sprintf('%d extension packages are installed and will need re-verification after the upgrade.', count($extensions)),
        ];

        if ($blockers !== []) {
            $steps[] = [
                'stage' => 'preparation',
                'action' => sprintf('Resolve %d blocking constraint(s) before scheduling the window', count($blockers)),
                'reversible' => true,
                'notes' => implode('; ', array_map(static fn (Finding $f): string => $f->package, $blockers)),
            ];
        }

        $steps[] = [
            'stage' => 'staging',
            'action' => sprintf('Raise %s to %s and resolve dependencies with the lock file committed', $frameworkPackage, $targetVersion),
            'reversible' => true,
            'notes' => 'Run against a copy of production data so migration timings reflect the real row counts.',
        ];

        $steps[] = [
            'stage' => 'staging',
            'action' => 'Run schema migrations, rebuild the cache, and drain the message queue',
            'reversible' => false,
            'notes' => 'Migrations are the first irreversible step. Stop here and restore if anything in the previous stages was skipped.',
        ];

        $steps[] = [
            'stage' => 'staging',
            'action' => 'Exercise the critical paths and compare scheduled task registrations against the pre-upgrade list',
            'reversible' => true,
            'notes' => 'Scheduled tasks and queue consumers are the usual silent casualties of a version bump.',
        ];

        $steps[] = [
            'stage' => 'production',
            'action' => 'Repeat the staging sequence inside the maintenance window with the queue workers stopped',
            'reversible' => false,
            'notes' => 'Workers holding old class definitions will fail in confusing ways once the container is rebuilt.',
        ];

        $steps[] = [
            'stage' => 'production',
            'action' => 'Verify the storefront, the administration panel, and the log stream, then re-enable workers',
            'reversible' => true,
            'notes' => 'Watch the application log for one full scheduled-task cycle before declaring the window closed.',
        ];

        return $steps;
    }
}
