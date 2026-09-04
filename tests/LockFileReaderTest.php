<?php

declare(strict_types=1);

namespace Preflight\Tests;

use PHPUnit\Framework\TestCase;
use Preflight\LockFileReader;
use RuntimeException;

final class LockFileReaderTest extends TestCase
{
    public function testReadsProductionAndDevPackages(): void
    {
        $packages = (new LockFileReader())->read(__DIR__ . '/fixtures/composer.lock');

        self::assertArrayHasKey('symfony/framework-bundle', $packages);
        self::assertArrayHasKey('meridian/fixture-toolkit', $packages);
        self::assertFalse($packages['symfony/framework-bundle']->devOnly);
        self::assertTrue($packages['meridian/fixture-toolkit']->devOnly);
    }

    public function testStripsTheLeadingVersionPrefix(): void
    {
        $packages = (new LockFileReader())->read(__DIR__ . '/fixtures/composer.lock');

        self::assertSame('6.3.12', $packages['symfony/framework-bundle']->version);
    }

    public function testCarriesTheAbandonedSuccessor(): void
    {
        $packages = (new LockFileReader())->read(__DIR__ . '/fixtures/composer.lock');
        $abandoned = $packages['vendor/legacy-imagine'];

        self::assertTrue($abandoned->abandoned);
        self::assertSame(['liip/imagine-bundle'], $abandoned->replacedBy);
    }

    public function testRejectsAMissingLockFile(): void
    {
        $this->expectException(RuntimeException::class);

        (new LockFileReader())->read(__DIR__ . '/fixtures/absent.lock');
    }
}
