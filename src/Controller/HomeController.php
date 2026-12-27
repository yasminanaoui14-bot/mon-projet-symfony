<?php

namespace App\Controller;

use App\Service\AvisService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(AvisService $avisService): Response
    {
        try {
            $avis = $avisService->lister('Validé');
        } catch (\Throwable $e) {
            // Si MongoDB est indisponible, l'accueil s'affiche quand même, sans avis.
            $avis = [];
        }

        return $this->render('home/index.html.twig', [
            'avis' => $avis,
        ]);
    }

    #[Route('/menu', name: 'app_detail')]
    public function detail(): Response
    {
        return $this->render('home/detail.html.twig');
    }

    #[Route('/menu-classique', name: 'app_menu_classique')]
    public function menuClassique(): Response
    {
        return $this->render('home/menu_classique.html.twig');
    }

    #[Route('/menu-festif', name: 'app_menu_festif')]
    public function menuFestif(): Response
    {
        return $this->render('home/menu_festif.html.twig');
    }

    #[Route('/menu-vegetarien', name: 'app_menu_vegetarien')]
    public function menuVegetarien(): Response
    {
        return $this->render('home/menu_vegetarien.html.twig');
    }
}