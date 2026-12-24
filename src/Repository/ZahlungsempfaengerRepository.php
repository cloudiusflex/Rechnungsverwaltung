<?php

namespace App\Repository;

use App\Entity\Zahlungsempfaenger;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Zahlungsempfaenger> */
class ZahlungsempfaengerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Zahlungsempfaenger::class);
    }

    public function findeNachName(string $name): ?Zahlungsempfaenger
    {
        return $this->createQueryBuilder('e')->where('LOWER(e.name) = LOWER(:name)')->setParameter('name', $name)
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }
}
