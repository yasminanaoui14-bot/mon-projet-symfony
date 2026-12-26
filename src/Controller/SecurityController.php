<?php

namespace App\Controller;

use App\Repository\UtilisateurRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function login(Request $request, UtilisateurRepository $utilisateurRepository): Response
    {
        $erreur = null;

                if ($request->isMethod('POST') && !$this->isCsrfTokenValid('login', (string) $request->request->get('_token'))) {
            $erreur = 'Formulaire expiré ou invalide. Veuillez réessayer.';
        } elseif ($request->isMethod('POST')) {
            
            $email = trim((string) $request->request->get('email'));
            $motDePasse = (string) $request->request->get('mot_de_passe');

            $utilisateur = $utilisateurRepository->findOneByEmail($email);

            if ($utilisateur && password_verify($motDePasse, $utilisateur->getMotDePasse())) {
                if ($utilisateur->getRole() === 'ROLE_DESACTIVE') {
                    $erreur = 'Ce compte a été désactivé.';
                } else {
                    $session = $request->getSession();
                    $session->migrate(true);
                    $session->set('user_id', $utilisateur->getId());
                    $session->set('nom', $utilisateur->getNom());
                    $session->set('role', $utilisateur->getRole());

                    return $this->redirectToRoute('app_home');
                }
            } else {
                $erreur = 'Email ou mot de passe incorrect.';
            }
        }

        return $this->render('home/login.html.twig', [
            'erreur' => $erreur,
        ]);
    }

    #[Route('/logout', name: 'app_logout')]
    public function logout(Request $request): Response
    {
        $request->getSession()->clear();

        return $this->redirectToRoute('app_home');
    }
}