<?php

namespace App\Controller;

use App\Entity\PasswordReset;
use App\Repository\PasswordResetRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class PasswordResetController extends AbstractController
{
    #[Route('/mot-de-passe-oublie', name: 'app_forgot_password')]
    public function forgotPassword(
        Request $request,
        UtilisateurRepository $utilisateurRepository,
        PasswordResetRepository $passwordResetRepository,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): Response {
        $message = null;
        $error = null;

        if ($request->isMethod('POST')) {
            $email = trim((string) $request->request->get('email'));

            if (!$this->isCsrfTokenValid('forgot_password', (string) $request->request->get('_token'))) {
                $error = 'Formulaire expiré ou invalide. Veuillez réessayer.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Veuillez saisir une adresse e-mail valide.';
            } else {
                // Même message que l'adresse existe ou non (on ne révèle pas les comptes existants)
                $message = 'Si cette adresse existe, un lien de réinitialisation a été envoyé.';

                $utilisateur = $utilisateurRepository->findOneByEmail($email);

                if ($utilisateur) {
                    $passwordResetRepository->supprimerPourUtilisateur($utilisateur);

                    // Le jeton envoyé par e-mail n'est jamais stocké : seule son empreinte l'est
                    $token = bin2hex(random_bytes(32));
                    $reset = new PasswordReset(
                        $utilisateur,
                        hash('sha256', $token),
                        new \DateTime('+1 hour')
                    );

                    $entityManager->persist($reset);
                    $entityManager->flush();

                    $lien = $this->generateUrl(
                        'app_reset_password',
                        ['token' => $token],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    );

                    try {
                        $mail = (new Email())
                            ->from('noreply@vitegourmand.fr')
                            ->to($utilisateur->getEmail())
                            ->subject('Réinitialisation de votre mot de passe')
                            ->html(
                                $this->renderView('emails/reset_password.html.twig', [
                                    'lien' => $lien,
                                ])
                            );

                        $mailer->send($mail);
                    } catch (\Throwable $e) {
                        // Échec d'envoi : on garde le même message pour ne rien révéler
                    }
                }
            }
        }

        return $this->render('home/forgot_password.html.twig', [
            'message' => $message,
            'error' => $error,
        ]);
    }

    #[Route('/reset-password/{token}', name: 'app_reset_password')]
    public function resetPassword(
        string $token,
        Request $request,
        PasswordResetRepository $passwordResetRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $reset = $passwordResetRepository->findOneByTokenHash(hash('sha256', $token));

        if (!$reset || $reset->isUtilise() || $reset->getExpiresAt() < new \DateTime()) {
            return $this->render('home/reset_password.html.twig', [
                'error' => 'Ce lien est invalide ou a expiré.',
                'success' => null,
            ]);
        }

        $error = null;
        $success = null;

        if ($request->isMethod('POST')) {
            $motDePasse = (string) $request->request->get('mot_de_passe');
            $confirmation = (string) $request->request->get('confirmation');

            if (!$this->isCsrfTokenValid('reset_password', (string) $request->request->get('_token'))) {
                $error = 'Formulaire expiré ou invalide. Veuillez réessayer.';
            } elseif (strlen($motDePasse) < 10) {
                $error = 'Le mot de passe doit contenir au moins 10 caractères.';
            } elseif ($motDePasse !== $confirmation) {
                $error = 'Les deux mots de passe ne correspondent pas.';
            } else {
                $reset->getUtilisateur()->setMotDePasse(password_hash($motDePasse, PASSWORD_DEFAULT));
                $reset->setUtilise(true);
                $entityManager->flush();

                $success = 'Votre mot de passe a été modifié avec succès.';
            }
        }

        return $this->render('home/reset_password.html.twig', [
            'error' => $error,
            'success' => $success,
        ]);
    }
}