<?php

namespace App\Repository;

use App\Entity\Utilisateur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Utilisateur>
 */
class UtilisateurRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Utilisateur::class);
    }

    public function findOneByEmail(string $email): ?Utilisateur
    {
        return $this->findOneBy(['email' => $email]);
    }


    /**
     * Les comptes employés, actifs ou désactivés, du plus récent au plus ancien.
     *
     * @return Utilisateur[]
     */
    public function findEmployes(): array
    {
        return $this->createQueryBuilder('u')
            ->where('u.role IN (:roles)')
            ->setParameter('roles', ['ROLE_EMPLOYE', 'ROLE_DESACTIVE'])
            ->orderBy('u.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

}