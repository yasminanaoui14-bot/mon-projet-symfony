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

class AdminController extends AbstractController
{
    #[Route('/admin', name: 'app_admin')]
    public function index(
        Request $request,
        UtilisateurRepository $utilisateurRepository,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): Response {
        if ($request->getSession()->get('role') !== 'ROLE_ADMIN') {
            return $this->redirectToRoute('app_login');
        }

        $message = null;
        $error = null;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin', (string) $request->request->get('_token'))) {
                $error = 'Formulaire expiré ou invalide. Veuillez réessayer.';
            } else {
                $action = (string) $request->request->get('action');

                if ($action === 'creer_employe') {
                    $emailEmploye = trim((string) $request->request->get('email'));
                    $motDePasse = (string) $request->request->get('mot_de_passe');

                    if (!filter_var($emailEmploye, FILTER_VALIDATE_EMAIL)) {
                        $error = 'Veuillez saisir une adresse e-mail valide.';
                    } elseif (strlen($motDePasse) < 10) {
                        $error = 'Le mot de passe doit contenir au moins 10 caractères.';
                    } elseif ($utilisateurRepository->findOneByEmail($emailEmploye)) {
                        $error = 'Cette adresse e-mail est déjà utilisée.';
                    } else {
                        $employe = (new Utilisateur())
                            ->setNom('Employé')
                            ->setPrenom('Nouveau')
                            ->setEmail($emailEmploye)
                            ->setMotDePasse(password_hash($motDePasse, PASSWORD_DEFAULT))
                            ->setRole('ROLE_EMPLOYE');

                        $entityManager->persist($employe);
                        $entityManager->flush();

                        try {
                            $email = (new Email())
                                ->from('noreply@vitegourmand.fr')
                                ->to($emailEmploye)
                                ->subject('Création de votre compte employé')
                                ->html(
                                    $this->renderView('emails/compte_employe.html.twig', [
                                        'emailEmploye' => $emailEmploye,
                                    ])
                                );

                            $mailer->send($email);
                        } catch (\Throwable $e) {
                            // Le compte est créé : un échec d'envoi d'e-mail ne l'annule pas.
                        }

                        $message = 'Le compte employé a été créé avec succès.';
                    }
                } elseif ($action === 'desactiver_employe') {
                    $employe = $utilisateurRepository->find((int) $request->request->get('employe_id'));

                    // Seuls les comptes employés peuvent être désactivés (jamais un client ni un admin)
                    if ($employe && $employe->getRole() === 'ROLE_EMPLOYE') {
                        $employe->setRole('ROLE_DESACTIVE');
                        $entityManager->flush();
                    }

                    return $this->redirectToRoute('app_admin');
                }
            }
        }

        return $this->render('home/admin.html.twig', [
            'employes' => $utilisateurRepository->findEmployes(),
            'message' => $message,
            'error' => $error,
        ]);
    }
}