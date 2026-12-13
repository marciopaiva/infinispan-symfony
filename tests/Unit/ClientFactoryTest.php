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
}
