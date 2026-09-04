<?php

declare(strict_types=1);

namespace Preflight;

use Composer\Semver\Semver;
use Preflight\Model\Finding;
use Preflight\Model\InstalledPackage;
use RuntimeException;

/**
 * Matches installed versions against a local advisory database.
 *
 * The database is a plain JSON file so the audit can run on an air-gapped staging box
 * where the Packagist advisory endpoint is not reachable. Keep it refreshed from whatever
 * feed the site trusts; `advisories:refresh` is intentionally left to the operator.
 */
final class AdvisoryScanner
{
    /** @var array<string, array<int, array<string, string>>> */
    private array $advisories;

    /**
     * @param array<string, array<int, array<string, string>>> $advisories Package name => list of advisories.
     */
    public function __construct(array $advisories)
    {
        $this->advisories = $advisories;
    }

    public static function fromFile(string $path): self
    {
        if (!is_readable($path)) {
            throw new RuntimeException(sprintf('Cannot read advisory database at "%s".', $path));
        }

        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf('Advisory database "%s" is not a JSON object.', $path));
        }

        return new self($decoded['advisories'] ?? []);
    }

    /**
     * @param InstalledPackage[] $packages
     *
     * @return Finding[]
     */
    public function scan(array $packages): array
    {
        $findings = [];

        foreach ($packages as $package) {
            foreach ($this->advisories[$package->name] ?? [] as $advisory) {
                $affected = $advisory['affected_versions'] ?? '*';

                if (!Semver::satisfies($package->version, $affected)) {
                    continue;
                }

                $findings[] = $this->toFinding($package, $advisory);
            }
        }

        return Finding::sort($findings);
    }

    /**
     * @param array<string, string> $advisory
     */
    private function toFinding(InstalledPackage $package, array $advisory): Finding
    {
        $identifier = $advisory['cve'] ?? $advisory['id'] ?? 'unidentified advisory';
        $title = $advisory['title'] ?? 'Known vulnerability';
        $severity = strtolower($advisory['severity'] ?? 'medium');

        $detail = sprintf(
            '%s installed at %s is affected by %s (%s severity): %s',
            $package->name,
            $package->version,
            $identifier,
            $severity,
            $title,
        );

        $remediation = isset($advisory['patched_versions'])
            ? sprintf('Move to a release matching "%s".', $advisory['patched_versions'])
            : 'No patched release is recorded; check the vendor advisory directly.';

        // Critical and high advisories decide the maintenance window, so they outrank
        // everything else in the report. Lower ratings still get printed, just not first.
        return in_array($severity, ['critical', 'high'], true)
            ? Finding::blocker($package->name, $title, $detail, $remediation)
            : Finding::warning($package->name, $title, $detail, $remediation);
    }
}
