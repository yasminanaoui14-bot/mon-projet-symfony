<?php

namespace App\Repository;

use App\Entity\Menu;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Menu>
 */
class MenuRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Menu::class);
    }

    /**
     * Recherche les menus selon les filtres choisis par le visiteur.
     *
     * @return Menu[]
     */
    public function findByFilters(string $regime, int $personnes, string $theme, string $prix): array
    {
        $qb = $this->createQueryBuilder('m');

        if ($regime === 'vegetarien') {
            $qb->andWhere('LOWER(m.titre) LIKE :regime')
               ->setParameter('regime', '%végétarien%');
        }

        if ($personnes > 0) {
            $qb->andWhere('m.nombrePersonnesMin <= :personnes')
               ->setParameter('personnes', $personnes);
        }

        if ($theme !== '') {
            $qb->andWhere('LOWER(m.titre) LIKE :theme OR LOWER(m.theme) LIKE :theme')
               ->setParameter('theme', '%' . mb_strtolower($theme) . '%');
        }

        if ($prix === 'moins_100') {
            $qb->andWhere('m.prix < 100');
        } elseif ($prix === '100_200') {
            $qb->andWhere('m.prix BETWEEN 100 AND 200');
        } elseif ($prix === 'plus_200') {
            $qb->andWhere('m.prix > 200');
        }

        return $qb->orderBy('m.id', 'ASC')->getQuery()->getResult();
    }
}