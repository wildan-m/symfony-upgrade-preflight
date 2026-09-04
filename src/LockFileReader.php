<?php

declare(strict_types=1);

namespace Preflight;

use Preflight\Model\InstalledPackage;
use RuntimeException;

/**
 * Reads composer.lock. The lock file is the only trustworthy record of what is actually
 * deployed: composer.json states intent, the lock states reality.
 */
final class LockFileReader
{
    /**
     * @return InstalledPackage[] Keyed by package name.
     */
    public function read(string $lockPath): array
    {
        if (!is_readable($lockPath)) {
            throw new RuntimeException(sprintf('Cannot read lock file at "%s".', $lockPath));
        }

        $decoded = json_decode((string) file_get_contents($lockPath), true, 512, JSON_THROW_ON_ERROR);

        if (!is_array($decoded)) {
            throw new RuntimeException(sprintf('Lock file "%s" is not a JSON object.', $lockPath));
        }

        $packages = [];

        foreach ($decoded['packages'] ?? [] as $entry) {
            $package = InstalledPackage::fromLockEntry($entry, devOnly: false);
            $packages[$package->name] = $package;
        }

        foreach ($decoded['packages-dev'] ?? [] as $entry) {
            $package = InstalledPackage::fromLockEntry($entry, devOnly: true);

            // A package present in both sections is a production package; do not downgrade it.
            $packages[$package->name] ??= $package;
        }

        ksort($packages);

        return $packages;
    }
}
