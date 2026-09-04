<?php

declare(strict_types=1);

namespace Preflight\Tests;

use PHPUnit\Framework\TestCase;
use Preflight\CompatibilityAuditor;
use Preflight\LockFileReader;
use Preflight\Model\Finding;

final class CompatibilityAuditorTest extends TestCase
{
    /**
     * @return \Preflight\Model\InstalledPackage[]
     */
    private function packages(): array
    {
        return (new LockFileReader())->read(__DIR__ . '/fixtures/composer.lock');
    }

    public function testCaretConstraintFollowsAMinorBump(): void
    {
        $findings = (new CompatibilityAuditor('symfony/framework-bundle', '6.4.11'))->audit($this->packages());

        self::assertSame(
            [],
            array_values(array_filter(
                $findings,
                static fn (Finding $f): bool => $f->package === 'meridian/conservation-bundle',
            )),
        );
    }

    public function testTildeConstraintBlocksAMinorBump(): void
    {
        $findings = (new CompatibilityAuditor('symfony/framework-bundle', '6.4.11'))->audit($this->packages());

        $blockers = array_values(array_filter(
            $findings,
            static fn (Finding $f): bool => $f->severity === Finding::SEVERITY_BLOCKER,
        ));

        self::assertCount(1, $blockers);
        self::assertSame('meridian/loans-bundle', $blockers[0]->package);
        self::assertStringContainsString('Extension does not allow', $blockers[0]->title);
    }

    public function testDevOnlyIncompatibilityIsNotABlocker(): void
    {
        $findings = (new CompatibilityAuditor('symfony/framework-bundle', '7.0.0'))->audit($this->packages());

        $devFinding = array_values(array_filter(
            $findings,
            static fn (Finding $f): bool => $f->package === 'meridian/fixture-toolkit',
        ));

        self::assertCount(1, $devFinding);
        self::assertSame(Finding::SEVERITY_WARNING, $devFinding[0]->severity);
    }

    public function testAbandonedPackagesAreReportedEvenWhenCompatible(): void
    {
        $findings = (new CompatibilityAuditor('symfony/framework-bundle', '6.4.11'))->audit($this->packages());

        $abandoned = array_values(array_filter(
            $findings,
            static fn (Finding $f): bool => $f->package === 'vendor/legacy-imagine',
        ));

        self::assertCount(1, $abandoned);
        self::assertStringContainsString('liip/imagine-bundle', $abandoned[0]->detail);
    }

    public function testBlockersSortAheadOfWarnings(): void
    {
        $findings = (new CompatibilityAuditor('symfony/framework-bundle', '6.4.11'))->audit($this->packages());

        self::assertNotSame([], $findings);
        self::assertSame(Finding::SEVERITY_BLOCKER, $findings[0]->severity);
    }
}
