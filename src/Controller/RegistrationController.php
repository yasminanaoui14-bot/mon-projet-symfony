<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UtilisateurRepository $utilisateurRepository,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): Response {
        $erreur = null;

                if ($request->isMethod('POST') && !$this->isCsrfTokenValid('register', (string) $request->request->get('_token'))) {
            $erreur = 'Formulaire expiré ou invalide. Veuillez réessayer.';
        } elseif ($request->isMethod('POST')) {
            
            $nom = trim((string) $request->request->get('nom'));
            $prenom = trim((string) $request->request->get('prenom'));
            $email = trim((string) $request->request->get('email'));
            $motDePasse = (string) $request->request->get('mot_de_passe');

            if ($nom === '' || $prenom === '') {
                $erreur = 'Le nom et le prénom sont obligatoires.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreur = 'Veuillez saisir une adresse e-mail valide.';
            } elseif (strlen($motDePasse) < 10) {
                $erreur = 'Le mot de passe doit contenir au moins 10 caractères.';
            } elseif ($utilisateurRepository->findOneByEmail($email)) {
                $erreur = 'Cette adresse e-mail est déjà utilisée.';
            } else {
                $utilisateur = (new Utilisateur())
                    ->setNom($nom)
                    ->setPrenom($prenom)
                    ->setEmail($email)
                    ->setMotDePasse(password_hash($motDePasse, PASSWORD_DEFAULT))
                    ->setRole('ROLE_USER');

                $entityManager->persist($utilisateur);
                $entityManager->flush();

                $message = (new Email())
                    ->from('noreply@vitegourmand.fr')
                    ->to($email)
                    ->subject('Bienvenue chez Vite & Gourmand !')
                    ->html(
                        $this->renderView('emails/bienvenue.html.twig', [
                            'prenom' => $prenom,
                        ])
                    );

                $mailer->send($message);

                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('home/register.html.twig', [
            'success' => false,
            'error' => $erreur,
        ]);
    }
}