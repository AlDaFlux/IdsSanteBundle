<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Security;

use Aldaflux\AldafluxIdsSanteBundle\Service\IdsUserSymfonyService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * Authentifie l'utilisateur Symfony à partir du cookie de session IDS
 * ("sessionids") et vérifie à chaque requête que l'utilisateur connecté
 * correspond toujours à cette session.
 *
 * - Pas de cookie et personne de connecté via IDS : l'authenticator ne fait rien.
 * - Cookie identique à celui de la connexion en cours : rien à faire.
 * - Cookie nouveau, différent ou disparu : on réinterroge IDS
 *   (AuthGetUserInfo) et on reconnecte le bon utilisateur, ou on
 *   déconnecte si la session IDS n'est plus valide.
 *
 * À déclarer dans security.yaml :
 *     firewalls:
 *         main:
 *             custom_authenticators:
 *                 - Aldaflux\AldafluxIdsSanteBundle\Security\IdsSessionAuthenticator
 */
class IdsSessionAuthenticator extends AbstractAuthenticator
{
    public const COOKIE_NAME = 'sessionids';

    /** Clé de session Symfony où l'on mémorise la session IDS qui a servi à connecter l'utilisateur. */
    public const SESSION_KEY = '_aldaflux_ids_session';

    /** Clé de session Symfony où l'on mémorise l'identifiant IDS (avec préfixe), utilisé par le formulaire de déconnexion. */
    public const AUTHENTIFIER_SESSION_KEY = '_aldaflux_ids_authentifier';

    public function __construct(
        private IdsUserSymfonyService $idsUserService,
        private TokenStorageInterface $tokenStorage,
        private UrlGeneratorInterface $urlGenerator,
        private LoggerInterface $logger,
        private ?string $failureRoute = null,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        $cookie = (string) $request->cookies->get(self::COOKIE_NAME, '');
        $known = $request->hasSession() ? $request->getSession()->get(self::SESSION_KEY) : null;

        if ($cookie === '') {
            // Plus de cookie IDS : on n'agit que si l'utilisateur avait été connecté via IDS.
            return $known !== null;
        }

        // Même session IDS que celle de l'utilisateur déjà connecté : rien à revérifier.
        if ($known === $cookie && $this->tokenStorage->getToken()?->getUser() !== null) {
            return false;
        }

        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $sessionIds = (string) $request->cookies->get(self::COOKIE_NAME, '');
        if ($sessionIds === '') {
            throw new CustomUserMessageAuthenticationException('Session IDS absente.');
        }

        try {
            $userInfo = $this->idsUserService->getUserInfoForSession($sessionIds);
        } catch (\Throwable $e) {
            $this->logger->warning('Session IDS refusée par AuthGetUserInfo', ['erreur' => $e->getMessage()]);
            throw new CustomUserMessageAuthenticationException('Session IDS invalide ou expirée.', [], 0, $e);
        }

        $username = $userInfo->PresentedAuthentifier ?? $userInfo->Authentifier ?? null;
        if (!$username) {
            throw new CustomUserMessageAuthenticationException('Session IDS invalide : aucun Authentifier retourné.');
        }

        $request->attributes->set(self::AUTHENTIFIER_SESSION_KEY, (string) ($userInfo->Authentifier ?? $username));

        return new SelfValidatingPassport(new UserBadge((string) $username, function (string $identifier) {
            $user = $this->idsUserService->getUser($identifier);
            if (!$user) {
                $e = new UserNotFoundException(sprintf('Utilisateur IDS "%s" introuvable.', $identifier));
                $e->setUserIdentifier($identifier);
                throw $e;
            }

            return $user;
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $request->getSession()->set(self::SESSION_KEY, (string) $request->cookies->get(self::COOKIE_NAME));
        $request->getSession()->set(self::AUTHENTIFIER_SESSION_KEY, (string) $request->attributes->get(self::AUTHENTIFIER_SESSION_KEY));
        $this->logger->info('Utilisateur connecté via la session IDS', ['user' => $token->getUserIdentifier()]);

        // On laisse la requête continuer normalement.
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        // La session IDS ne correspond plus : on déconnecte complètement l'ancien utilisateur.
        $this->tokenStorage->setToken(null);
        if ($request->hasSession()) {
            $request->getSession()->invalidate();
        }

        $this->logger->warning('Échec de l\'authentification IDS', ['raison' => $exception->getMessageKey()]);

        if ($this->failureRoute) {
            return new RedirectResponse($this->urlGenerator->generate($this->failureRoute));
        }

        return new Response('Accès refusé : session IDS invalide.', Response::HTTP_UNAUTHORIZED);
    }
}
