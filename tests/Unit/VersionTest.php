<?php

namespace Tests\Unit;

use App\Version;
use PHPUnit\Framework\TestCase;

class VersionTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/rqtranslate-version-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir.'/'.Version::FILE);
        @rmdir($this->dir);
    }

    public function test_the_version_file_of_a_release_package_is_used(): void
    {
        file_put_contents($this->dir.'/'.Version::FILE, "2.1.0\n");

        $this->assertSame('2.1.0', Version::current($this->dir));
    }

    public function test_without_version_file_or_git_the_version_is_unknown(): void
    {
        $this->assertSame(Version::UNKNOWN, Version::current($this->dir));
    }

    public function test_an_empty_version_file_is_ignored(): void
    {
        file_put_contents($this->dir.'/'.Version::FILE, "  \n");

        $this->assertSame(Version::UNKNOWN, Version::current($this->dir));
    }
}
