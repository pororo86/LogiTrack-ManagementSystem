<?php

namespace Tests\Feature\Infra;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class NoEnvOutsideConfigTest extends TestCase
{
    public function test_env_helper_is_only_called_inside_the_config_directory(): void
    {
        $violations = [];

        foreach (['app', 'bootstrap', 'routes', 'database', 'resources'] as $dir) {
            $path = base_path($dir);
            if (! is_dir($path)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }
                if (str_contains(str_replace('\\', '/', $file->getPathname()), 'bootstrap/cache/')) {
                    continue;
                }

                foreach ($this->envCalls((string) file_get_contents($file->getPathname())) as $line) {
                    $violations[] = ltrim(str_replace(base_path(), '', $file->getPathname()), '/\\').":{$line}";
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "env() hanya boleh di config/. Setelah config:cache, env() di tempat lain mengembalikan null.\nPakai config('...') dan pindahkan env() ke berkas config. Ditemukan di:\n".implode("\n", $violations)
        );
    }

    /** @return int[] nomor baris pemanggilan env(...) yang sebenarnya (bukan komentar, bukan ->env() atau ::env()) */
    private function envCalls(string $code): array
    {
        $tokens = array_values(array_filter(
            token_get_all($code),
            fn ($t) => ! (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))
        ));

        $lines = [];

        foreach ($tokens as $i => $token) {
            if (! is_array($token)) {
                continue;
            }

            $isEnvName = ($token[0] === T_STRING && strtolower($token[1]) === 'env')
                || ($token[0] === T_NAME_FULLY_QUALIFIED && strtolower($token[1]) === '\\env');

            if (! $isEnvName) {
                continue;
            }

            $next = $tokens[$i + 1] ?? null;
            $previous = $tokens[$i - 1] ?? null;
            $previousType = is_array($previous) ? $previous[0] : $previous;

            if ($next === '(' && ! in_array($previousType, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                $lines[] = $token[2];
            }
        }

        return $lines;
    }
}