<?php

namespace App\Service;

use App\Entity\Commande;
use App\Repository\CommandeRepository;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Collection;

/**
 * Statistiques de commandes stockées dans MongoDB (base NoSQL).
 * MySQL reste la source de vérité : MongoDB sert aux calculs d'agrégation du rapport.
 */
class StatistiquesCommandes
{
    private const STATUTS_EXCLUS = ['Annulée', 'Refusée'];

    private ?Collection $collection = null;

    public function __construct(private readonly CommandeRepository $commandeRepository)
    {
    }

    /**
     * Crée ou met à jour le document statistique d'une commande.
     */
    public function enregistrer(Commande $commande): void
    {
        try {
            $this->collection()->replaceOne(
                ['commande_id' => $commande->getId()],
                $this->versDocument($commande),
                ['upsert' => true]
            );
        } catch (\Throwable $e) {
            // Les statistiques ne doivent jamais empêcher une commande d'aboutir.
        }
    }

    /**
     * Reconstruit toutes les statistiques à partir de la base MySQL.
     */
    public function synchroniserTout(): int
    {
        $documents = array_map(
            fn (Commande $commande) => $this->versDocument($commande),
            $this->commandeRepository->findAll()
        );

        $collection = $this->collection();
        $collection->deleteMany([]);

        if ($documents !== []) {
            $collection->insertMany($documents);
        }

        return count($documents);
    }

    public function estVide(): bool
    {
        return $this->collection()->countDocuments() === 0;
    }

    /**
     * Agrégation MongoDB : nombre de commandes et chiffre d'affaires par menu.
     *
     * @return array<int, array{menu: string, nombre_commandes: int, chiffre_affaires: float}>
     */
    public function statistiquesParMenu(string $menu, string $dateDebut, string $dateFin): array
    {
        $filtre = ['statut' => ['$nin' => self::STATUTS_EXCLUS]];

        if ($menu !== '') {
            $filtre['menu'] = $menu;
        }

        $dates = [];
        if ($dateDebut !== '') {
            $dates['$gte'] = $dateDebut;
        }
        if ($dateFin !== '') {
            $dates['$lte'] = $dateFin;
        }
        if ($dates !== []) {
            $filtre['date_prestation'] = $dates;
        }

        $resultats = $this->collection()->aggregate([
            ['$match' => $filtre],
            ['$group' => [
                '_id' => '$menu',
                'nombre_commandes' => ['$sum' => 1],
                'chiffre_affaires' => ['$sum' => '$prix_total'],
            ]],
            ['$sort' => ['nombre_commandes' => -1]],
        ]);

        $statistiques = [];
        foreach ($resultats as $ligne) {
            $statistiques[] = [
                'menu' => (string) $ligne['_id'],
                'nombre_commandes' => (int) $ligne['nombre_commandes'],
                'chiffre_affaires' => (float) $ligne['chiffre_affaires'],
            ];
        }

        return $statistiques;
    }

    private function versDocument(Commande $commande): array
    {
        $menu = $commande->getMenu();
        $prix = (float) $commande->getPrixTotal();

        if ($prix <= 0 && $menu !== null) {
            // Anciennes commandes enregistrées sans prix total : on le recalcule.
            $prix = (float) $menu->getPrix() * (int) $commande->getNombrePersonnes();
        }

        return [
            'commande_id' => $commande->getId(),
            'menu' => $menu?->getTitre() ?? 'Menu supprimé',
            'date_prestation' => $commande->getDatePrestation()?->format('Y-m-d'),
            'nombre_personnes' => $commande->getNombrePersonnes(),
            'prix_total' => $prix,
            'statut' => $commande->getStatut(),
            'mis_a_jour_le' => new UTCDateTime(),
        ];
    }

    private function collection(): Collection
    {
        if ($this->collection === null) {
            $client = new Client($_ENV['MONGODB_URI'], [
                'serverSelectionTimeoutMS' => 3000,
                'connectTimeoutMS' => 3000,
            ]);

            $this->collection = $client
                ->selectDatabase('vite_gourmand')
                ->selectCollection($_ENV['MONGODB_STATS_COLLECTION'] ?? 'statistiques_commandes');
        }

        return $this->collection;
    }
}