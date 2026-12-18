<?php

declare(strict_types=1);

namespace Infinispan\Symfony;

use Infinispan\Client;

/**
 * Builds an Infinispan\Client from the bundle's configuration at run
 * time, when environment variables have been resolved to strings.
 */
final class ClientFactory
{
    /** @param  array<string, mixed>  $config */
    public static function create(array $config): Client
    {
        return new Client(self::options($config));
    }

    /**
     * The options array Infinispan\Client takes, from the bundle's
     * configuration, whose values may be environment strings.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public static function options(array $config): array
    {
        $servers = array_values(array_filter(
            array_map('trim', explode(',', (string) ($config['servers'] ?? ''))),
            fn (string $server) => $server !== '',
        ));
        $options = ['servers' => $servers === [] ? ['127.0.0.1:11222'] : $servers];

        $username = self::string($config['username'] ?? null);
        $mechanism = self::string($config['sasl_mechanism'] ?? null);
        if ($username !== null) {
            $options['username'] = $username;
            $options['password'] = (string) ($config['password'] ?? '');
            if ($mechanism !== null) {
                $options['sasl_mechanism'] = $mechanism;
            }
        } elseif ($mechanism !== null && strtoupper($mechanism) === 'EXTERNAL') {
            // EXTERNAL takes the identity from the TLS client certificate,
            // so it comes without a user name.
            $options['sasl_mechanism'] = $mechanism;
        }

        $tls = $config['tls'] ?? [];
        if (filter_var($tls['enabled'] ?? false, FILTER_VALIDATE_BOOL)) {
            $options['tls'] = array_filter([
                'server_name' => self::string($tls['server_name'] ?? null),
                'ca_file' => self::string($tls['ca_file'] ?? null),
                'cert_file' => self::string($tls['cert_file'] ?? null),
                'key_file' => self::string($tls['key_file'] ?? null),
            ], fn (?string $value) => $value !== null);
            if ($options['tls'] === []) {
                $options['tls'] = true;
            }
        }

        if (is_numeric($config['timeout'] ?? null)) {
            $options['timeout'] = (float) $config['timeout'];
        }
        if (is_numeric($config['max_retries'] ?? null)) {
            $options['max_retries'] = (int) $config['max_retries'];
        }
        $intelligence = self::string($config['intelligence'] ?? null);
        if ($intelligence !== null) {
            $options['intelligence'] = strtolower($intelligence);
        }

        return $options;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
