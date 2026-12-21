<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Controller;

use Aldaflux\AldafluxIdsSanteBundle\Utils\CheckPasswordIn;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

    
#[Route(path: '/ids/test', methods: 'GET')]
class IdsTestController extends AbstractController
{
    
    private LoggerInterface $logger;
    private string $prefixe;

    public function __construct(
            ParameterBagInterface $parameter,
            private UrlGeneratorInterface $router,
            LoggerInterface $idsLogger,
            private HttpClientInterface $client,
            )
    {
        $this->prefixe=(string) $parameter->get("aldaflux_ids_sante.prefixe");
        $this->logger=$idsLogger;
    }
 

     #[Route(path: '/checkpassword', name: 'ids_checkpassword_test', methods: ['GET','POST'],  condition: "env('APP_ENV')=='dev'")]
     public function testCheckpasswordAction(Request $request) : Response
     {
         $this->logger->info('ids_checkpassword_test : testCheckpasswordAction');
         
          $form = $this->createFormBuilder()
                 ->add('login', TextType::class, array('required' => false))
                 ->add('password', PasswordType::class)
                 ->add('Test', SubmitType::class)
                 ->getForm();
          
           $form->handleRequest($request);
            if ($form->isSubmitted() && $form->isValid()) 
            {

                    $login=$this->prefixe.$form->get('login')->getData();
                    $password=$form->get('password')->getData();

                    $checkPasswordIn = new CheckPasswordIn();
                    
                    $checkPasswordIn->OrganizationalUnit = "test";
                    $checkPasswordIn->Authentifier=$login;
                    $checkPasswordIn->Password=$password;
                    
                    
                    $route=$this->router->generate( "ids_checkpassword_validate", [], UrlGeneratorInterface::ABSOLUTE_URL);
                    $rawResponse = $this->client->request('POST',$route, ['json'=>$checkPasswordIn]);
                    
                    $response=json_decode($rawResponse->getContent());
                    
                    $statusCode = $rawResponse->getStatusCode();
                
                    if ($statusCode<>200) 
                    {
                          $this->logger->critical('erreur REST : ', ['route'=>$route]);
                          $this->addFlash("danger","Une erreur s'est produite : "); 
                    }
                    else
                    {
                        if ($response->IsValid)
                        {
                            $this->logger->info("Authentification réussie");
                            $this->addFlash("success","Authentification réussie"); 
                        }
                        else
                        {
                            $this->addFlash("danger","Authentification echouée : ".$response->CheckPasswordUserInfo); 
                            $this->logger->info("Authentification échouée");
                            return $this->redirectToRoute('ids_checkpassword_test');
                        }
                    }   

                 
                    return($this->render('@AldafluxIdsSante/testlogin.html.twig', ['reponse'=>$response, 'form'=>$form]));
            }

 
        return($this->render('@AldafluxIdsSante/testlogin.html.twig', ['form'=>$form]));
     }
     
       
}