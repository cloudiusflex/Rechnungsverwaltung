<?php

namespace App\Tests\Unit;

use App\Entity\Antrag;
use App\Entity\Rechnung;
use App\Entity\Kostentraeger;
use App\Entity\Zahlung;
use App\Entity\Zahlungsempfaenger;
use App\Enum\Antragsphase;
use App\Enum\Zahlungsstatus;
use App\Service\Jahresuebersicht;
use PHPUnit\Framework\TestCase;

final class ErstattungTest extends TestCase
{
    public function testZahlungsabgleich(): void
    {
        $r = $this->rechnung(10000);
        self::assertSame(Zahlungsstatus::Offen, $r->getZahlungsstatus());
        $this->zahle($r, 4000);
        self::assertSame(Zahlungsstatus::Teilbezahlt, $r->getZahlungsstatus());
        self::assertSame(6000, $r->getNochZuZahlen());
        $this->zahle($r, 6000);
        self::assertSame(Zahlungsstatus::Bezahlt, $r->getZahlungsstatus());
        $this->zahle($r, 1);
        self::assertSame(Zahlungsstatus::Ueberzahlt, $r->getZahlungsstatus());
    }

    public function testPhasenUndRestbetragBeiZweiKostentraegern(): void
    {
        $r = $this->rechnung(10000);
        $this->zahle($r, 10000);
        $a = $this->antrag($r);
        self::assertSame(Antragsphase::Entwurf, $a->getPhase());
        self::assertFalse($r->hatLaufendenAntrag());

        $a->datum = new \DateTimeImmutable('2026-02-01');
        self::assertSame(Antragsphase::Eingereicht, $a->getPhase());
        self::assertNull($a->getNichtUebernommen());

        $b = $this->antrag($r);
        $b->datum = new \DateTimeImmutable('2026-02-01');

        $a->erklaerungsdatum = new \DateTimeImmutable('2026-03-01');
        $a->getPositionen()[0]->erstattungsbetrag = 5000;
        self::assertSame(Antragsphase::ErklaerungErhalten, $a->getPhase());
        self::assertSame(5000, $a->getNichtUebernommen());
        self::assertSame(5000, $r->getRestbetrag());
        self::assertNull($r->getStichtag(), 'Die zweite Erklärung fehlt noch.');

        $b->erklaerungsdatum = new \DateTimeImmutable('2026-04-01');
        $b->getPositionen()[0]->erstattungsbetrag = 0;
        self::assertSame(Antragsphase::Abgelehnt, $b->getPhase());
        self::assertEquals(new \DateTimeImmutable('2026-04-01'), $r->getStichtag());

        $a->eingangsdatum = new \DateTimeImmutable('2026-03-10');
        self::assertSame(Antragsphase::ErstattungEingegangen, $a->getPhase());
        self::assertSame(5000, $r->getEingegangen());

        $u = new Jahresuebersicht(2026, [$r]);
        self::assertSame(5000, $u->endgueltig());
        self::assertSame(0, $u->vorlaeufig());
        self::assertSame(['Beihilfe' => ['rechnungen' => 1, 'bewilligt' => 5000, 'eingegangen' => 5000]], $u->jeKostentraeger());
    }

    public function testCsvEntschaerftFormeln(): void
    {
        $r = $this->rechnung(123456);
        $r->zahlungsempfaenger->name = '=1+1';
        $this->zahle($r, 123456);
        $csv = (new Jahresuebersicht(2026, [$r]))->csv();
        self::assertStringContainsString("'=1+1", $csv);
        self::assertStringContainsString(';1234,56;', $csv);
    }

    private function rechnung(int $betrag): Rechnung
    {
        $r = new Rechnung();
        $r->zahlungsempfaenger = new Zahlungsempfaenger();
        $r->zahlungsempfaenger->name = 'Praxis';
        $r->rechnungsnummer = '1';
        $r->rechnungsdatum = $r->faelligkeit = new \DateTimeImmutable('2026-01-15');
        $r->betrag = $betrag;

        return $r;
    }

    private function zahle(Rechnung $r, int $betrag): void
    {
        $z = new Zahlung($r);
        $z->betrag = $betrag;
        $r->getZahlungen()->add($z);
    }

    private function antrag(Rechnung $r): Antrag
    {
        $a = new Antrag();
        $a->kostentraeger = new Kostentraeger();
        $a->kostentraeger->bezeichnung = 'Beihilfe';
        $a->setRechnungen([$r]);
        $r->getPositionen()->add($a->getPositionen()[0]);

        return $a;
    }
}
