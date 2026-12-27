<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use PDO;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class HomeController extends AbstractController
{
    private function getPDO(): PDO
{
    return new PDO(
        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $_ENV['DB_HOST'],
            $_ENV['DB_PORT'] ?? '19370',
            $_ENV['DB_NAME']
        ),
        $_ENV['DB_USER'],
        $_ENV['DB_PASSWORD'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}

   #[Route('/', name: 'app_home')]
public function index(): Response

{
$mongoClient = new \MongoDB\Client($_ENV['MONGODB_URI']);

$collection = $mongoClient
    ->selectDatabase('vite_gourmand')
    ->selectCollection('avis');

$avis = [];

$documents = $collection->find(
    ['statut' => 'Validé'],
    ['sort' => ['date_création' => -1]]
);

foreach ($documents as $document) {
    $avis[] = [
        'id' => (string) $document['_id'],
        'client' => $document['client'] ?? '',
        'note' => $document['note'] ?? '',
        'commentaire' => $document['commentaire'] ?? '',
        'statut' => $document['statut'] ?? '',
    ];
}
    return $this->render('home/index.html.twig', [
        'avis' => $avis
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


#[Route('/rapport', name: 'app_rapport')]
public function rapport(Request $request): Response
{
    if ($request->getSession()->get('role') !== 'ROLE_ADMIN') {
        return $this->redirectToRoute('app_login');
    }

    $pdo = $this->getPDO();

    $menu = trim((string) $request->query->get('menu', ''));
    $dateDebut = trim((string) $request->query->get('date_debut', ''));
    $dateFin = trim((string) $request->query->get('date_fin', ''));

    $sql = "
        SELECT
            m.titre AS menu,
            COUNT(c.id) AS nombre_commandes,
            COALESCE(SUM(m.prix * c.nombre_personnes), 0) AS chiffre_affaires
        FROM menu m
        LEFT JOIN commande c ON c.menu_id = m.id
        WHERE 1 = 1
    ";

    $parametres = [];

    if ($menu !== '') {
        $sql .= " AND m.titre = :menu";
        $parametres['menu'] = $menu;
    }

    if ($dateDebut !== '') {
        $sql .= " AND c.date_prestation >= :date_debut";
        $parametres['date_debut'] = $dateDebut;
    }

    if ($dateFin !== '') {
        $sql .= " AND c.date_prestation <= :date_fin";
        $parametres['date_fin'] = $dateFin;
    }

    $sql .= " GROUP BY m.id, m.titre ORDER BY nombre_commandes DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($parametres);

    $statistiques = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalCommandes = 0;
    $chiffreAffaires = 0;
    $menuPlusCommande = 'Aucune donnée';

    foreach ($statistiques as $index => $statistique) {
        $totalCommandes += (int) $statistique['nombre_commandes'];
        $chiffreAffaires += (float) $statistique['chiffre_affaires'];

        if ($index === 0 && (int) $statistique['nombre_commandes'] > 0) {
            $menuPlusCommande = $statistique['menu'];
        }
    }

    $panierMoyen = $totalCommandes > 0
        ? $chiffreAffaires / $totalCommandes
        : 0;

    $menus = $pdo
        ->query("SELECT titre FROM menu ORDER BY titre ASC")
        ->fetchAll(PDO::FETCH_ASSOC);

    return $this->render('home/rapport.html.twig', [
        'statistiques' => $statistiques,
        'totalCommandes' => $totalCommandes,
        'chiffreAffaires' => $chiffreAffaires,
        'menuPlusCommande' => $menuPlusCommande,
        'panierMoyen' => $panierMoyen,
        'menus' => $menus,
        'menuSelectionne' => $menu,
        'dateDebut' => $dateDebut,
        'dateFin' => $dateFin,
    ]);
}

#[Route('/menu-vegetarien', name: 'app_menu_vegetarien')]
public function menuVegetarien(): Response
{
    return $this->render('home/menu_vegetarien.html.twig');
}

#[Route('/admin', name: 'app_admin')]
public function admin(
    Request $request,
    MailerInterface $mailer
): Response

{
    if ($request->getSession()->get('role') !== 'ROLE_ADMIN') {
        return $this->redirectToRoute('app_login');
    }

    $pdo = $this->getPDO();

    $message = null;
    $error = null;

    if ($request->isMethod('POST')) {
        $action = (string) $request->request->get('action');

        if ($action === 'creer_employe') {
            $emailEmploye = trim((string) $request->request->get('email'));
            $motDePasse = (string) $request->request->get('mot_de_passe');

            if (!filter_var($emailEmploye, FILTER_VALIDATE_EMAIL)) {
                $error = 'Veuillez saisir une adresse e-mail valide.';
            } elseif (strlen($motDePasse) < 10) {
                $error = 'Le mot de passe doit contenir au moins 10 caractères.';
            } else 
            {
                $verification = $pdo->prepare(
                    'SELECT id FROM utilisateur WHERE email = :email'
                );

                $verification->execute([
                    'email' => $emailEmploye,
                ]);

                if ($verification->fetch()) {
                    $error = 'Cette adresse e-mail est déjà utilisée.';
                } else 
                {
                    $stmt = $pdo->prepare("
                        INSERT INTO utilisateur
                            (nom, prenom, email, mot_de_passe, role)
                        VALUES
                            (:nom, :prenom, :email, :mot_de_passe, :role)
                    ");

                    $stmt->execute([
                        'nom' => 'Employé',
                        'prenom' => 'Nouveau',
                        'email' => $emailEmploye,
                        'mot_de_passe' => password_hash(
                            $motDePasse,
                            PASSWORD_DEFAULT
                        ),
                        'role' => 'ROLE_EMPLOYE',
                    ]);

                    $email = (new Email())
                        ->from('noreply@vitegourmand.fr')
                        ->to($emailEmploye)
                        ->subject('Création de votre compte employé')
                        ->html(
                            $this->renderView(
                                'emails/compte_employe.html.twig',
                                [
                                    'emailEmploye' => $emailEmploye,
                                ]
                            )
                        );

                    $mailer->send($email);

                    $message = 'Le compte employé a été créé avec succès.';
                }
            }
        }
                    if ($action === 'desactiver_employe') {
            $employeId = (int) $request->request->get('employe_id');

            $stmtDesactivation = $pdo->prepare("
                UPDATE utilisateur
                SET role = 'ROLE_DESACTIVE'
                WHERE id = :id
                AND role = 'ROLE_EMPLOYE'
            ");

            $stmtDesactivation->execute([
                'id' => $employeId,
            ]);

            return $this->redirectToRoute('app_admin');
        }
    }

    $stmtEmployes = $pdo->query("
        SELECT id, nom, prenom, email, role
        FROM utilisateur
        WHERE role IN ('ROLE_EMPLOYE', 'ROLE_DESACTIVE')
        ORDER BY id DESC
    ");

    $employes = $stmtEmployes->fetchAll(PDO::FETCH_ASSOC);

    return $this->render('home/admin.html.twig', [
        'employes' => $employes,
        'message' => $message,
        'error' => $error,
    ]);
}

#[Route('/logout', name: 'app_logout')]
public function logout(Request $request): Response
{
    $request->getSession()->clear();

    return $this->redirectToRoute('app_home');
}


#[Route('/reset-password/{token}', name: 'app_reset_password')]
public function resetPassword(
    string $token,
    Request $request
): Response {
    
    $pdo = $this->getPDO();

    $stmt = $pdo->prepare(
        'SELECT pr.id, pr.utilisateur_id, pr.expires_at, pr.utilise
         FROM password_reset pr
         WHERE pr.token = :token'
    );

    $stmt->execute([
        'token' => $token
    ]);

    $reset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$reset ||
        $reset['utilise'] == 1 ||
        strtotime($reset['expires_at']) < time()
    ) {
        return $this->render('home/reset_password.html.twig', [
            'error' => 'Ce lien est invalide ou a expiré.',
            'success' => null
        ]);
    }

    $error = null;
    $success = null;

    if ($request->isMethod('POST')) {
        $motDePasse = (string) $request->request->get('mot_de_passe');
        $confirmation = (string) $request->request->get('confirmation');

        if (strlen($motDePasse) < 10) {
            $error = 'Le mot de passe doit contenir au moins 10 caractères.';
        } elseif ($motDePasse !== $confirmation) {
            $error = 'Les deux mots de passe ne correspondent pas.';
        } else {
            $motDePasseHash = password_hash($motDePasse, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare(
                'UPDATE utilisateur
                 SET mot_de_passe = :mot_de_passe
                 WHERE id = :id'
            );

            $stmt->execute([
                'mot_de_passe' => $motDePasseHash,
                'id' => $reset['utilisateur_id']
            ]);

            $stmt = $pdo->prepare(
                'UPDATE password_reset
                 SET utilise = 1
                 WHERE id = :id'
            );

            $stmt->execute([
                'id' => $reset['id']
            ]);

            $success = 'Votre mot de passe a été modifié avec succès.';
        }
    }

    return $this->render('home/reset_password.html.twig', [
        'error' => $error,
        'success' => $success
    ]);
}

}
