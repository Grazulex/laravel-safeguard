<?php

declare(strict_types=1);

namespace Grazulex\LaravelSafeguard\Rules\Security;

use Grazulex\LaravelSafeguard\Rules\AbstractSafeguardRule;
use Grazulex\LaravelSafeguard\SafeguardResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class NoSecretsInCode extends AbstractSafeguardRule
{
    /**
     * Replacement of the secret values in the reported lines.
     */
    public const REDACTED = '[REDACTED]';

    public function id(): string
    {
        return 'no-secrets-in-code';
    }

    public function description(): string
    {
        return 'Scans codebase for potentially hardcoded secrets';
    }

    public function check(): SafeguardResult
    {
        $scanPaths = config('safeguard.scan_paths', []);
        $secretPatterns = config('safeguard.secret_patterns', []);
        $foundSecrets = [];
        $scannedPaths = [];

        foreach ($scanPaths as $path) {
            // Relative paths are relative to the project root, not to the current directory
            $path = $this->resolvePath((string) $path);

            // Skip directories that don't exist
            if (! is_dir($path)) {
                continue;
            }

            $scannedPaths[] = $path;

            $files = File::allFiles($path);

            foreach ($files as $file) {
                // Skip vendor directories in production
                if (! app()->environment('testing') && Str::contains($file->getPathname(), 'vendor/')) {
                    continue;
                }

                // Only check PHP files
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $content = File::get($file->getPathname());
                $lines = explode("\n", $content);

                foreach ($lines as $lineNumber => $line) {
                    $secretInfo = $this->lineContainsSecret($line, $secretPatterns);
                    if ($secretInfo !== []) {
                        $foundSecrets[] = [
                            'file' => $file->getRelativePathname(),
                            'line' => $lineNumber + 1,
                            'pattern' => $secretInfo['pattern'],
                            'content' => $secretInfo['content'],
                        ];
                    }
                }
            }
        }

        if ($foundSecrets !== []) {
            return SafeguardResult::critical(
                'Potential secrets found in code files',
                [
                    'findings' => $foundSecrets,
                    'recommendation' => 'Move secrets to environment variables and remove them from code',
                ]
            );
        }

        if ($scanPaths !== [] && $scannedPaths === []) {
            return SafeguardResult::warning(
                'None of the configured scan paths exist: no file was scanned for secrets',
                [
                    'scan_paths' => $scanPaths,
                    'recommendation' => 'Check safeguard.scan_paths (relative paths are resolved from the project root)',
                ]
            );
        }

        return SafeguardResult::pass(
            'No hardcoded secrets detected in codebase',
            [
                'scanned_paths' => $scanPaths,
                'patterns_checked' => $secretPatterns,
            ]
        );
    }

    public function appliesToEnvironment(string $environment): bool
    {
        return true;
    }

    public function severity(): string
    {
        return 'critical';
    }

    private function lineContainsSecret(string $line, array $patterns): array
    {
        $line = mb_trim($line);

        // Skip comments and empty lines
        if ($line === '' || $line === '0' || str_starts_with($line, '//') || str_starts_with($line, '#') || str_starts_with($line, '/*')) {
            return [];
        }

        foreach ($patterns as $pattern) {
            if (! is_string($pattern) || mb_trim($pattern) === '') {
                continue;
            }

            if (preg_match($this->secretRegex($pattern), $line) === 1) {
                return [
                    'pattern' => $pattern,
                    'content' => $this->redact($line, $patterns),
                ];
            }
        }

        return [];
    }

    /**
     * Regex matching a quoted literal assigned to a name that matches the pattern
     * (`$name = '...'`, `const NAME = '...'`).
     *
     * In a pattern, `*` stands for any identifier characters (`*_KEY` matches
     * `STRIPE_KEY`, `$aws_secret_key`...). Matching is case-insensitive.
     */
    private function secretRegex(string $pattern): string
    {
        $name = implode('[A-Za-z0-9_]*', array_map(
            fn (string $part): string => preg_quote($part, '/'),
            explode('*', mb_trim($pattern))
        ));

        return '/(\$?'.$name.'\s*=\s*)([\'"])([^\'"\s]+)([\'"])/i';
    }

    /**
     * Mask the secret values of a line: the finding locates the secret, the
     * reports (CLI, JSON, HTML, JUnit, SARIF, CI logs) must not copy it.
     */
    private function redact(string $line, array $patterns): string
    {
        foreach ($patterns as $pattern) {
            if (! is_string($pattern) || mb_trim($pattern) === '') {
                continue;
            }

            $line = preg_replace_callback(
                $this->secretRegex($pattern),
                fn (array $match): string => $match[1].$match[2].self::REDACTED.$match[4],
                $line
            ) ?? '';
        }

        return $line;
    }

    /**
     * Resolve a scan path: relative paths are relative to the project root.
     */
    private function resolvePath(string $path): string
    {
        if (str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('#^[A-Za-z]:[/\\\\]#', $path) === 1) {
            return $path;
        }

        return base_path($path);
    }
}
