<?php

 namespace Aldaflux\AldafluxIdsSanteBundle\Service;

 
use Doctrine\ORM\EntityManagerInterface;

use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

use Symfony\Component\Security\Http\Event\InteractiveLoginEvent;
use Symfony\Component\Security\Http\SecurityEvents;
use Symfony\Component\Security\Core\User\UserInterface;

use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;


use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Aldaflux\AldafluxIdsSanteBundle\Service\ApiAuthentifiedService;
use Aldaflux\AldafluxIdsSanteBundle\Security\IdsSessionAuthenticator;


use Psr\Log\LoggerInterface;


class IdsUserSymfonyService
{
 
    protected string $prefixe;
    
    
    public function __construct(
            protected ParameterBagInterface $parameter, 
            protected LoggerInterface $logger,
            protected EntityManagerInterface $em, 
            protected TokenStorageInterface $tokenStorage,
            protected RequestStack $requestStack,
            protected EventDispatcherInterface $eventDispatcher, 
            protected ApiAuthentifiedService $apiAuthentifiedService, 
            )
    {
        $this->prefixe=(string) $parameter->get("aldaflux_ids_sante.prefixe");
    }
    
    
    /**
     * Retire le préfixe IDS (ex. "03") de l'identifiant, uniquement s'il est présent.
     * Règle unique utilisée par la connexion et par le contrôle du mot de passe.
     */
    public function removePrefix(string $authentifier): string
    {
        if ($this->prefixe !== '' && str_starts_with($authentifier, $this->prefixe))
        {
            return substr($authentifier, strlen($this->prefixe));
        }
        return $authentifier;
    }
    
    
    public function getUser(?string $usernameWPrefix): ?UserInterface
    {
        $method=$this->parameter->get("aldaflux_ids_sante.user.find_by");
        
        $usernameWPrefix = (string) $usernameWPrefix;
        $username = $this->removePrefix($usernameWPrefix);
        $user=$this->em->getRepository($this->parameter->get("aldaflux_ids_sante.user.class"))->{$method}($username);
        
        
        $log=[ 
                    "user Prefixe "=>$this->parameter->get("aldaflux_ids_sante.prefixe"),
                    "user avec  Prefixe "=>$usernameWPrefix,
                    "user sans Prefixe "=>$username,
                    "user Classe"=>$this->parameter->get("aldaflux_ids_sante.user.class"),
                    "Methode "=>$method,
                    "Trouvé "=>!is_null($user),
                ];

        $this->logger->debug('Get User',$log);
        
        return($user);
    }
    
    
    /**
     * @deprecated Préférer IdsSessionAuthenticator (déclaré dans security.yaml),
     *             qui revérifie la session IDS à chaque requête.
     */
    public function logUserFromIdsSession()
    {
            $userIds=$this->GetUserFromIds();
            if (!$userIds)
            {
                $this->logger->warning('Session IDS invalide : réponse AuthGetUserInfo vide');
                return false;
            }
//            $username = $_SERVER['HTTP_IDS_USER'];
            $username = $userIds->PresentedAuthentifier ?? $userIds->Authentifier ?? null;
            if (!$username)
            {
                $this->logger->warning('Session IDS invalide : aucun Authentifier retourné');
                return false;
            }
            
            $user = $this->getUser($username);
            if ($user) 
            {
                $this->logger->info('User :: '. $username."/".$user->getUserIdentifier());
                $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
                $this->tokenStorage->setToken($token);
                $session = $this->requestStack->getSession();
                $session ->set('_security_main', serialize($token));
                $session ->set(IdsSessionAuthenticator::AUTHENTIFIER_SESSION_KEY, (string) ($userIds->Authentifier ?? $username));
                $session ->set(IdsSessionAuthenticator::SESSION_KEY, (string) $this->requestStack->getCurrentRequest()?->cookies->get(IdsSessionAuthenticator::COOKIE_NAME));
                $event = new InteractiveLoginEvent($this->requestStack->getCurrentRequest(), $token);
                $this->eventDispatcher->dispatch($event, SecurityEvents::INTERACTIVE_LOGIN);
                return true;
            }        
            else
            {
                $this->logger->warning('User not found : '.$username);
                return false;
            }
            
    }
    
    
    public function GetUserFromIds()
    {
        $sessionIds = $this->requestStack->getCurrentRequest()?->cookies->get(IdsSessionAuthenticator::COOKIE_NAME);
        return $this->getUserInfoForSession((string) $sessionIds);
    }
    
    
    /**
     * Interroge IDS (AuthGetUserInfo) pour une session IDS donnée.
     * Lève une exception HTTP si la session est invalide ou expirée.
     */
    public function getUserInfoForSession(string $sessionIds): ?\stdClass
    {
        $rawResponse=$this->apiAuthentifiedService->send41Request('authentication/AuthGetUserInfo/',null,$sessionIds);
        $userInfo = json_decode($rawResponse->getContent());
        return $userInfo instanceof \stdClass ? $userInfo : null;
    }
     
  
}