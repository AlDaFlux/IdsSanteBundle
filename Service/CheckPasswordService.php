<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Service;

use Aldaflux\AldafluxIdsSanteBundle\Utils\CheckPasswordIn;
use Aldaflux\AldafluxIdsSanteBundle\Utils\CheckPasswordOut;

use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
         
use Psr\Log\LoggerInterface;

use Doctrine\ORM\EntityManagerInterface;


class CheckPasswordService 
{
    /**
     * Raison de refus renvoyée à IDS, identique que le login existe ou non,
     * pour ne pas révéler quels comptes existent. Le détail reste dans les logs.
     */
    public const DENIAL_REASON = "Identifiant ou mot de passe incorrect";

    private string $prefixe;

    public function __construct( 
            private ParameterBagInterface $parameter,
            private UserPasswordHasherInterface $passwordHasher,
            private EntityManagerInterface $em, 
            private LoggerInterface $logger, 
            private UrlGeneratorInterface $router  )
    {
        $this->prefixe=(string) $parameter->get("aldaflux_ids_sante.prefixe");

    }
    
    
    
    public function CheckPassword(CheckPasswordIn $CheckPasswordRequest) :  ? CheckPasswordOut
    {

        $this->logger->info("CheckPassword");
        
        $CheckPasswordOut = new CheckPasswordOut();
    
        if (empty($CheckPasswordRequest->Authentifier) || empty($CheckPasswordRequest->OrganizationalUnit) || empty($CheckPasswordRequest->Password)) {
            $clientreponse = "Requete d'identification invalide. Les identifiants sont vides";
            $this->logger->warning($clientreponse);
//          throw new \Exception($clientreponse);            
            $CheckPasswordOut->IsValid = false;
            $CheckPasswordOut->CheckPasswordUserInfo = "DenialReason=".$clientreponse.";";
            return $CheckPasswordOut;
        }
        
        $method=$this->parameter->get("aldaflux_ids_sante.user.find_by");
       
        $userIdentifier= substr($CheckPasswordRequest->Authentifier, strlen($this->prefixe));
        
        $user=$this->em->getRepository($this->parameter->get("aldaflux_ids_sante.user.class"))->{$method}($userIdentifier);

        
        if ($user) 
        {
            $this->logger->info("User {userIdentifier} trouvé dans la base", ['userIdentifier'=>$userIdentifier]);

            if ($this->passwordHasher->isPasswordValid($user, $CheckPasswordRequest->Password))
            {
                $CheckPasswordOut->IsValid = true;
                
                $CheckPasswordOut->CheckPasswordUserInfo = "Authentifier=".$user->getUserIdentifier().";OrganizationalUnit=Utilisateur;";
                
                if ($this->parameter->has("aldaflux_ids_sante.counter_call.route_name"))
                {
                    $routename=$this->parameter->get("aldaflux_ids_sante.counter_call.route_name");
                }
                else
                {
                    $routename='';
                }

                if ($routename)
                {
                    $route="http://".$this->parameter->get("aldaflux_ids_sante.proxy.ip");
                    $route.=$this->router->generate($routename); 
                    $route= urlencode($route);
                    $CheckPasswordOut->CheckPasswordUserInfo.="CounterCall=client:".$route.";";
                }
                else
                {
                    $CheckPasswordOut->CheckPasswordUserInfo.="CounterCall=mail:".$user->getEmail().";";
                }

                $this->logger->info("CheckPasswordUserInfo : ".$CheckPasswordOut->CheckPasswordUserInfo);

                
                
                $this->logger->info("Mot de passe OK");
            }
            else
            {
                $CheckPasswordOut->IsValid = false;
                $CheckPasswordOut->CheckPasswordUserInfo = "DenialReason=".self::DENIAL_REASON.";";
                $this->logger->warning("Mot de passe  {userIdentifier}  non concordant", ['userIdentifier'=>$userIdentifier]);
            }
        }
        else 
        {
            $this->logger->warning("User {userIdentifier} non trouvé dans la base", ['userIdentifier'=>$userIdentifier]);
            $CheckPasswordOut->IsValid = false;
            $CheckPasswordOut->CheckPasswordUserInfo = "DenialReason=".self::DENIAL_REASON.";";
        }

        return $CheckPasswordOut;
    }
 
}
 