<?php

declare(strict_types=1);

namespace Preflight\Model;

/**
 * One entry from composer.lock, reduced to the fields the audit actually needs.
 */
final class InstalledPackage
{
    /**
     * @param array<string, string> $requires        Package name => version constraint.
     * @param string[]              $replacedBy      Successor packages listed by an abandoned package.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $version,
        public readonly string $type,
        public readonly array $requires,
        public readonly bool $abandoned,
        public readonly array $replacedBy,
        public readonly bool $devOnly,
    ) {
    }

    /**
     * @param array<string, mixed> $raw A single element of composer.lock "packages" or "packages-dev".
     */
    public static function fromLockEntry(array $raw, bool $devOnly): self
    {
        $abandonedFlag = $raw['abandoned'] ?? false;
        $replacedBy = [];

        // Composer writes `"abandoned": true` or `"abandoned": "successor/package"`.
        if (is_string($abandonedFlag) && $abandonedFlag !== '') {
            $replacedBy[] = $abandonedFlag;
        }

        return new self(
            name: (string) $raw['name'],
            version: self::normalizeVersion((string) $raw['version']),
            type: (string) ($raw['type'] ?? 'library'),
            requires: array_map('strval', $raw['require'] ?? []),
            abandoned: $abandonedFlag !== false,
            replacedBy: $replacedBy,
            devOnly: $devOnly,
        );
    }

    /**
     * Returns the constraint this package declares against $dependency, or null when it
     * does not depend on it at all.
     */
    public function constraintFor(string $dependency): ?string
    {
        return $this->requires[$dependency] ?? null;
    }

    /**
     * Third-party code that ships behind a vendor's own release cadence. These are the
     * packages that decide whether an upgrade is possible at all, so they are reported
     * separately from plain libraries.
     */
    public function isExtension(): bool
    {
        return str_ends_with($this->type, '-bundle')
            || str_ends_with($this->type, '-plugin')
            || str_ends_with($this->type, '-theme');
    }

    /**
     * composer.lock keeps the leading "v" from the upstream tag; semver comparisons do not
     * want it, and neither does anything we print.
     */
    private static function normalizeVersion(string $version): string
    {
        return ltrim($version, 'vV');
    }
}
