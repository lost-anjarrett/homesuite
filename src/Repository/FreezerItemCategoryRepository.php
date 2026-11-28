<?php

namespace App\Repository;

use App\Entity\FreezerItemCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method FreezerItemCategory|null find($id, $lockMode = null, $lockVersion = null)
 * @method FreezerItemCategory|null findOneBy(array $criteria, array $orderBy = null)
 * @method FreezerItemCategory[]    findAll()
 * @method FreezerItemCategory[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class FreezerItemCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FreezerItemCategory::class);
    }
}
