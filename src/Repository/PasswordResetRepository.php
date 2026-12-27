<?php

namespace App\Repository;

use App\Entity\PasswordReset;
use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PasswordReset>
 */
class PasswordResetRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PasswordReset::class);
    }

    public function findOneByTokenHash(string $tokenHash): ?PasswordReset
    {
        return $this->findOneBy(['token' => $tokenHash]);
    }

    /**
     * Supprime les anciennes demandes d'un utilisateur avant d'en créer une nouvelle.
     */
    public function supprimerPourUtilisateur(Utilisateur $utilisateur): void
    {
        $this->createQueryBuilder('r')
            ->delete()
            ->where('r.utilisateur = :utilisateur')
            ->setParameter('utilisateur', $utilisateur)
            ->getQuery()
            ->execute();
    }
}