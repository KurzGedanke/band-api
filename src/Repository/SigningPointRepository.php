<?php

namespace App\Repository;

use App\Entity\SigningPoint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SigningPoint>
 *
 * @method SigningPoint|null find($id, $lockMode = null, $lockVersion = null)
 * @method SigningPoint|null findOneBy(array $criteria, array $orderBy = null)
 * @method SigningPoint[]    findAll()
 * @method SigningPoint[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class SigningPointRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SigningPoint::class);
    }
}
