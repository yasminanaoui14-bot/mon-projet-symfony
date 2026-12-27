<?php

namespace App\Repository;

use App\Entity\Commande;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Commande>
 */
class CommandeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Commande::class);
    }

    /**
     * Toutes les commandes d'un utilisateur, les plus récentes d'abord.
     *
     * @return Commande[]
     */
    public function findByUtilisateur(Utilisateur $utilisateur): array
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.menu', 'm')
            ->addSelect('m')
            ->andWhere('c.utilisateur = :utilisateur')
            ->setParameter('utilisateur', $utilisateur)
            ->orderBy('c.datePrestation', 'DESC')
            ->getQuery()
            ->getResult();
    }

    
    /**
     * Recherche des commandes par client (nom ou e-mail) et par statut.
     *
     * @return Commande[]
     */
    public function rechercher(string $client, string $statut): array
    {
        $qb = $this->createQueryBuilder('c')
            ->leftJoin('c.menu', 'm')
            ->addSelect('m');

        if ($client !== '') {
            $qb->andWhere('c.nomClient LIKE :client OR c.emailClient LIKE :client')
               ->setParameter('client', '%' . $client . '%');
        }

        if ($statut !== '') {
            $qb->andWhere('c.statut = :statut')
               ->setParameter('statut', $statut);
        }

        return $qb->orderBy('c.datePrestation', 'ASC')
            ->getQuery()
            ->getResult();
    }
}