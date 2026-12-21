<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Tests\Service;

use Aldaflux\AldafluxIdsSanteBundle\Service\ApiAuthentifiedService;
use Aldaflux\AldafluxIdsSanteBundle\Service\CheckPasswordService;
use Aldaflux\AldafluxIdsSanteBundle\Service\IdsUserSymfonyService;
use Aldaflux\AldafluxIdsSanteBundle\Utils\CheckPasswordIn;
use Aldaflux\AldafluxIdsSanteBundle\Utils\CheckPasswordOut;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Vérification login / mot de passe appelée par IDS (/ids/rest/auth/login).
 */
class CheckPasswordServiceTest extends TestCase
{
    private ?string $lookedUp = null;

    private function check(?UserInterface $user, bool $passwordValid, string $authentifier = '03bob', array $params = [], ?UrlGeneratorInterface $router = null): CheckPasswordOut
    {
        $parameters = new ParameterBag($params + [
            'aldaflux_ids_sante.prefixe' => '03',
            'aldaflux_ids_sante.user.find_by' => 'findOneByUsername',
            'aldaflux_ids_sante.user.class' => 'App\Entity\User',
            'aldaflux_ids_sante.application_name' => 'app',
            'aldaflux_ids_sante.proxy.ip' => null,
        ]);

        $test = $this;
        $repository = new class($user, $test) extends EntityRepository {
            public function __construct(private ?UserInterface $user, private CheckPasswordServiceTest $test)
            {
            }

            public function findOneByUsername(string $username): ?UserInterface
            {
                $this->test->setLookedUp($username);

                return $this->user;
            }
        };

        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->method('isPasswordValid')->willReturn($passwordValid);

        $idsUserService = new IdsUserSymfonyService(
            $parameters,
            new NullLogger(),
            $em,
            $this->createMock(TokenStorageInterface::class),
            new RequestStack(),
            $this->createMock(EventDispatcherInterface::class),
            $this->createMock(ApiAuthentifiedService::class),
        );

        $service = new CheckPasswordService($parameters, $hasher, $idsUserService, new NullLogger(), $router ?? $this->createMock(UrlGeneratorInterface::class));

        $in = new CheckPasswordIn();
        $in->Authentifier = $authentifier;
        $in->OrganizationalUnit = 'Utilisateur';
        $in->Password = 'secret';

        return $service->CheckPassword($in);
    }

    public function setLookedUp(string $username): void
    {
        $this->lookedUp = $username;
    }

    private function bob(): UserInterface
    {
        return new class('bob', 'hash') implements UserInterface, PasswordAuthenticatedUserInterface {
            public function __construct(private string $id, private string $p) {}
            public function getUserIdentifier(): string { return $this->id; }
            public function getRoles(): array { return ['ROLE_USER']; }
            public function eraseCredentials(): void {}
            public function getPassword(): ?string { return $this->p; }
            public function getEmail(): string { return 'bob@example.org'; }
        };
    }

    /** Routeur factice : chemin seul ou adresse complète selon ce qui est demandé. */
    private function router(): UrlGeneratorInterface
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(
            fn (string $name, array $p = [], int $type = UrlGeneratorInterface::ABSOLUTE_PATH) => $type === UrlGeneratorInterface::ABSOLUTE_URL
                ? 'https://appli.example.org/otp'
                : '/otp'
        );

        return $router;
    }

    public function testClientCounterCallUsesProxyIpWhenProxyEnabled(): void
    {
        $out = $this->check($this->bob(), true, '03bob', [
            'aldaflux_ids_sante.counter_call.route_name' => 'app_otp',
            'aldaflux_ids_sante.proxy.enabled' => true,
            'aldaflux_ids_sante.proxy.ip' => '10.0.0.5',
        ], $this->router());

        $this->assertStringEndsWith('CounterCall=client:'.urlencode('http://10.0.0.5/otp').';', $out->CheckPasswordUserInfo);
    }

    public function testClientCounterCallIgnoresProxyIpWhenProxyDisabled(): void
    {
        $out = $this->check($this->bob(), true, '03bob', [
            'aldaflux_ids_sante.counter_call.route_name' => 'app_otp',
            'aldaflux_ids_sante.proxy.enabled' => false,
            'aldaflux_ids_sante.proxy.ip' => '10.0.0.5',
        ], $this->router());

        $this->assertStringEndsWith('CounterCall=client:'.urlencode('https://appli.example.org/otp').';', $out->CheckPasswordUserInfo);
    }

    public function testValidPasswordReturnsUserInfoWithMailCounterCall(): void
    {
        $out = $this->check($this->bob(), true);

        $this->assertTrue($out->IsValid);
        $this->assertSame('bob', $this->lookedUp, 'Le préfixe doit être retiré avant la recherche.');
        $this->assertSame('Authentifier=bob;OrganizationalUnit=Utilisateur;CounterCall=mail:bob@example.org;', $out->CheckPasswordUserInfo);
    }

    public function testDenialIsIdenticalForUnknownUserAndBadPassword(): void
    {
        $unknown = $this->check(null, false);
        $badPassword = $this->check(new InMemoryUser('bob', 'hash'), false);

        $this->assertFalse($unknown->IsValid);
        $this->assertFalse($badPassword->IsValid);
        $this->assertSame('DenialReason='.CheckPasswordService::DENIAL_REASON.';', $unknown->CheckPasswordUserInfo);
        $this->assertSame($unknown->CheckPasswordUserInfo, $badPassword->CheckPasswordUserInfo);
    }

    public function testAuthentifierWithoutPrefixIsNotTruncated(): void
    {
        $this->check(null, false, 'jdupont');
        $this->assertSame('jdupont', $this->lookedUp, 'Sans préfixe, l\'identifiant doit être cherché tel quel.');

        $this->check(null, false, '03jdupont');
        $this->assertSame('jdupont', $this->lookedUp);
    }

    public function testEmptyCredentialsAreRefused(): void
    {
        $out = $this->check(null, false, '');

        $this->assertFalse($out->IsValid);
        $this->assertStringStartsWith('DenialReason=', $out->CheckPasswordUserInfo);
    }
}
