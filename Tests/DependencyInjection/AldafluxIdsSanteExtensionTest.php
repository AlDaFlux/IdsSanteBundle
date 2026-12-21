<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Tests\DependencyInjection;

use Aldaflux\AldafluxIdsSanteBundle\DependencyInjection\AldafluxIdsSanteExtension;
use Aldaflux\AldafluxIdsSanteBundle\Security\IdsSessionAuthenticator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Vérifie que la configuration du bundle se charge (détecte les cassures
 * lors des montées de version de Symfony).
 */
class AldafluxIdsSanteExtensionTest extends TestCase
{
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new AldafluxIdsSanteExtension())->load([$config], $container);

        return $container;
    }

    public function testDefaults(): void
    {
        $container = $this->load([]);

        $this->assertFalse($container->getParameter('aldaflux_ids_sante.active'));
        $this->assertSame('03', $container->getParameter('aldaflux_ids_sante.prefixe'));
        $this->assertSame('https://api-test.idshost.fr:8443/v2/api/', $container->getParameter('aldaflux_ids_sante.api_root_url'));
        $this->assertNull($container->getParameter('aldaflux_ids_sante.authenticator.failure_route'));
        $this->assertFalse($container->hasParameter('aldaflux_ids_sante.counter_call.route_name'));
    }

    public function testCustomConfig(): void
    {
        $container = $this->load([
            'application_name' => 'monappli',
            'active' => true,
            'application_key' => 'k',
            'token' => 't',
            'counter_call' => ['route_name' => 'send_mail_otp'],
            'authenticator' => ['failure_route' => 'app_login'],
            'user' => ['class' => 'App\Entity\Utilisateur', 'find_by' => 'findOneByLogin'],
        ]);

        $this->assertTrue($container->getParameter('aldaflux_ids_sante.active'));
        $this->assertSame('monappli', $container->getParameter('aldaflux_ids_sante.application_name'));
        $this->assertSame('send_mail_otp', $container->getParameter('aldaflux_ids_sante.counter_call.route_name'));
        $this->assertSame('app_login', $container->getParameter('aldaflux_ids_sante.authenticator.failure_route'));
        $this->assertSame('findOneByLogin', $container->getParameter('aldaflux_ids_sante.user.find_by'));
    }

    public function testAuthenticatorServiceIsRegistered(): void
    {
        $container = $this->load([]);

        $this->assertTrue($container->hasDefinition(IdsSessionAuthenticator::class));
        $this->assertSame(
            '%aldaflux_ids_sante.authenticator.failure_route%',
            $container->getDefinition(IdsSessionAuthenticator::class)->getArgument('$failureRoute')
        );
    }

    public function testServiceAliases(): void
    {
        $container = $this->load([]);

        foreach (['user_symfony', 'idslog'] as $name) {
            $this->assertTrue($container->hasAlias('aldaflux_ids_sante.'.$name));
            $this->assertFalse($container->getAlias('aldaflux_ids_sante.'.$name)->isDeprecated());
            $this->assertTrue($container->hasAlias('indaflux_ids_sante.'.$name), 'Ancien alias conservé');
            $this->assertTrue($container->getAlias('indaflux_ids_sante.'.$name)->isDeprecated());
        }
    }
}
