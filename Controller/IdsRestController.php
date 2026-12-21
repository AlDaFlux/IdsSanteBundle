<?php

namespace Aldaflux\AldafluxIdsSanteBundle\Controller;

use Aldaflux\AldafluxIdsSanteBundle\Service\CheckPasswordService;
use Aldaflux\AldafluxIdsSanteBundle\Utils\CheckPasswordIn;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

    
#[Route(path: '/ids/rest')]
class IdsRestController extends AbstractController
{
    public function __construct(
            private CheckPasswordService $checkpasswordService,
            )
    {
    }

 
    
    #[Route('/auth/login', methods: ['POST'], name:'ids_checkpassword_validate')]
    public function handle(Request $request): JsonResponse 
    {
        $data = json_decode($request->getContent());
        $inputRequest = new CheckPasswordIn();
        $inputRequest->OrganizationalUnit = $data->OrganizationalUnit ?? null;
        $inputRequest->CertificationAuthority = $data->CertificationAuthority ?? null;
        $inputRequest->Authentifier = $data->Authentifier ?? null;
        $inputRequest->Password = $data->Password ?? null;
        
        $result=$this->checkpasswordService->CheckPassword($inputRequest);
        
        $response = new JsonResponse($result);
        return $response;
    }
    

    
    #[Route('/auth/send-otp/default', methods: ['POST'])]
    public function sendOtp(Request $request): JsonResponse 
    {

        $content = json_decode($request->getContent());
        
        
        error_log('send the OTP : ' . $content->otp . ' to ' . $content->authentifier);

        return new JsonResponse(true);
    }
    
     
     
  
}