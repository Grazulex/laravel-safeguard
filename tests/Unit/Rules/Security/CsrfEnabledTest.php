<?php

declare(strict_types=1);

use Grazulex\LaravelSafeguard\Rules\Security\CsrfEnabled;
use Grazulex\LaravelSafeguard\SafeguardResult;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

final class CustomCsrfMiddlewareForTest extends VerifyCsrfToken {}

beforeEach(function () {
    $this->rule = new CsrfEnabled();
});

it('returns the correct id', function () {
    expect($this->rule->id())->toBe('csrf-enabled');
});

it('passes when the web group uses PreventRequestForgery (Laravel 13)', function () {
    Route::middlewareGroup('web', [PreventRequestForgery::class]);

    $result = $this->rule->check();

    expect($result)->toBeInstanceOf(SafeguardResult::class)
        ->and($result->passed())->toBeTrue();
})->skip(! class_exists(PreventRequestForgery::class), 'PreventRequestForgery only exists on Laravel 13+');

it('passes when the web group uses VerifyCsrfToken (Laravel 12)', function () {
    Route::middlewareGroup('web', [VerifyCsrfToken::class]);

    expect($this->rule->check()->passed())->toBeTrue();
});

it('passes when the web group uses a subclass of the CSRF middleware', function () {
    Route::middlewareGroup('web', [CustomCsrfMiddlewareForTest::class]);

    expect($this->rule->check()->passed())->toBeTrue();
});

it('passes when the web group uses the csrf alias', function () {
    Route::middlewareGroup('web', ['csrf']);

    expect($this->rule->check()->passed())->toBeTrue();
});

it('fails when the web group has no CSRF middleware', function () {
    Route::middlewareGroup('web', []);

    $result = $this->rule->check();

    expect($result->passed())->toBeFalse()
        ->and($result->message())->toContain('CSRF protection is disabled');
});

final class CsrfMiddlewareExceptingEverythingForTest extends VerifyCsrfToken
{
    protected $except = ['*'];
}

final class CsrfMiddlewareExceptingWebhooksForTest extends VerifyCsrfToken
{
    protected $except = ['webhooks/*'];
}

function csrfBaseMiddleware(): string
{
    return class_exists(PreventRequestForgery::class) ? PreventRequestForgery::class : VerifyCsrfToken::class;
}

function resetCsrfExclusions(): void
{
    (new ReflectionProperty(csrfBaseMiddleware(), 'neverVerify'))->setValue(null, []);
}

it('fails when every URI is excluded from CSRF verification', function (array $except) {
    Route::middlewareGroup('web', [VerifyCsrfToken::class]);
    csrfBaseMiddleware()::except($except);

    try {
        $result = $this->rule->check();
    } finally {
        resetCsrfExclusions();
    }

    expect($result->passed())->toBeFalse()
        ->and($result->severity())->toBe('error')
        ->and($result->message())->toContain('disabled for all routes')
        ->and($result->details()['excluded_uris'])->toBe($except);
})->with([
    'wildcard' => [['*']],
    'leading slash' => [['/*']],
    'full URL' => [['http*']],
    'application URL' => [['http://localhost/*']],
]);

it('fails when the CSRF middleware subclass excludes every URI', function () {
    Route::middlewareGroup('web', [CsrfMiddlewareExceptingEverythingForTest::class]);

    $result = $this->rule->check();

    expect($result->passed())->toBeFalse()
        ->and($result->details()['excluded_uris'])->toBe(['*']);
});

it('passes and lists the excluded URIs when only some URIs are excluded', function () {
    Route::middlewareGroup('web', [CsrfMiddlewareExceptingWebhooksForTest::class]);
    csrfBaseMiddleware()::except(['stripe/*', '/']);

    try {
        $result = $this->rule->check();
    } finally {
        resetCsrfExclusions();
    }

    expect($result->passed())->toBeTrue()
        ->and($result->details()['excluded_uris'])->toEqualCanonicalizing(['webhooks/*', 'stripe/*', '/']);
});
