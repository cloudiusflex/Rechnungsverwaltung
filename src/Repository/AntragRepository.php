<?php

namespace App\Repository;

use App\Entity\Antrag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Antrag> */
class AntragRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Antrag::class);
    }

    /** @return list<Antrag> Entwürfe zuerst, dann nach Einreichung absteigend */
    public function findeAlle(): array
    {
        return $this->createQueryBuilder('a')
            ->addSelect('k', 'p', 'r')
            ->join('a.kostentraeger', 'k')
            ->leftJoin('a.positionen', 'p')
            ->leftJoin('p.rechnung', 'r')
            ->orderBy('a.datum', 'DESC')->addOrderBy('a.id', 'DESC')
            ->getQuery()->getResult();
    }
}
