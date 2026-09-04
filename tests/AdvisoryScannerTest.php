<?php

declare(strict_types=1);

namespace Preflight\Tests;

use PHPUnit\Framework\TestCase;
use Preflight\AdvisoryScanner;
use Preflight\LockFileReader;
use Preflight\Model\Finding;

final class AdvisoryScannerTest extends TestCase
{
    public function testMatchesAffectedRangesAndRatesThem(): void
    {
        $packages = (new LockFileReader())->read(__DIR__ . '/fixtures/composer.lock');
        $findings = AdvisoryScanner::fromFile(__DIR__ . '/../config/advisories.json')->scan($packages);

        $byPackage = [];

        foreach ($findings as $finding) {
            $byPackage[$finding->package] = $finding;
        }

        // twig 3.10.2 falls inside >=3.0.0,<3.11.1 and the advisory is rated high.
        self::assertArrayHasKey('twig/twig', $byPackage);
        self::assertSame(Finding::SEVERITY_BLOCKER, $byPackage['twig/twig']->severity);

        // flysystem 3.28.0 falls inside <3.29.1 and the advisory is rated critical.
        self::assertArrayHasKey('league/flysystem', $byPackage);
        self::assertSame(Finding::SEVERITY_BLOCKER, $byPackage['league/flysystem']->severity);

        // symfony/http-kernel is not installed in the fixture, so nothing should match it.
        self::assertArrayNotHasKey('symfony/http-kernel', $byPackage);
    }

    public function testPatchedVersionIsQuotedInTheRemediation(): void
    {
        $packages = (new LockFileReader())->read(__DIR__ . '/fixtures/composer.lock');
        $findings = AdvisoryScanner::fromFile(__DIR__ . '/../config/advisories.json')->scan($packages);

        $twig = array_values(array_filter(
            $findings,
            static fn (Finding $f): bool => $f->package === 'twig/twig',
        ))[0];

        self::assertStringContainsString('>=3.11.1', (string) $twig->remediation);
    }
}
