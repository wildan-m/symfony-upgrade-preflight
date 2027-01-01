<?php

declare(strict_types=1);

namespace Preflight\Tests;

use PHPUnit\Framework\TestCase;
use Preflight\BackupManifest;
use RuntimeException;

final class BackupManifestTest extends TestCase
{
    private string $workspace;

    protected function setUp(): void
    {
        $this->workspace = sys_get_temp_dir() . '/preflight-' . bin2hex(random_bytes(6));
        mkdir($this->workspace);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->workspace . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->workspace);
    }

    public function testVerifyPassesOnAnUntouchedSnapshot(): void
    {
        $path = $this->workspace . '/collections.sql';
        file_put_contents($path, 'CREATE TABLE object_record (id INT);');

        $manifests = new BackupManifest();
        $manifest = $manifests->build([$path], 'pre-upgrade');

        self::assertSame([], $manifests->verify($manifest));
    }

    public function testVerifyDetectsAnArtefactOfAnotherSize(): void
    {
        $path = $this->workspace . '/collections.sql';
        file_put_contents($path, 'CREATE TABLE object_record (id INT);');

        $manifests = new BackupManifest();
        $manifest = $manifests->build([$path], 'pre-upgrade');

        file_put_contents($path, 'CREATE TABLE object_record (id BIGINT);');

        $problems = $manifests->verify($manifest);

        self::assertCount(1, $problems);
        self::assertStringContainsString('size changed', $problems[0]);
    }

    public function testVerifyDetectsChangedContentOfTheSameSize(): void
    {
        $path = $this->workspace . '/collections.sql';
        file_put_contents($path, 'CREATE TABLE object_record (id INT);');

        $manifests = new BackupManifest();
        $manifest = $manifests->build([$path], 'pre-upgrade');

        file_put_contents($path, 'CREATE TABLE object_record (id BIT);');

        $problems = $manifests->verify($manifest);

        self::assertCount(1, $problems);
        self::assertStringContainsString('digest mismatch', $problems[0]);
    }

    public function testVerifyDetectsADeletedArtefact(): void
    {
        $path = $this->workspace . '/uploads.tar';
        file_put_contents($path, 'tar payload');

        $manifests = new BackupManifest();
        $manifest = $manifests->build([$path], 'pre-upgrade');

        unlink($path);

        self::assertStringContainsString('missing', $manifests->verify($manifest)[0]);
    }

    public function testBuildRefusesAnAbsentArtefact(): void
    {
        $this->expectException(RuntimeException::class);

        (new BackupManifest())->build([$this->workspace . '/never-written.sql'], 'pre-upgrade');
    }
}
