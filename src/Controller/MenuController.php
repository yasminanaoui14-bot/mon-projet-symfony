<?php

namespace App\Controller;

use App\Repository\MenuRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class MenuController extends AbstractController
{
    #[Route('/menus', name: 'app_menus')]
    public function index(Request $request, MenuRepository $menuRepository): Response
    {
        $regime = trim((string) $request->query->get('regime', ''));
        $personnes = (int) $request->query->get('personnes', 0);
        $theme = trim((string) $request->query->get('theme', ''));
        $prix = trim((string) $request->query->get('prix', ''));

        $menus = $menuRepository->findByFilters($regime, $personnes, $theme, $prix);

        return $this->render('home/menus.html.twig', [
            'menus' => $menus,
            'regimeSelectionne' => $regime,
            'personnesSelectionnees' => $personnes,
            'themeSelectionne' => $theme,
            'prixSelectionne' => $prix,
        ]);
    }
}