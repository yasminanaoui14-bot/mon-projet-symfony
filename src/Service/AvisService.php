<?php

namespace App\Service;

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use MongoDB\Collection;

/**
 * Accès aux avis clients, stockés dans MongoDB (base NoSQL).
 */
class AvisService
{
    private ?Collection $collection = null;

    /**
     * Liste les avis, du plus récent au plus ancien.
     * Sans statut, renvoie tous les avis ; sinon uniquement ceux du statut demandé.
     *
     * @return array<int, array{id: string, client: string, note: mixed, commentaire: string, statut: string}>
     */
    public function lister(?string $statut = null): array
    {
        $filtre = $statut !== null ? ['statut' => $statut] : [];

        $documents = $this->collection()->find($filtre, [
            'sort' => ['date_creation' => -1],
        ]);

        $avis = [];
        foreach ($documents as $document) {
            $avis[] = [
                'id' => (string) $document['_id'],
                'client' => $document['client'] ?? '',
                'note' => $document['note'] ?? '',
                'commentaire' => $document['commentaire'] ?? '',
                'statut' => $document['statut'] ?? 'En attente',
            ];
        }

        return $avis;
    }

    /**
     * Enregistre un nouvel avis, en attente de modération.
     */
    public function ajouter(string $client, int $note, string $commentaire): void
    {
        $this->collection()->insertOne([
            'client' => $client,
            'note' => $note,
            'commentaire' => $commentaire,
            'statut' => 'En attente',
            'date_creation' => new UTCDateTime(),
        ]);
    }

    /**
     * Valide ou refuse un avis (modération par un employé).
     */
    public function changerStatut(string $id, string $statut): void
    {
        $this->collection()->updateOne(
            ['_id' => new ObjectId($id)],
            ['$set' => ['statut' => $statut]]
        );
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
                ->selectCollection($_ENV['MONGODB_AVIS_COLLECTION'] ?? 'avis');
        }

        return $this->collection;
    }
}
