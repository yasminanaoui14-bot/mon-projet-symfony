<?php

namespace App\Controller;

use App\Entity\Contact;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ContactController extends AbstractController
{
    #[Route('/contact', name: 'app_contact')]
    public function contact(Request $request, EntityManagerInterface $entityManager): Response
    {
        $erreur = null;

        if ($request->isMethod('POST')) {
            $nom = trim((string) $request->request->get('nom'));
            $email = trim((string) $request->request->get('email'));
            $message = trim((string) $request->request->get('message'));

            if (!$this->isCsrfTokenValid('contact', (string) $request->request->get('_token'))) {
                $erreur = 'Formulaire expiré ou invalide. Veuillez réessayer.';
            } elseif ($nom === '' || mb_strlen($nom) > 100) {
                $erreur = 'Veuillez saisir un nom (100 caractères maximum).';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
                $erreur = 'Veuillez saisir une adresse e-mail valide.';
            } elseif (mb_strlen($message) < 10 || mb_strlen($message) > 5000) {
                $erreur = 'Le message doit contenir entre 10 et 5000 caractères.';
            } else {
                $contact = (new Contact())
                    ->setNom($nom)
                    ->setEmail($email)
                    ->setMessage($message);

                $entityManager->persist($contact);
                $entityManager->flush();

                return $this->redirectToRoute('app_contact', ['envoye' => 1]);
            }
        }

        return $this->render('home/contact.html.twig', [
            'success' => $request->query->has('envoye'),
            'erreur' => $erreur,
        ]);
    }
}