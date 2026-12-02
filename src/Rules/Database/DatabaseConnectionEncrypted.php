<?php

declare(strict_types=1);

namespace Grazulex\LaravelSafeguard\Rules\Database;

use Grazulex\LaravelSafeguard\Rules\AbstractSafeguardRule;
use Grazulex\LaravelSafeguard\SafeguardResult;
use Pdo\Mysql;

class DatabaseConnectionEncrypted extends AbstractSafeguardRule
{
    public function id(): string
    {
        return 'database-connection-encrypted';
    }

    public function description(): string
    {
        return 'Verifies that database connections use SSL/TLS encryption';
    }

    public function check(): SafeguardResult
    {
        $connections = config('database.connections', []);
        $vulnerableConnections = [];
        $secureConnections = [];

        foreach ($connections as $name => $config) {
            if (! $this->isConnectionSecure($config)) {
                $vulnerableConnections[] = [
                    'connection' => $name,
                    'driver' => $config['driver'] ?? 'unknown',
                    'reason' => $this->getSecurityIssue($config),
                ];
            } else {
                $secureConnections[] = $name;
            }
        }

        if ($vulnerableConnections !== []) {
            return SafeguardResult::critical(
                'Database connections without proper encryption detected',
                [
                    'vulnerable_connections' => $vulnerableConnections,
                    'secure_connections' => $secureConnections,
                    'recommendation' => 'Enable SSL/TLS for all database connections in production environments',
                    'security_impact' => 'Unencrypted database connections expose sensitive data to network interception',
                ]
            );
        }

        return SafeguardResult::pass(
            'All database connections are properly encrypted',
            [
                'secure_connections' => $secureConnections,
                'total_connections' => count($connections),
            ]
        );
    }

    public function appliesToEnvironment(string $environment): bool
    {
        // More critical in production, but should be checked in all environments
        return true;
    }

    public function severity(): string
    {
        return 'critical';
    }

    private function isConnectionSecure(array $config): bool
    {
        $driver = $config['driver'] ?? '';

        return match ($driver) {
            'mysql', 'mariadb' => $this->isMysqlSecure($config),
            'pgsql' => $this->isPostgresSecure($config),
            'sqlsrv' => $this->isSqlServerSecure($config),
            'sqlite' => true, // SQLite is file-based, no network encryption needed
            default => false,
        };
    }

    private function isMysqlSecure(array $config): bool
    {
        $options = $config['options'] ?? [];

        // Only the PDO SSL attributes enable TLS: Laravel's MySQL / MariaDB connectors
        // ignore an "sslmode" key. Pdo\Mysql is only available with the pdo_mysql extension.
        return class_exists(Mysql::class) && (
            isset($options[Mysql::ATTR_SSL_CA]) ||
            isset($options[Mysql::ATTR_SSL_CERT]) ||
            isset($options[Mysql::ATTR_SSL_KEY])
        );
    }

    private function isPostgresSecure(array $config): bool
    {
        $sslmode = $config['sslmode'] ?? '';

        return in_array($sslmode, ['require', 'verify-ca', 'verify-full']);
    }

    private function isSqlServerSecure(array $config): bool
    {
        // Laravel's SQL Server connector maps the "encrypt" key to the Encrypt DSN argument
        $encrypt = $config['encrypt'] ?? false;

        if (is_string($encrypt)) {
            return in_array(mb_strtolower(mb_trim($encrypt)), ['yes', 'true', '1', 'strict', 'mandatory'], true);
        }

        return $encrypt === true || $encrypt === 1;
    }

    private function getSecurityIssue(array $config): string
    {
        $driver = $config['driver'] ?? 'unknown';

        return match ($driver) {
            'mysql', 'mariadb' => 'No SSL options configured (missing PDO SSL attributes Pdo\Mysql::ATTR_SSL_CA / ATTR_SSL_CERT / ATTR_SSL_KEY; "sslmode" is ignored by this driver)',
            'pgsql' => 'SSL mode not set to require, verify-ca, or verify-full',
            'sqlsrv' => 'Encryption not enabled (set "encrypt" to "yes", "strict" or true)',
            default => 'Unknown driver or encryption not configured',
        };
    }
}
