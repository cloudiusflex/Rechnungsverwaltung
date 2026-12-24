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

    /**
     * Für die Prüfung auf Dubletten, ohne Groß- und Kleinschreibung zu unterscheiden.
     *
     * @param array{bezeichnung: string} $kriterien
     *
     * @return list<Kostentraeger>
     */
    public function findeGleiche(array $kriterien): array
    {
        // Die genau gleiche Schreibweise zuerst, sonst ließe sich ein altes Paar wie "PKV" und "pkv" nicht mehr bearbeiten.
        return $this->findBy($kriterien) ?: $this->createQueryBuilder('k')->where('LOWER(k.bezeichnung) = LOWER(:wert)')->setParameter('wert', $kriterien['bezeichnung'])
            ->getQuery()->getResult();
    }

    /** @return list<Kostentraeger> */
    public function findeAlle(): array
    {
        return $this->findBy([], ['bezeichnung' => 'ASC']);
    }
}
