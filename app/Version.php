<?php

namespace App;

/**
 * The version of the running application.
 *
 * Release packages carry a VERSION file written by the release workflow.
 * A git checkout has none, so it reports `git describe` instead
 * (e.g. "v2.0.0-3-g8ba8009-dirty"); anything else is "dev".
 */
final class Version
{
    public const FILE = 'VERSION';

    public const UNKNOWN = 'dev';

    /** @var array<string, string> resolved versions per base path */
    private static array $cache = [];

    public static function current(?string $basePath = null): string
    {
        $basePath ??= dirname(__DIR__);

        return self::$cache[$basePath] ??= self::fromFile($basePath)
            ?? self::fromGit($basePath)
            ?? self::UNKNOWN;
    }

    private static function fromFile(string $basePath): ?string
    {
        $file = $basePath.'/'.self::FILE;
        if (! is_file($file)) {
            return null;
        }

        $version = trim((string) file_get_contents($file));

        return $version === '' ? null : $version;
    }

    private static function fromGit(string $basePath): ?string
    {
        if (! file_exists($basePath.'/.git') || ! function_exists('exec')) {
            return null;
        }

        $output = [];
        $exitCode = 1;
        @exec(
            'git -C '.escapeshellarg($basePath).' describe --tags --always --dirty 2>'.(PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'),
            $output,
            $exitCode,
        );

        $version = trim($output[0] ?? '');

        return $exitCode === 0 && $version !== '' ? $version : null;
    }
}
