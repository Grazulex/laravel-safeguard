<?php

declare(strict_types=1);

use Grazulex\LaravelSafeguard\Rules\Security\NoSecretsInCode;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->rule = new NoSecretsInCode();
    $this->testDir = base_path('test-files');
    File::ensureDirectoryExists($this->testDir);
});

afterEach(function () {
    if (File::exists($this->testDir)) {
        File::deleteDirectory($this->testDir);
    }
});

it('returns the correct id', function () {
    expect($this->rule->id())->toBe('no-secrets-in-code');
});

it('returns the correct description', function () {
    expect($this->rule->description())->toBe('Scans codebase for potentially hardcoded secrets');
});

it('passes when no secrets are found', function () {
    File::put($this->testDir.'/clean.php', '<?php echo "Hello World";');

    config(['safeguard.scan_paths' => [$this->testDir]]);
    config(['safeguard.secret_patterns' => ['password', 'api_key', 'token', 'secret']]);

    $result = $this->rule->check();

    expect($result->passed())->toBeTrue();
});

it('fails when potential secrets are found', function () {
    File::put($this->testDir.'/bad.php', '<?php $password = "secret123";');

    config(['safeguard.scan_paths' => [$this->testDir]]);
    config(['safeguard.secret_patterns' => ['password', 'api_key', 'token', 'secret']]);

    $result = $this->rule->check();

    expect($result->passed())->toBeFalse();
    expect($result->message())->toContain('Potential secrets found in code');
});

it('detects various secret patterns', function () {
    config(['safeguard.scan_paths' => [$this->testDir]]);
    config(['safeguard.secret_patterns' => ['password', 'api_key', 'token', 'secret']]);

    $secretPatterns = [
        'password = "secret"',
        'api_key = "abc123"',
        'token = "xyz789"',
        'secret = "hidden"',
    ];

    foreach ($secretPatterns as $pattern) {
        File::put($this->testDir.'/test.php', "<?php $pattern;");

        $result = $this->rule->check();

        expect($result->passed())->toBeFalse();
    }
});

it('applies to all environments', function () {
    expect($this->rule->appliesToEnvironment('local'))->toBeTrue();
    expect($this->rule->appliesToEnvironment('testing'))->toBeTrue();
    expect($this->rule->appliesToEnvironment('production'))->toBeTrue();
});

it('returns correct severity', function () {
    expect($this->rule->severity())->toBe('critical');
});

it('detects hardcoded secrets with the default wildcard patterns', function (string $code) {
    $defaults = require dirname(__DIR__, 3).'/src/Config/safeguard.php';

    File::put($this->testDir.'/secret.php', "<?php\n{$code}\n");

    config(['safeguard.scan_paths' => [$this->testDir]]);
    config(['safeguard.secret_patterns' => $defaults['secret_patterns']]);

    $result = $this->rule->check();

    expect($result->passed())->toBeFalse()
        ->and($result->details()['findings'])->toHaveCount(1);
})->with([
    'suffix pattern' => ['$STRIPE_SECRET = \'sk_live_51HqLyjWDarjtT1zdp7dc\';'],
    'lowercase variable' => ['$aws_secret_access_key = "wJalrXUtnFEMIK7MDENGbPxRfiCY";'],
    'class constant' => ['const API_TOKEN = \'ghp_0123456789abcdefghijklmnop\';'],
    'prefix pattern' => ['$mailgun_domain_key = \'key-3ax6xnjp29jd6fds4gc373sg\';'],
]);

it('treats * in a pattern as identifier characters, not as a literal asterisk', function () {
    File::put($this->testDir.'/clean.php', "<?php\n\$app_name = 'Laravel';\n\$keys = ['a'];\n");

    config(['safeguard.scan_paths' => [$this->testDir]]);
    config(['safeguard.secret_patterns' => ['*_KEY', '*_SECRET']]);

    expect($this->rule->check()->passed())->toBeTrue();
});

it('does not flag the default Laravel application skeleton', function () {
    $defaults = require dirname(__DIR__, 3).'/src/Config/safeguard.php';

    config(['safeguard.scan_paths' => $defaults['scan_paths']]);
    config(['safeguard.secret_patterns' => $defaults['secret_patterns']]);

    expect($this->rule->check()->passed())->toBeTrue();
});

it('resolves relative scan paths from the project root, whatever the current directory', function () {
    File::put($this->testDir.'/secret.php', "<?php\n\$db_password = 'hunter2hunter2';\n");

    config(['safeguard.scan_paths' => ['test-files/']]);
    config(['safeguard.secret_patterns' => ['*_PASSWORD']]);

    $cwd = getcwd();
    chdir(sys_get_temp_dir());

    try {
        $result = $this->rule->check();
    } finally {
        chdir($cwd);
    }

    expect($result->passed())->toBeFalse();
});

it('warns when none of the configured scan paths exist', function () {
    config(['safeguard.scan_paths' => ['does-not-exist/', base_path('missing-too')]]);
    config(['safeguard.secret_patterns' => ['*_KEY']]);

    $result = $this->rule->check();

    expect($result->passed())->toBeFalse()
        ->and($result->severity())->toBe('warning')
        ->and($result->message())->toContain('no file was scanned');
});

it('does not copy the secret value into the findings', function () {
    File::put($this->testDir.'/secret.php', "<?php\n\$stripe_secret = 'sk_live_51HqLyjWDarjtT1zdp7dc'; \$db_password = \"hunter2hunter2\";\n");

    config(['safeguard.scan_paths' => [$this->testDir]]);
    config(['safeguard.secret_patterns' => ['*_SECRET', '*_PASSWORD']]);

    $result = $this->rule->check();
    $finding = $result->details()['findings'][0];

    expect($result->passed())->toBeFalse()
        ->and($finding['line'])->toBe(2)
        ->and($finding['content'])->toBe('$stripe_secret = \'[REDACTED]\'; $db_password = "[REDACTED]";')
        ->and(json_encode($result->details()))->not->toContain('sk_live_51HqLyjWDarjtT1zdp7dc')
        ->not->toContain('hunter2hunter2');
});
