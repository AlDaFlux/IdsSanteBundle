<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Tests\Security;

use Aldaflux\AldafluxIdsSanteBundle\Security\IdsSessionAuthenticator;
use Aldaflux\AldafluxIdsSanteBundle\Service\IdsUserSymfonyService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Vérifie que l'utilisateur connecté suit toujours la session IDS (cookie "sessionids").
 */
class IdsSessionAuthenticatorTest extends TestCase
{
    private function req(?string $cookie, ?string $known): Request {
        $r = new Request([], [], [], $cookie ? ['sessionids'=>$cookie] : []);
        $s = new Session(new MockArraySessionStorage()); if ($known) $s->set(IdsSessionAuthenticator::SESSION_KEY, $known);
        $r->setSession($s); return $r;
    }
    private function auth($svc, $ts, $route=null) {
        $u = $this->createMock(UrlGeneratorInterface::class); $u->method('generate')->willReturn('/login');
        return new IdsSessionAuthenticator($svc, $ts, $u, new NullLogger(), $route);
    }
    public function testSupports(): void {
        $svc = $this->createMock(IdsUserSymfonyService::class);
        $ts = new TokenStorage(); $a = $this->auth($svc, $ts);
        $this->assertFalse($a->supports($this->req(null, null)));
        $this->assertTrue($a->supports($this->req('S1', null)));
        $this->assertTrue($a->supports($this->req('S1', 'S1'))); // pas de token
        $ts->setToken(new UsernamePasswordToken(new InMemoryUser('bob','x'), 'main'));
        $this->assertFalse($a->supports($this->req('S1', 'S1')));
        $this->assertTrue($a->supports($this->req('S2', 'S1')));
        $this->assertTrue($a->supports($this->req(null, 'S1')));
    }
    public function testAuthenticateAndSuccess(): void {
        $svc = $this->createMock(IdsUserSymfonyService::class);
        $svc->method('getUserInfoForSession')->with('S2')->willReturn((object)['Authentifier'=>'03alice']);
        $svc->method('getUser')->with('03alice')->willReturn(new InMemoryUser('alice','x'));
        $a = $this->auth($svc, new TokenStorage());
        $r = $this->req('S2','S1');
        $p = $a->authenticate($r);
        $this->assertSame('alice', $p->getUser()->getUserIdentifier());
        $this->assertNull($a->onAuthenticationSuccess($r, new UsernamePasswordToken($p->getUser(),'main'), 'main'));
        $this->assertSame('S2', $r->getSession()->get(IdsSessionAuthenticator::SESSION_KEY));
        $this->assertSame('03alice', $r->getSession()->get(IdsSessionAuthenticator::AUTHENTIFIER_SESSION_KEY), 'Identifiant IDS (avec préfixe) mémorisé pour la déconnexion');
    }
    public function testInvalidSessionLogsOut(): void {
        $svc = $this->createMock(IdsUserSymfonyService::class);
        $svc->method('getUserInfoForSession')->willThrowException(new \RuntimeException('401'));
        $ts = new TokenStorage(); $ts->setToken(new UsernamePasswordToken(new InMemoryUser('bob','x'), 'main'));
        $a = $this->auth($svc, $ts);
        $r = $this->req('BAD','S1');
        try { $a->authenticate($r); $this->fail(); } catch (AuthenticationException $e) {
            $resp = $a->onAuthenticationFailure($r, $e);
            $this->assertSame(401, $resp->getStatusCode());
            $this->assertNull($ts->getToken());
            $this->assertNull($r->getSession()->get(IdsSessionAuthenticator::SESSION_KEY));
        }
        $this->assertSame(302, $this->auth($svc, $ts, 'login')->onAuthenticationFailure($this->req('BAD',null), $e)->getStatusCode());
    }
    public function testUnknownUser(): void {
        $svc = $this->createMock(IdsUserSymfonyService::class);
        $svc->method('getUserInfoForSession')->willReturn((object)['Authentifier'=>'03zed']);
        $svc->method('getUser')->willReturn(null);
        $p = $this->auth($svc, new TokenStorage())->authenticate($this->req('S3', null));
        $this->expectException(AuthenticationException::class);
        $p->getUser();
    }
}
