<?php

namespace App\Repository;

use App\Entity\Kostentraeger;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Kostentraeger> */
class KostentraegerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Kostentraeger::class);
    }

    /** @return list<Kostentraeger> */
    public function findeAlle(): array
    {
        return $this->findBy([], ['bezeichnung' => 'ASC']);
    }
}
