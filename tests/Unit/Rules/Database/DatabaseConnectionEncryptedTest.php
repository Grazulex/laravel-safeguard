<?php

declare(strict_types=1);

use Grazulex\LaravelSafeguard\Rules\Database\DatabaseConnectionEncrypted;
use Pdo\Mysql;

beforeEach(function () {
    $this->rule = new DatabaseConnectionEncrypted();
});

it('returns the correct id', function () {
    expect($this->rule->id())->toBe('database-connection-encrypted');
});

it('returns the correct description', function () {
    expect($this->rule->description())->toBe('Verifies that database connections use SSL/TLS encryption');
});

it('returns correct severity', function () {
    expect($this->rule->severity())->toBe('critical');
});

it('applies to all environments', function () {
    expect($this->rule->appliesToEnvironment('local'))->toBeTrue();
    expect($this->rule->appliesToEnvironment('testing'))->toBeTrue();
    expect($this->rule->appliesToEnvironment('production'))->toBeTrue();
});

it('passes when mysql connection has SSL configured', function () {
    // Clear all existing database connections first
    config(['database.connections' => []]);

    config([
        'database.connections.mysql' => [
            'driver' => 'mysql',
            'options' => [
                Mysql::ATTR_SSL_CA => '/path/to/ca.pem',
            ],
        ],
    ]);

    $result = $this->rule->check();

    expect($result->passed())->toBeTrue();
    expect($result->message())->toContain('properly encrypted');
});

it('fails when mysql connection has no SSL', function () {
    config([
        'database.connections.mysql' => [
            'driver' => 'mysql',
            'host' => 'localhost',
            'database' => 'test',
        ],
    ]);

    $result = $this->rule->check();

    expect($result->passed())->toBeFalse();
    expect($result->message())->toContain('without proper encryption');
    expect($result->severity())->toBe('critical');
});

it('passes when postgres connection has SSL configured', function () {
    // Clear all existing database connections first
    config(['database.connections' => []]);

    config([
        'database.connections.pgsql' => [
            'driver' => 'pgsql',
            'host' => 'localhost',
            'sslmode' => 'require',
        ],
    ]);

    $result = $this->rule->check();

    expect($result->passed())->toBeTrue();
});

it('fails when postgres connection has no SSL', function () {
    config([
        'database.connections.pgsql' => [
            'driver' => 'pgsql',
            'host' => 'localhost',
            'database' => 'test',
        ],
    ]);

    $result = $this->rule->check();

    expect($result->passed())->toBeFalse();
});

it('passes for sqlite connections', function () {
    // Clear all existing database connections first
    config(['database.connections' => []]);

    config([
        'database.connections.sqlite' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
        ],
    ]);

    $result = $this->rule->check();

    expect($result->passed())->toBeTrue();
});

it('fails when a mysql or mariadb connection only sets sslmode, which the driver ignores', function (string $driver) {
    config(['database.connections' => [
        $driver => ['driver' => $driver, 'host' => 'db.example.com', 'sslmode' => 'require'],
    ]]);

    $result = $this->rule->check();

    expect($result->passed())->toBeFalse()
        ->and($result->details()['vulnerable_connections'][0]['reason'])->toContain('"sslmode" is ignored');
})->with(['mysql', 'mariadb']);

it('passes when a mariadb connection has SSL configured', function () {
    config(['database.connections' => [
        'mariadb' => ['driver' => 'mariadb', 'options' => [Mysql::ATTR_SSL_CA => '/path/to/ca.pem']],
    ]]);

    expect($this->rule->check()->passed())->toBeTrue();
});

it('fails when a sql server connection only sets TrustServerCertificate', function () {
    config(['database.connections' => [
        'sqlsrv' => ['driver' => 'sqlsrv', 'host' => 'db.example.com', 'TrustServerCertificate' => false],
    ]]);

    expect($this->rule->check()->passed())->toBeFalse();
});

it('passes when a sql server connection enables encryption', function (mixed $encrypt) {
    config(['database.connections' => [
        'sqlsrv' => ['driver' => 'sqlsrv', 'host' => 'db.example.com', 'encrypt' => $encrypt],
    ]]);

    expect($this->rule->check()->passed())->toBeTrue();
})->with([true, 'yes', 'Strict', 'mandatory']);

it('fails when a sql server connection disables encryption', function (mixed $encrypt) {
    config(['database.connections' => [
        'sqlsrv' => ['driver' => 'sqlsrv', 'host' => 'db.example.com', 'encrypt' => $encrypt],
    ]]);

    expect($this->rule->check()->passed())->toBeFalse();
})->with([false, 'no', 'optional']);
