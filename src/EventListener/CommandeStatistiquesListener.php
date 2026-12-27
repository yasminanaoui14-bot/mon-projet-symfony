<?php

namespace App\EventListener;

use App\Entity\Commande;
use App\Service\StatistiquesCommandes;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/**
 * Met à jour les statistiques MongoDB dès qu'une commande est créée ou modifiée.
 */
#[AsEntityListener(event: Events::postPersist, method: 'synchroniser', entity: Commande::class)]
#[AsEntityListener(event: Events::postUpdate, method: 'synchroniser', entity: Commande::class)]
class CommandeStatistiquesListener
{
    public function __construct(private readonly StatistiquesCommandes $statistiques)
    {
    }

    public function synchroniser(Commande $commande): void
    {
        $this->statistiques->enregistrer($commande);
    }
}