<?php

namespace App\Controller;

use App\Repository\MenuRepository;
use App\Service\StatistiquesCommandes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class RapportController extends AbstractController
{
    #[Route('/rapport', name: 'app_rapport')]
    public function rapport(
        Request $request,
        StatistiquesCommandes $statistiquesCommandes,
        MenuRepository $menuRepository
    ): Response {
        if ($request->getSession()->get('role') !== 'ROLE_ADMIN') {
            return $this->redirectToRoute('app_login');
        }

        // Bouton « Resynchroniser » : reconstruit les statistiques depuis MySQL
        if ($request->isMethod('POST')) {
            if ($this->isCsrfTokenValid('rapport', (string) $request->request->get('_token'))) {
                try {
                    $nombre = $statistiquesCommandes->synchroniserTout();
                    $this->addFlash('success', $nombre . ' commande(s) synchronisée(s) vers MongoDB.');
                } catch (\Throwable $e) {
                    $this->addFlash('error', 'Synchronisation impossible pour le moment.');
                }
            }

            return $this->redirectToRoute('app_rapport');
        }

        $menu = trim((string) $request->query->get('menu', ''));
        $dateDebut = trim((string) $request->query->get('date_debut', ''));
        $dateFin = trim((string) $request->query->get('date_fin', ''));

        $menus = array_map(
            fn ($m) => ['titre' => $m->getTitre()],
            $menuRepository->findBy([], ['titre' => 'ASC'])
        );

        $statistiques = [];
        $erreur = null;

        try {
            // Première utilisation : on remplit MongoDB à partir de MySQL
            if ($statistiquesCommandes->estVide()) {
                $statistiquesCommandes->synchroniserTout();
            }

            $statistiques = $statistiquesCommandes->statistiquesParMenu($menu, $dateDebut, $dateFin);

            // Les menus sans aucune commande apparaissent aussi, avec 0
            $dejaPresents = array_column($statistiques, 'menu');
            foreach ($menus as $ligneMenu) {
                if (($menu === '' || $menu === $ligneMenu['titre']) && !in_array($ligneMenu['titre'], $dejaPresents, true)) {
                    $statistiques[] = [
                        'menu' => $ligneMenu['titre'],
                        'nombre_commandes' => 0,
                        'chiffre_affaires' => 0.0,
                    ];
                }
            }

            usort($statistiques, fn ($a, $b) => $b['nombre_commandes'] <=> $a['nombre_commandes']);
        } catch (\Throwable $e) {
            $erreur = 'Les statistiques sont momentanément indisponibles.';
        }

        $totalCommandes = 0;
        $chiffreAffaires = 0.0;
        $menuPlusCommande = 'Aucune donnée';

        foreach ($statistiques as $index => $statistique) {
            $totalCommandes += $statistique['nombre_commandes'];
            $chiffreAffaires += $statistique['chiffre_affaires'];

            if ($index === 0 && $statistique['nombre_commandes'] > 0) {
                $menuPlusCommande = $statistique['menu'];
            }
        }

        return $this->render('home/rapport.html.twig', [
            'statistiques' => $statistiques,
            'totalCommandes' => $totalCommandes,
            'chiffreAffaires' => $chiffreAffaires,
            'menuPlusCommande' => $menuPlusCommande,
            'panierMoyen' => $totalCommandes > 0 ? $chiffreAffaires / $totalCommandes : 0,
            'menus' => $menus,
            'menuSelectionne' => $menu,
            'dateDebut' => $dateDebut,
            'dateFin' => $dateFin,
            'erreur' => $erreur,
        ]);
    }
}