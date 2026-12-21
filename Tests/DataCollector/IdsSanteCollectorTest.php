<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Tests\DataCollector;

use Aldaflux\AldafluxIdsSanteBundle\DataCollector\IdsSanteCollector;
use Aldaflux\AldafluxIdsSanteBundle\Security\IdsSessionAuthenticator;
use Aldaflux\AldafluxIdsSanteBundle\Service\IDSLog;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Barre de debug IDS : l'utilisateur affiché est celui de la requête profilée.
 */
class IdsSanteCollectorTest extends TestCase
{
    private function collect(Request $request): IdsSanteCollector
    {
        $collector = new IdsSanteCollector(new IDSLog(new NullLogger()), new ParameterBag([
            'aldaflux_ids_sante.application_name' => 'app',
            'aldaflux_ids_sante.active' => false,
            'aldaflux_ids_sante.api_root_url' => 'https://api.example/',
        ]));
        $collector->collect($request, new Response());

        return $collector;
    }

    public function testUserFromSessionWhenNoHeader(): void
    {
        $request = new Request([], [], [], ['sessionids' => 'S1']);
        $session = new Session(new MockArraySessionStorage());
        $session->set(IdsSessionAuthenticator::AUTHENTIFIER_SESSION_KEY, '03alice');
        $request->setSession($session);

        $collector = $this->collect($request);

        $this->assertSame('03alice', $collector->getIdsUser());
        $this->assertSame('S1', $collector->getSessionIds());
    }

    public function testHeaderWinsWhenPresent(): void
    {
        $request = new Request([], [], [], [], [], ['HTTP_IDS_USER' => '03bob']);

        $this->assertSame('03bob', $this->collect($request)->getIdsUser());
    }
}
