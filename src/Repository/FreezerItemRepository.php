<?php

namespace App\Repository;

use App\Entity\FreezerItem;
use App\Entity\House;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FreezerItem>
 */
class FreezerItemRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FreezerItem::class);
    }

    /**
     * Descriptions the house already froze, most recent first: suggestions for a new item.
     *
     * @return list<string>
     */
    public function findPastDescriptions(House $house, int $limit = 30): array
    {
        $rows = $this->createQueryBuilder('i')
            ->select('i.description, MAX(i.dateCreation) AS HIDDEN lastUse')
            ->join('i.rack', 'r')
            ->join('r.freezer', 'f')
            ->where('f.house = :house')
            ->setParameter('house', $house)
            ->groupBy('i.description')
            ->orderBy('lastUse', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult();

        return array_values($rows);
    }
}
