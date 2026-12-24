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

    /**
     * Für die Prüfung auf Dubletten, ohne Groß- und Kleinschreibung zu unterscheiden.
     *
     * @param array{name: string} $kriterien
     *
     * @return list<Zahlungsempfaenger>
     */
    public function findeGleiche(array $kriterien): array
    {
        // Die genau gleiche Schreibweise zuerst, sonst ließe sich ein altes Paar wie "PKV" und "pkv" nicht mehr bearbeiten.
        return $this->findBy($kriterien) ?: $this->createQueryBuilder('e')->where('LOWER(e.name) = LOWER(:wert)')->setParameter('wert', $kriterien['name'])
            ->getQuery()->getResult();
    }

    public function findeNachName(string $name): ?Zahlungsempfaenger
    {
        return $this->createQueryBuilder('e')->where('LOWER(e.name) = LOWER(:name)')->setParameter('name', $name)
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }
}
