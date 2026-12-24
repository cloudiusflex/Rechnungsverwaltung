<?php

namespace App\Repository;

use App\Entity\Rechnung;
use App\Entity\Zahlungsempfaenger;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Rechnung> */
class RechnungRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Rechnung::class);
    }

    /** Bestimmt das Kalenderjahr einer Rechnung. Nur hier ändern, wenn ein anderes Datum zählen soll. */
    private const JAHRESDATUM = 'faelligkeit';

    /**
     * Rechnungen samt Zahlungen und Erstattungen, optional nur die eines Kalenderjahrs.
     *
     * @return list<Rechnung>
     */
    public function findeFuerJahr(?int $jahr = null): array
    {
        $qb = $this->createQueryBuilder('r')->orderBy('r.faelligkeit', 'DESC')->addOrderBy('r.id', 'DESC');
        if (null !== $jahr) {
            $qb->where('r.'.self::JAHRESDATUM.' BETWEEN :von AND :bis')
                ->setParameter('von', \sprintf('%04d-01-01', $jahr))
                ->setParameter('bis', \sprintf('%04d-12-31', $jahr));
        }

        // Mehrere Abfragen statt einer, sonst vervielfachen sich Zahlungen mal Positionen.
        (clone $qb)->addSelect('p', 'a', 'k')->leftJoin('r.positionen', 'p')->leftJoin('p.antrag', 'a')->leftJoin('a.kostentraeger', 'k')->getQuery()->getResult();

        (clone $qb)->addSelect('v')->leftJoin('r.verzichte', 'v')->getQuery()->getResult();

        return $qb->addSelect('z', 'e')->leftJoin('r.zahlungen', 'z')->join('r.zahlungsempfaenger', 'e')->getQuery()->getResult();
    }

    /**
     * Für die Prüfung auf doppelte Rechnungsnummern. Ein gerade erst eingegebener Zahlungsempfänger hat noch keine.
     *
     * @param array{zahlungsempfaenger: Zahlungsempfaenger, rechnungsnummer: string} $kriterien
     *
     * @return list<Rechnung>
     */
    public function findeGleiche(array $kriterien): array
    {
        return null === $kriterien['zahlungsempfaenger']->getId() ? [] : $this->findBy($kriterien);
    }

    /** @return list<int> Jahre mit Rechnungen und das laufende Jahr, neueste zuerst */
    public function jahre(): array
    {
        $jahre = array_map('intval', $this->getEntityManager()->getConnection()
            ->fetchFirstColumn('SELECT DISTINCT EXTRACT(YEAR FROM '.self::JAHRESDATUM.')::int FROM rechnung'));
        $jahre[] = (int) date('Y');
        $jahre = array_values(array_unique($jahre));
        rsort($jahre);

        return $jahre;
    }

    /** @return list<string> bisher verwendete eigene Konten als Eingabevorschlag */
    public function eigeneKonten(): array
    {
        return $this->getEntityManager()->getConnection()->fetchFirstColumn(
            'SELECT kontonummer FROM zahlung WHERE kontonummer IS NOT NULL UNION SELECT empfaengerkonto FROM antrag WHERE empfaengerkonto IS NOT NULL ORDER BY 1'
        );
    }
}
