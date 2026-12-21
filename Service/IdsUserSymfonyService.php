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
    
    
    public function getUser(?string $usernameWPrefix): ?UserInterface
    {
        $method=$this->parameter->get("aldaflux_ids_sante.user.find_by");
        
        $usernameWPrefix = (string) $usernameWPrefix;
        if ($this->prefixe !== '' && str_starts_with($usernameWPrefix, $this->prefixe))
        {
            $username= substr($usernameWPrefix, strlen($this->prefixe));
        }
        else
        {
            $username= $usernameWPrefix;
        }
        $user=$this->em->getRepository($this->parameter->get("aldaflux_ids_sante.user.class"))->{$method}($username);
        
        
        $log=[ 
                    "user Prefixe "=>$this->parameter->get("aldaflux_ids_sante.prefixe"),
                    "user avec  Prefixe "=>$usernameWPrefix,
                    "user sans Prefixe "=>$username,
                    "user Classe"=>$this->parameter->get("aldaflux_ids_sante.user.class"),
                    "Methode "=>$method,
                    "Trouvé "=>!is_null($user),
                ];

        $this->logger->warning('Get User',$log);
        
        return($user);
    }
    
    
    public function logUserFromIdsSession()
    {
            $userIds=$this->GetUserFromIds();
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
        $sessionIds = $this->requestStack->getCurrentRequest()?->cookies->get('sessionids');
        $rawResponse=$this->apiAuthentifiedService->send41Request('authentication/AuthGetUserInfo/',null,$sessionIds);
        $userInfo = json_decode($rawResponse->getContent());
        return($userInfo);
    }
     
  
}