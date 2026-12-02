<?php

declare(strict_types=1);

use Grazulex\LaravelSafeguard\Rules\Environment\AppDebugFalseInProduction;

afterEach(function () {
    app()->instance('env', 'testing');
});

it('reports APP_DEBUG=true as critical in production environments', function (string $environment) {
    app()->instance('env', $environment);
    config(['app.debug' => true]);

    $result = (new AppDebugFalseInProduction())->check();

    expect($result->passed())->toBeFalse()
        ->and($result->severity())->toBe('critical');
})->with(['production', 'prod']);

it('reports APP_DEBUG=true as a warning in staging', function () {
    app()->instance('env', 'staging');
    config(['app.debug' => true]);

    $result = (new AppDebugFalseInProduction())->check();

    expect($result->passed())->toBeFalse()
        ->and($result->severity())->toBe('warning');
});

it('passes when APP_DEBUG is false in production', function () {
    app()->instance('env', 'production');
    config(['app.debug' => false]);

    expect((new AppDebugFalseInProduction())->check()->passed())->toBeTrue();
});
