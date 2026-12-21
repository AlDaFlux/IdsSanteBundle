<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Tests\Command;

use Aldaflux\AldafluxIdsSanteBundle\Command\TestUserCommand;
use Aldaflux\AldafluxIdsSanteBundle\Service\IdsUserSymfonyService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Commande ids:user:test : code retour utilisable dans un script.
 */
class TestUserCommandTest extends TestCase
{
    private function launch(?InMemoryUser $user): CommandTester
    {
        $service = $this->createMock(IdsUserSymfonyService::class);
        $service->method('getUser')->with('03bob')->willReturn($user);

        $tester = new CommandTester(new TestUserCommand($service));
        $tester->execute(['username' => '03bob']);

        return $tester;
    }

    public function testFoundUserSucceeds(): void
    {
        $tester = $this->launch(new InMemoryUser('bob', null));

        $this->assertSame(Command::SUCCESS, $tester->getStatusCode());
        $this->assertStringContainsString('trouvé', $tester->getDisplay());
    }

    public function testUnknownUserFails(): void
    {
        $tester = $this->launch(null);

        $this->assertSame(Command::FAILURE, $tester->getStatusCode());
        $this->assertStringContainsString('non trouvé', $tester->getDisplay());
    }
}
