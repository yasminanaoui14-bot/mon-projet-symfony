<?php

namespace App\Controller;

use App\Entity\Commande;
use App\Repository\MenuRepository;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;

class CommandeController extends AbstractController
{
    #[Route('/commande', name: 'app_commande')]
    public function commande(
        Request $request,
        MenuRepository $menuRepository,
        UtilisateurRepository $utilisateurRepository,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): Response {
        $userId = $request->getSession()->get('user_id');
        $utilisateur = $userId ? $utilisateurRepository->find($userId) : null;

        if (!$utilisateur) {
            return $this->redirectToRoute('app_login');
        }

        $erreur = null;

                if ($request->isMethod('POST') && !$this->isCsrfTokenValid('commande', (string) $request->request->get('_token'))) {
            $erreur = 'Formulaire expiré ou invalide. Veuillez réessayer.';
        } elseif ($request->isMethod('POST')) {

        
            $menu = $menuRepository->find((int) $request->request->get('menu_id'));
            $nomClient = trim((string) $request->request->get('nom_client'));
            $emailClient = trim((string) $request->request->get('email_client'));
            $adresse = trim((string) $request->request->get('adresse'));
            $telephone = trim((string) $request->request->get('telephone'));
            $personnes = (int) $request->request->get('nombre_personnes');

            $date = \DateTime::createFromFormat('!Y-m-d', (string) $request->request->get('date_prestation'));
            $heure = \DateTime::createFromFormat('!H:i', substr((string) $request->request->get('heure_prestation'), 0, 5));

            if (!$menu) {
                $erreur = 'Veuillez choisir un menu.';
            } elseif ($nomClient === '' || $adresse === '' || $telephone === '') {
                $erreur = 'Le nom, l\'adresse et le téléphone sont obligatoires.';
            } elseif (!filter_var($emailClient, FILTER_VALIDATE_EMAIL)) {
                $erreur = 'Veuillez saisir une adresse e-mail valide.';
            } elseif (!$date || !$heure) {
                $erreur = 'La date ou l\'heure de la prestation est invalide.';
            } elseif ($date < new \DateTime('today')) {
                $erreur = 'La date de la prestation ne peut pas être dans le passé.';
            } elseif ($personnes < ($menu->getNombrePersonnesMin() ?? 1)) {
                $erreur = 'Ce menu nécessite au minimum ' . $menu->getNombrePersonnesMin() . ' personnes.';
            } else {
                                $prixTotal = (float) $menu->getPrix() * $personnes;

                // Réduction de 10 % à partir de 5 personnes (règle annoncée sur la page de commande)
                if ($personnes >= 5) {
                    $prixTotal *= 0.90;
                }

                $prixTotal = number_format($prixTotal, 2, '.', '');

                $commande = (new Commande())
                    ->setUtilisateur($utilisateur)
                    ->setMenu($menu)
                    ->setNomClient($nomClient)
                    ->setEmailClient($emailClient)
                    ->setAdresse($adresse)
                    ->setTelephone($telephone)
                    ->setDatePrestation($date)
                    ->setHeurePrestation($heure)
                    ->setNombrePersonnes($personnes)
                    ->setStatut('En attente')
                    ->setPrixTotal($prixTotal);

                $entityManager->persist($commande);
                $entityManager->flush();

                try {
                    $message = (new Email())
                        ->from('noreply@vitegourmand.fr')
                        ->to($emailClient)
                        ->subject('Confirmation de votre commande')
                        ->html(
                            $this->renderView('emails/commande.html.twig', [
                                'nom' => $nomClient,
                                'date' => $date->format('d/m/Y'),
                                'heure' => $heure->format('H:i'),
                                'personnes' => $personnes,
                            ])
                        );

                    $mailer->send($message);
                } catch (\Throwable $e) {
                    // La commande est déjà enregistrée : un échec d'envoi d'e-mail ne l'annule pas.
                }

                return $this->redirectToRoute('app_mon_compte');
            }
        }

        return $this->render('home/commande.html.twig', [
            'erreur' => $erreur,
            'menus' => $menuRepository->findBy([], ['id' => 'ASC']),
        ]);
    }
}