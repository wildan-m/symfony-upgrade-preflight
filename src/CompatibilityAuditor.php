<?php

declare(strict_types=1);

namespace Preflight;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Preflight\Model\Finding;
use Preflight\Model\InstalledPackage;
use UnexpectedValueException;

/**
 * Decides, per installed package, whether it can follow the framework to the target version.
 *
 * The question this answers is not "is there a newer release" but "does anything installed
 * refuse the version we are moving to". That distinction is what turns a two-hour upgrade
 * into a two-day one when it is skipped.
 */
final class CompatibilityAuditor
{
    private VersionParser $parser;

    /**
     * @param string $frameworkPackage The package whose version everything else is measured against.
     */
    public function __construct(
        private readonly string $frameworkPackage,
        private readonly string $targetVersion,
    ) {
        $this->parser = new VersionParser();
    }

    /**
     * @param InstalledPackage[] $packages
     *
     * @return Finding[]
     */
    public function audit(array $packages): array
    {
        $findings = [];

        foreach ($packages as $package) {
            if ($package->name === $this->frameworkPackage) {
                continue;
            }

            $constraint = $package->constraintFor($this->frameworkPackage);

            if ($constraint !== null) {
                $findings = array_merge($findings, $this->auditConstraint($package, $constraint));
            }

            if ($package->abandoned) {
                $findings[] = $this->abandonedFinding($package);
            }
        }

        return Finding::sort($findings);
    }

    /**
     * @return Finding[]
     */
    private function auditConstraint(InstalledPackage $package, string $constraint): array
    {
        try {
            $satisfied = Semver::satisfies($this->targetVersion, $constraint);
        } catch (UnexpectedValueException $e) {
            // A constraint Composer itself would reject: report it rather than guessing.
            return [Finding::warning(
                $package->name,
                'Unparseable version constraint',
                sprintf('Constraint "%s" on %s could not be parsed: %s', $constraint, $this->frameworkPackage, $e->getMessage()),
                'Inspect the package manifest by hand before planning the upgrade.',
            )];
        }

        if ($satisfied) {
            return [];
        }

        // A dev-only package that blocks the upgrade is real, but it never reaches production,
        // so it must not stop the release; it is downgraded to a warning.
        if ($package->devOnly) {
            return [Finding::warning(
                $package->name,
                'Development dependency does not allow the target version',
                sprintf('Requires %s "%s"; target is %s.', $this->frameworkPackage, $constraint, $this->targetVersion),
                'Update or drop the package from require-dev before running the test suite on the target version.',
            )];
        }

        $title = $package->isExtension()
            ? 'Extension does not allow the target version'
            : 'Dependency does not allow the target version';

        return [Finding::blocker(
            $package->name,
            $title,
            sprintf('Requires %s "%s"; target is %s.', $this->frameworkPackage, $constraint, $this->targetVersion),
            'Check the vendor for a release that widens the constraint, or pin the framework below the target.',
        )];
    }

    private function abandonedFinding(InstalledPackage $package): Finding
    {
        $successors = $package->replacedBy;

        $detail = $successors === []
            ? 'Marked abandoned upstream with no stated successor.'
            : sprintf('Marked abandoned upstream; upstream suggests %s.', implode(', ', $successors));

        return Finding::warning(
            $package->name,
            'Abandoned package',
            $detail,
            'Abandoned packages stop receiving security releases. Schedule a replacement even if the upgrade succeeds without one.',
        );
    }

    /**
     * Normalizes a version the same way Composer does, so callers can compare user input
     * against lock file values without tripping over "v6.4" style tags.
     */
    public function normalize(string $version): string
    {
        return $this->parser->normalize($version);
    }
}
