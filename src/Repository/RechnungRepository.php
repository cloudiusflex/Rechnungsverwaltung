<?php

namespace App\Repository;

use App\Entity\Antrag;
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
        $mitAntraegen = (clone $qb)->addSelect('p', 'a', 'k')->leftJoin('r.positionen', 'p')->leftJoin('p.antrag', 'a')->leftJoin('a.kostentraeger', 'k')->getQuery()->getResult();

        // Die Phase eines Antrags hängt an allen seinen Positionen. Ohne diese Abfrage lädt Doctrine sie je Antrag einzeln.
        $antraege = [];
        foreach ($mitAntraegen as $rechnung) {
            foreach ($rechnung->getPositionen() as $position) {
                $antraege[$position->getAntrag()->getId()] = true;
            }
        }
        if ($antraege) {
            $this->getEntityManager()->createQueryBuilder()->select('a', 'p')->from(Antrag::class, 'a')->leftJoin('a.positionen', 'p')
                ->where('a.id IN (:ids)')->setParameter('ids', array_keys($antraege))->getQuery()->getResult();
        }

        (clone $qb)->addSelect('v')->leftJoin('r.verzichte', 'v')->getQuery()->getResult();

        return $qb->addSelect('z', 'e')->leftJoin('r.zahlungen', 'z')->join('r.zahlungsempfaenger', 'e')->getQuery()->getResult();
    }

    /**
     * Für die Prüfung auf doppelte Rechnungsnummern. Die genau gleiche Schreibweise geht vor, sonst ließe sich ein altes
     * Paar wie "RE-1" und "re-1" nicht mehr bearbeiten. Danach ohne Groß- und Kleinschreibung zu unterscheiden. Ein gerade erst eingegebener Zahlungsempfänger hat noch keine.
     *
     * @param array{zahlungsempfaenger: Zahlungsempfaenger, rechnungsnummer: string} $kriterien
     *
     * @return list<Rechnung>
     */
    public function findeGleiche(array $kriterien): array
    {
        if (null === $kriterien['zahlungsempfaenger']->getId()) {
            return [];
        }

        return $this->findBy($kriterien) ?: $this->createQueryBuilder('r')
            ->where('r.zahlungsempfaenger = :empfaenger AND LOWER(r.rechnungsnummer) = LOWER(:nummer)')
            ->setParameter('empfaenger', $kriterien['zahlungsempfaenger'])->setParameter('nummer', $kriterien['rechnungsnummer'])
            ->getQuery()->getResult();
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
