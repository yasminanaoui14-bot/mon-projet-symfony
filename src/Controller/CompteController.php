<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\CommandeRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class CompteController extends AbstractController
{
    #[Route('/mon-compte', name: 'app_mon_compte')]
    public function index(
        Request $request,
        UtilisateurRepository $utilisateurRepository,
        CommandeRepository $commandeRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $userId = $request->getSession()->get('user_id');
        $utilisateur = $userId ? $utilisateurRepository->find($userId) : null;

        if (!$utilisateur) {
            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
                        if (!$this->isCsrfTokenValid('mon_compte', (string) $request->request->get('_token'))) {
                return $this->redirectToRoute('app_mon_compte');
            }
            $action = (string) $request->request->get('action');
            $commande = $commandeRepository->find((int) $request->request->get('commande_id'));

            // Sécurité : la commande doit appartenir à l'utilisateur connecté
            if ($commande && $commande->getUtilisateur()?->getId() === $utilisateur->getId()) {
                if ($action === 'annuler' && $commande->getStatut() === 'En attente') {
                    $commande->setStatut('Annulée');
                    $entityManager->flush();
                }

                if ($action === 'avis' && $commande->getStatut() === 'Terminée') {
                    $this->enregistrerAvis($request, $utilisateur);
                }
            }

            return $this->redirectToRoute('app_mon_compte');
        }

        return $this->render('home/mon_compte.html.twig', [
            'commandes' => $commandeRepository->findByUtilisateur($utilisateur),
        ]);
    }

    private function enregistrerAvis(Request $request, Utilisateur $utilisateur): void
    {
        $note = (int) $request->request->get('note');
        $commentaire = trim((string) $request->request->get('commentaire'));

        if ($note < 1 || $note > 5 || $commentaire === '') {
            return;
        }

        $mongoClient = new \MongoDB\Client($_ENV['MONGODB_URI']);

        $mongoClient
            ->selectDatabase('vite_gourmand')
            ->selectCollection('avis')
            ->insertOne([
                'client' => $utilisateur->getPrenom() . ' ' . mb_substr((string) $utilisateur->getNom(), 0, 1) . '.',
                'note' => $note,
                'commentaire' => $commentaire,
                'statut' => 'En attente',
                'date_creation' => new \MongoDB\BSON\UTCDateTime(),
            ]);
    }
}