<?php

declare(strict_types=1);

namespace Grazulex\LaravelSafeguard\Rules\Security;

use Grazulex\LaravelSafeguard\Rules\AbstractSafeguardRule;
use Grazulex\LaravelSafeguard\SafeguardResult;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionException;
use ReflectionProperty;

class CsrfEnabled extends AbstractSafeguardRule
{
    public function id(): string
    {
        return 'csrf-enabled';
    }

    public function description(): string
    {
        return 'Verifies that CSRF protection is enabled';
    }

    public function check(): SafeguardResult
    {
        $webMiddleware = $this->webMiddleware();

        $hasCsrf = in_array('csrf', $webMiddleware, true)
            || $this->hasCsrfMiddleware($webMiddleware);

        if (! $hasCsrf) {
            return SafeguardResult::fail(
                'CSRF protection is disabled',
                'error',
                [
                    'current_setting' => 'disabled',
                    'recommendation' => 'Enable CSRF protection in your application configuration',
                    'security_impact' => 'Without CSRF protection, your application is vulnerable to cross-site request forgery attacks',
                ]
            );
        }

        $excludedUris = $this->excludedUris($webMiddleware);
        $globalExclusions = array_values(array_filter($excludedUris, fn (string $uri): bool => $this->excludesEveryUri($uri)));

        if ($globalExclusions !== []) {
            return SafeguardResult::fail(
                'CSRF protection is disabled for all routes by its excluded URIs',
                'error',
                [
                    'current_setting' => 'excluded: '.implode(', ', $globalExclusions),
                    'excluded_uris' => $excludedUris,
                    'recommendation' => 'Only exclude the URIs that need it (e.g. "webhooks/*") from CSRF verification, never "*"',
                    'security_impact' => 'Without CSRF protection, your application is vulnerable to cross-site request forgery attacks',
                ]
            );
        }

        $details = ['csrf_status' => 'enabled'];

        if ($excludedUris !== []) {
            $details['excluded_uris'] = $excludedUris;
        }

        return SafeguardResult::pass('CSRF protection is properly enabled', $details);
    }

    public function appliesToEnvironment(string $environment): bool
    {
        return true;
    }

    public function severity(): string
    {
        return 'error';
    }

    /**
     * Resolve the "web" middleware group from the router, falling back to config.
     *
     * @return array<int, string>
     */
    private function webMiddleware(): array
    {
        $groups = app()->bound('router') ? app('router')->getMiddlewareGroups() : [];
        $web = $groups['web'] ?? config('app.middleware_groups.web', []);

        return array_values(array_filter($web, fn ($middleware): bool => is_string($middleware)));
    }

    /**
     * Laravel's CSRF middleware classes: PreventRequestForgery (Laravel 13+) and
     * VerifyCsrfToken (Laravel <= 12, kept as a deprecated alias in 13).
     *
     * @return array<int, class-string>
     */
    private function csrfMiddlewareClasses(): array
    {
        return array_values(array_filter([
            'Illuminate\Foundation\Http\Middleware\PreventRequestForgery',
            'Illuminate\Foundation\Http\Middleware\VerifyCsrfToken',
        ], 'class_exists'));
    }

    /**
     * Check whether the group contains Laravel's CSRF middleware or a subclass of it.
     */
    private function hasCsrfMiddleware(array $middleware): bool
    {
        $csrfClasses = $this->csrfMiddlewareClasses();

        foreach ($middleware as $middlewareClass) {
            if (in_array($middlewareClass, $csrfClasses, true)) {
                return true;
            }

            if (! class_exists($middlewareClass)) {
                continue;
            }

            try {
                $reflection = new ReflectionClass($middlewareClass);
                foreach ($csrfClasses as $csrfClass) {
                    if ($reflection->isSubclassOf($csrfClass)) {
                        return true;
                    }
                }
            } catch (ReflectionException) {
                continue;
            }
        }

        return false;
    }

    /**
     * URIs excluded from CSRF verification: the $except property of the CSRF
     * middleware classes of the group and the global exclusions registered
     * with validateCsrfTokens(except: ...) / preventRequestForgery(except: ...).
     *
     * @param  array<int, string>  $middleware
     * @return array<int, string>
     */
    private function excludedUris(array $middleware): array
    {
        $csrfClasses = $this->csrfMiddlewareClasses();
        $classes = $csrfClasses;

        foreach ($middleware as $middlewareClass) {
            if (! class_exists($middlewareClass)) {
                continue;
            }

            foreach ($csrfClasses as $csrfClass) {
                if (is_a($middlewareClass, $csrfClass, true)) {
                    $classes[] = $middlewareClass;
                    break;
                }
            }
        }

        $uris = [];

        foreach (array_unique($classes) as $class) {
            try {
                $reflection = new ReflectionClass($class);

                $except = $reflection->getDefaultProperties()['except'] ?? [];
                $uris = array_merge($uris, is_array($except) ? $except : []);

                if ($reflection->hasProperty('neverVerify')) {
                    $property = new ReflectionProperty($class, 'neverVerify');

                    if ($property->isStatic()) {
                        $neverVerify = $property->getValue();
                        $uris = array_merge($uris, is_array($neverVerify) ? $neverVerify : []);
                    }
                }
            } catch (ReflectionException) {
                continue;
            }
        }

        return array_values(array_unique(array_filter($uris, 'is_string')));
    }

    /**
     * Whether an excluded URI pattern matches any route, as the CSRF
     * middleware compares it to the path and to the full URL of the request.
     */
    private function excludesEveryUri(string $uri): bool
    {
        $pattern = $uri !== '/' ? mb_trim($uri, '/') : $uri;

        if ($pattern === '') {
            return false;
        }

        $hosts = ['https://safeguard.invalid'];
        $appUrl = config('app.url');

        if (is_string($appUrl) && $appUrl !== '') {
            $hosts[] = mb_rtrim($appUrl, '/');
        }

        foreach (['safeguard-csrf-probe', 'safeguard-csrf-probe/nested/path'] as $path) {
            if (Str::is($pattern, $path)) {
                return true;
            }

            foreach ($hosts as $host) {
                if (Str::is($pattern, $host.'/'.$path)) {
                    return true;
                }
            }
        }

        return false;
    }
}
