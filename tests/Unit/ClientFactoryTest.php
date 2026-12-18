<?php

declare(strict_types=1);

namespace Infinispan\Symfony\Tests\Unit;

use Infinispan\Symfony\ClientFactory;
use PHPUnit\Framework\TestCase;

final class ClientFactoryTest extends TestCase
{
    public function test_defaults_connect_to_localhost_without_credentials(): void
    {
        $this->assertSame(['servers' => ['127.0.0.1:11222']], ClientFactory::options([]));
    }

    public function test_environment_strings_become_typed_options(): void
    {
        $this->assertSame([
            'servers' => ['a:11222', 'b:11222'],
            'username' => 'admin',
            'password' => 'secret',
            'sasl_mechanism' => 'PLAIN',
            'tls' => ['server_name' => 'grid', 'ca_file' => '/ca.pem'],
            'timeout' => 2.5,
            'max_retries' => 3,
            'intelligence' => 'basic',
        ], ClientFactory::options([
            'servers' => ' a:11222, b:11222 ,,',
            'username' => 'admin',
            'password' => 'secret',
            'sasl_mechanism' => 'PLAIN',
            'tls' => ['enabled' => 'true', 'server_name' => 'grid', 'ca_file' => '/ca.pem', 'cert_file' => null, 'key_file' => ''],
            'timeout' => '2.5',
            'max_retries' => '3',
            'intelligence' => 'BASIC',
        ]));
    }

    public function test_tls_without_details_uses_the_system_trust_store(): void
    {
        $this->assertTrue(ClientFactory::options(['tls' => ['enabled' => '1']])['tls']);
        $this->assertArrayNotHasKey('tls', ClientFactory::options(['tls' => ['enabled' => 'false']]));
    }

    public function test_an_empty_username_means_no_authentication(): void
    {
        $options = ClientFactory::options(['username' => '', 'password' => 'x']);
        $this->assertArrayNotHasKey('username', $options);
        $this->assertArrayNotHasKey('password', $options);
    }

    public function test_external_authenticates_with_the_client_certificate_alone(): void
    {
        $options = ClientFactory::options([
            'servers' => 'a:1',
            'sasl_mechanism' => 'EXTERNAL',
            'tls' => ['enabled' => 'true', 'cert_file' => '/client.pem', 'key_file' => '/client-key.pem'],
        ]);

        $this->assertSame('EXTERNAL', $options['sasl_mechanism']);
        $this->assertArrayNotHasKey('username', $options);
        $this->assertSame(['cert_file' => '/client.pem', 'key_file' => '/client-key.pem'], $options['tls']);
    }

    public function test_another_mechanism_without_a_username_means_no_authentication(): void
    {
        $options = ClientFactory::options(['servers' => 'a:1', 'sasl_mechanism' => 'SCRAM-SHA-512']);
        $this->assertArrayNotHasKey('sasl_mechanism', $options);
    }
}
