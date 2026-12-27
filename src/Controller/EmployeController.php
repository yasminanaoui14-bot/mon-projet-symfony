<?php

namespace App\Controller;

use App\Entity\Commande;
use App\Repository\CommandeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;

class EmployeController extends AbstractController
{
    private const STATUTS = [
        'En attente',
        'Acceptée',
        'Refusée',
        'En préparation',
        'En cours de livraison',
        'Livrée',
        'En attente du retour de matériel',
        'Terminée',
        'Annulée',
    ];

    private const MODES_CONTACT = ['Appel téléphonique', 'SMS', 'Email'];

    #[Route('/employe', name: 'app_employe')]
    public function index(
        Request $request,
        CommandeRepository $commandeRepository,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): Response {
        $role = $request->getSession()->get('role');
        if (!in_array($role, ['ROLE_EMPLOYE', 'ROLE_ADMIN'], true)) {
            return $this->redirectToRoute('app_login');
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('employe', (string) $request->request->get('_token'))) {
                $this->addFlash('error', 'Formulaire expiré ou invalide. Veuillez réessayer.');

                return $this->redirectToRoute('app_employe');
            }

            $action = (string) $request->request->get('action');

            if ($action === 'commande') {
                $this->changerStatut($request, $commandeRepository, $entityManager, $mailer);
            } elseif ($action === 'annuler') {
                $this->annulerCommande($request, $commandeRepository, $entityManager, $mailer);
            } elseif ($action === 'avis') {
                $this->modererAvis($request);
            }

            return $this->redirectToRoute('app_employe');
        }

        $clientRecherche = trim((string) $request->query->get('client', ''));
        $statutRecherche = trim((string) $request->query->get('statut', ''));

        [$avis, $erreurAvis] = $this->listerAvis();

        return $this->render('home/employe.html.twig', [
            'commandes' => $commandeRepository->rechercher($clientRecherche, $statutRecherche),
            'avis' => $avis,
            'erreurAvis' => $erreurAvis,
            'statuts' => self::STATUTS,
            'modesContact' => self::MODES_CONTACT,
            'clientRecherche' => $clientRecherche,
            'statutRecherche' => $statutRecherche,
        ]);
    }

    private function changerStatut(
        Request $request,
        CommandeRepository $commandeRepository,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): void {
        $commande = $commandeRepository->find((int) $request->request->get('commande_id'));
        $statut = (string) $request->request->get('statut');

        // L'annulation passe par son propre formulaire (motif obligatoire)
        if (!$commande || !in_array($statut, self::STATUTS, true) || $statut === 'Annulée') {
            $this->addFlash('error', 'Changement de statut impossible.');

            return;
        }

        $commande->setStatut($statut);
        $entityManager->flush();

        if ($statut === 'Acceptée') {
            $this->envoyerEmail($mailer, $commande, 'Votre commande a été acceptée', 'emails/commande_validee.html.twig');
        } elseif ($statut === 'Refusée') {
            $this->envoyerEmail($mailer, $commande, 'Votre commande n’a pas pu être acceptée', 'emails/commande_refusee.html.twig');
        }

        $this->addFlash('success', 'Statut de la commande #' . $commande->getId() . ' mis à jour.');
    }

    private function annulerCommande(
        Request $request,
        CommandeRepository $commandeRepository,
        EntityManagerInterface $entityManager,
        MailerInterface $mailer
    ): void {
        $commande = $commandeRepository->find((int) $request->request->get('commande_id'));
        $motif = trim((string) $request->request->get('motif_annulation'));
        $mode = (string) $request->request->get('mode_contact');

        if (!$commande || in_array($commande->getStatut(), ['Annulée', 'Terminée'], true)) {
            $this->addFlash('error', 'Cette commande ne peut pas être annulée.');

            return;
        }

        // Règle métier : le client doit avoir été contacté, et le motif est obligatoire
        if (!in_array($mode, self::MODES_CONTACT, true) || $motif === '') {
            $this->addFlash('error', 'Le mode de contact et le motif d\'annulation sont obligatoires.');

            return;
        }

        $commande->setStatut('Annulée');
        $entityManager->flush();

        $this->envoyerEmail($mailer, $commande, 'Votre commande a été annulée', 'emails/commande_refusee.html.twig', $motif);
        $this->addFlash('success', 'La commande #' . $commande->getId() . ' a été annulée.');
    }

    private function modererAvis(Request $request): void
    {
        $avisId = (string) $request->request->get('avis_id');
        $decision = (string) $request->request->get('decision');

        if (!in_array($decision, ['Validé', 'Refusé'], true) || !preg_match('/^[a-f0-9]{24}$/i', $avisId)) {
            $this->addFlash('error', 'Décision invalide.');

            return;
        }

        try {
            $mongoClient = new \MongoDB\Client($_ENV['MONGODB_URI']);
            $mongoClient
                ->selectDatabase('vite_gourmand')
                ->selectCollection('avis')
                ->updateOne(
                    ['_id' => new \MongoDB\BSON\ObjectId($avisId)],
                    ['$set' => ['statut' => $decision]]
                );

            $this->addFlash('success', 'Avis mis à jour : ' . $decision . '.');
        } catch (\Throwable $e) {
            $this->addFlash('error', 'Impossible de mettre à jour l\'avis pour le moment.');
        }
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: bool}
     */
    private function listerAvis(): array
    {
        $avis = [];

        try {
            $mongoClient = new \MongoDB\Client($_ENV['MONGODB_URI']);
            $documents = $mongoClient
                ->selectDatabase('vite_gourmand')
                ->selectCollection('avis')
                ->find([], ['sort' => ['date_creation' => -1]]);

            foreach ($documents as $document) {
                $avis[] = [
                    'id' => (string) $document['_id'],
                    'client' => $document['client'] ?? '',
                    'note' => $document['note'] ?? '',
                    'commentaire' => $document['commentaire'] ?? '',
                    'statut' => $document['statut'] ?? 'En attente',
                ];
            }
        } catch (\Throwable $e) {
            return [[], true];
        }

        return [$avis, false];
    }

    private function envoyerEmail(
        MailerInterface $mailer,
        Commande $commande,
        string $sujet,
        string $gabarit,
        ?string $motif = null
    ): void {
        try {
            $email = (new Email())
                ->from('noreply@vitegourmand.fr')
                ->to($commande->getEmailClient())
                ->subject($sujet)
                ->html(
                    $this->renderView($gabarit, [
                        'nom' => $commande->getNomClient(),
                        'date' => $commande->getDatePrestation()?->format('d/m/Y'),
                        'heure' => $commande->getHeurePrestation()?->format('H:i'),
                        'personnes' => $commande->getNombrePersonnes(),
                        'motif' => $motif,
                    ])
                );

            $mailer->send($email);
        } catch (\Throwable $e) {
            // Le statut est déjà enregistré : un échec d'envoi ne l'annule pas.
        }
    }
}