<?php

declare(strict_types=1);

namespace Preflight\Model;

/**
 * A single thing a human has to decide about before the upgrade window opens.
 */
final class Finding
{
    public const SEVERITY_BLOCKER = 'blocker';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_NOTICE = 'notice';

    private const SEVERITY_ORDER = [
        self::SEVERITY_BLOCKER => 0,
        self::SEVERITY_WARNING => 1,
        self::SEVERITY_NOTICE => 2,
    ];

    public function __construct(
        public readonly string $severity,
        public readonly string $package,
        public readonly string $title,
        public readonly string $detail,
        public readonly ?string $remediation = null,
    ) {
    }

    public static function blocker(string $package, string $title, string $detail, ?string $remediation = null): self
    {
        return new self(self::SEVERITY_BLOCKER, $package, $title, $detail, $remediation);
    }

    public static function warning(string $package, string $title, string $detail, ?string $remediation = null): self
    {
        return new self(self::SEVERITY_WARNING, $package, $title, $detail, $remediation);
    }

    public static function notice(string $package, string $title, string $detail, ?string $remediation = null): self
    {
        return new self(self::SEVERITY_NOTICE, $package, $title, $detail, $remediation);
    }

    public function rank(): int
    {
        return self::SEVERITY_ORDER[$this->severity] ?? 99;
    }

    /**
     * @param Finding[] $findings
     *
     * @return Finding[] Blockers first, then warnings, then notices; stable by package name inside a severity.
     */
    public static function sort(array $findings): array
    {
        usort(
            $findings,
            static fn (Finding $a, Finding $b): int => [$a->rank(), $a->package] <=> [$b->rank(), $b->package],
        );

        return $findings;
    }
}
