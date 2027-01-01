<?php

declare(strict_types=1);

namespace Preflight;

use RuntimeException;

/**
 * Builds and verifies the manifest that accompanies a pre-upgrade snapshot.
 *
 * The manifest exists so that "we have a backup" can be checked rather than believed:
 * every artefact carries a size and a SHA-256 digest recorded at creation time.
 */
final class BackupManifest
{
    /**
     * @param string[] $artefacts Absolute paths to the files that make up the snapshot.
     *
     * @return array<string, mixed>
     */
    public function build(array $artefacts, string $label): array
    {
        $entries = [];

        foreach ($artefacts as $path) {
            if (!is_file($path)) {
                throw new RuntimeException(sprintf('Backup artefact "%s" does not exist.', $path));
            }

            $digest = hash_file('sha256', $path);

            if ($digest === false) {
                throw new RuntimeException(sprintf('Could not hash backup artefact "%s".', $path));
            }

            $entries[] = [
                'path' => $path,
                'bytes' => filesize($path),
                'sha256' => $digest,
            ];
        }

        return [
            'label' => $label,
            'created_at' => gmdate('c'),
            'artefacts' => $entries,
        ];
    }

    /**
     * Re-hashes every artefact and reports the ones that no longer match the manifest.
     *
     * @param array<string, mixed> $manifest
     *
     * @return string[] Human-readable problems; an empty array means the snapshot is intact.
     */
    public function verify(array $manifest): array
    {
        $problems = [];

        foreach ($manifest['artefacts'] ?? [] as $entry) {
            $path = (string) ($entry['path'] ?? '');

            // PHP remembers a file's size. Forget it, or a file that changed during this run looks untouched.
            clearstatcache(true, $path);

            if (!is_file($path)) {
                $problems[] = sprintf('missing: %s', $path);
                continue;
            }

            if ((int) ($entry['bytes'] ?? -1) !== filesize($path)) {
                $problems[] = sprintf('size changed: %s', $path);
                continue;
            }

            if (hash_file('sha256', $path) !== ($entry['sha256'] ?? '')) {
                $problems[] = sprintf('digest mismatch: %s', $path);
            }
        }

        return $problems;
    }
}
