<?php

namespace App\Repository;

use App\Entity\AutographSession;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AutographSession>
 *
 * @method AutographSession|null find($id, $lockMode = null, $lockVersion = null)
 * @method AutographSession|null findOneBy(array $criteria, array $orderBy = null)
 * @method AutographSession[]    findAll()
 * @method AutographSession[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class AutographSessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AutographSession::class);
    }

    public function findNextAutographSessions(string $dateNow): ?AutographSession
    {
        return $this->createQueryBuilder('a')
            ->andWhere('a.startTime > :dateNow')
            ->setParameter('dateNow', $dateNow)
            ->orderBy('a.startTime', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
