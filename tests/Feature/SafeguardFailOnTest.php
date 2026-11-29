<?php

declare(strict_types=1);

use Grazulex\LaravelSafeguard\Console\Commands\SafeguardCheckCommand;
use Grazulex\LaravelSafeguard\Contracts\SafeguardRule;
use Grazulex\LaravelSafeguard\Rules\AbstractSafeguardRule;
use Grazulex\LaravelSafeguard\SafeguardResult;
use Grazulex\LaravelSafeguard\Services\SafeguardManager;
use Illuminate\Support\Facades\Artisan;

function failOnFixtureRule(string $id, SafeguardResult $result): SafeguardRule
{
    return new class($id, $result) extends AbstractSafeguardRule
    {
        public function __construct(private readonly string $ruleId, private readonly SafeguardResult $result) {}

        public function id(): string
        {
            return $this->ruleId;
        }

        public function description(): string
        {
            return 'Fail-on fixture '.$this->ruleId;
        }

        public function check(): SafeguardResult
        {
            return $this->result;
        }

        public function appliesToEnvironment(string $environment): bool
        {
            return true;
        }

        public function severity(): string
        {
            return $this->result->severity();
        }
    };
}

/**
 * Enable only the given fixture rules (id => result).
 *
 * @param  array<string, SafeguardResult>  $rules
 */
function useFailOnFixtures(array $rules): void
{
    $manager = app(SafeguardManager::class);

    foreach ($rules as $id => $result) {
        $manager->registerRule(failOnFixtureRule($id, $result));
    }

    $manager->resetBaseline();

    config([
        'safeguard.rules' => array_fill_keys(array_keys($rules), true),
        'safeguard.baseline' => ['enabled' => false],
    ]);
}

it('fails on a warning with --fail-on=warning', function () {
    useFailOnFixtures([
        'fo-pass' => SafeguardResult::pass('All good'),
        'fo-warning' => SafeguardResult::warning('Just a warning'),
    ]);

    $this->artisan(SafeguardCheckCommand::class, ['--fail-on' => 'warning'])
        ->expectsOutputToContain('Just a warning')
        ->assertExitCode(1);

    $this->artisan(SafeguardCheckCommand::class, ['--ci' => true, '--fail-on' => 'warning'])
        ->expectsOutputToContain('[FAIL] fo-warning: Just a warning')
        ->assertExitCode(1);
});

it('keeps warnings non-blocking without --fail-on', function () {
    useFailOnFixtures([
        'fo-warning' => SafeguardResult::warning('Just a warning'),
    ]);

    $this->artisan(SafeguardCheckCommand::class, ['--ci' => true])->assertExitCode(0);
    $this->artisan(SafeguardCheckCommand::class, ['--fail-on-error' => true])->assertExitCode(0);
    $this->artisan(SafeguardCheckCommand::class)->assertExitCode(0);

    expect(Artisan::call('safeguard:check', ['--format' => 'json']))->toBe(0);
});

it('does not fail on warnings with --fail-on=error', function () {
    useFailOnFixtures([
        'fo-warning' => SafeguardResult::warning('Just a warning'),
    ]);

    $this->artisan(SafeguardCheckCommand::class, ['--fail-on' => 'error'])->assertExitCode(0);
});

it('fails on errors and critical issues with --fail-on=error', function (SafeguardResult $result) {
    useFailOnFixtures(['fo-failing' => $result]);

    $this->artisan(SafeguardCheckCommand::class, ['--fail-on' => 'error'])->assertExitCode(1);
})->with([
    'error' => fn () => SafeguardResult::fail('An error'),
    'critical' => fn () => SafeguardResult::critical('A critical issue'),
    'custom severity' => fn () => SafeguardResult::fail('A custom issue', 'high'),
]);

it('only fails on critical issues with --fail-on=critical', function () {
    useFailOnFixtures([
        'fo-warning' => SafeguardResult::warning('Just a warning'),
        'fo-error' => SafeguardResult::fail('An error'),
    ]);

    // --fail-on overrides the default error threshold of --ci and of the report formats
    $this->artisan(SafeguardCheckCommand::class, ['--ci' => true, '--fail-on' => 'critical'])->assertExitCode(0);
    $this->artisan(SafeguardCheckCommand::class, ['--fail-on-error' => true, '--fail-on' => 'critical'])->assertExitCode(0);

    expect(Artisan::call('safeguard:check', ['--format' => 'json', '--fail-on' => 'critical']))->toBe(0)
        ->and(Artisan::call('safeguard:check', ['--format' => 'json']))->toBe(1);
});

it('fails on a critical issue with --fail-on=critical', function () {
    useFailOnFixtures([
        'fo-critical' => SafeguardResult::critical('A critical issue'),
    ]);

    $this->artisan(SafeguardCheckCommand::class, ['--fail-on' => 'critical'])->assertExitCode(1);
});

it('applies --fail-on to the report formats', function (string $format) {
    useFailOnFixtures([
        'fo-warning' => SafeguardResult::warning('Just a warning'),
    ]);

    expect(Artisan::call('safeguard:check', ['--format' => $format]))->toBe(0)
        ->and(Artisan::call('safeguard:check', ['--format' => $format, '--fail-on' => 'warning']))->toBe(1);
})->with(['json', 'junit', 'html', 'sarif']);

it('accepts the --fail-on value in any case', function () {
    useFailOnFixtures([
        'fo-warning' => SafeguardResult::warning('Just a warning'),
    ]);

    $this->artisan(SafeguardCheckCommand::class, ['--fail-on' => 'WARNING'])->assertExitCode(1);
});

it('does not count findings accepted in the baseline', function () {
    useFailOnFixtures([
        'fo-warning' => SafeguardResult::warning('Just a warning'),
    ]);

    $baselinePath = sys_get_temp_dir().'/safeguard-fail-on-'.uniqid().'.json';
    file_put_contents($baselinePath, json_encode(['accepted' => [
        ['rule' => 'fo-warning', 'reason' => 'Accepted', 'expires' => now()->addYear()->format('Y-m-d')],
    ]]));

    try {
        $this->artisan(SafeguardCheckCommand::class, ['--ci' => true, '--fail-on' => 'warning', '--baseline' => $baselinePath])
            ->expectsOutputToContain('[ACCEPTED] fo-warning')
            ->assertExitCode(0);
    } finally {
        @unlink($baselinePath);
    }
});

it('rejects an invalid --fail-on value', function (string $value) {
    useFailOnFixtures([
        'fo-pass' => SafeguardResult::pass('All good'),
    ]);

    $this->artisan(SafeguardCheckCommand::class, ['--fail-on' => $value])
        ->expectsOutputToContain('Invalid --fail-on value')
        ->assertExitCode(1);
})->with(['info', 'fatal', '']);
