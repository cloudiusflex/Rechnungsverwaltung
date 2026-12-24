<?php

namespace App\Tests\Unit;

use App\Entity\Antrag;
use App\Entity\Rechnung;
use App\Entity\Kostentraeger;
use App\Entity\Verzicht;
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
        $alle = [$a->kostentraeger, $b->kostentraeger];
        self::assertFalse($r->istEndgueltig($alle), 'Die zweite Erklärung fehlt noch.');

        $b->erklaerungsdatum = new \DateTimeImmutable('2026-04-01');
        $b->getPositionen()[0]->erstattungsbetrag = 0;
        self::assertSame(Antragsphase::Abgelehnt, $b->getPhase());
        self::assertTrue($r->istEndgueltig($alle));
        self::assertEquals(new \DateTimeImmutable('2026-04-01'), $r->getStichtag());

        $a->eingangsdatum = new \DateTimeImmutable('2026-03-10');
        self::assertSame(Antragsphase::ErstattungEingegangen, $a->getPhase());
        self::assertSame(5000, $r->getEingegangen());

        $u = new Jahresuebersicht(2026, [$r], $alle);
        self::assertSame(5000, $u->endgueltig());
        self::assertSame(0, $u->vorlaeufig());
        self::assertSame(['Beihilfe' => ['rechnungen' => 1, 'bewilligt' => 5000, 'eingegangen' => 5000]], $u->jeKostentraeger());
    }

    public function testEndgueltigErstWennJederZustaendigeKostentraegerEntschiedenHat(): void
    {
        $r = $this->rechnung(10000);
        $this->zahle($r, 10000);
        $a = $this->antrag($r);
        $pkv = new Kostentraeger();
        $pkv->bezeichnung = 'PKV';
        $alle = [$a->kostentraeger, $pkv];
        $stand = static fn () => (new Jahresuebersicht(2026, [$r], $alle))->stand($r);
        self::assertStringContainsString('nicht eingereicht bei PKV', $stand());

        $a->datum = new \DateTimeImmutable('2026-02-01');
        $a->erklaerungsdatum = new \DateTimeImmutable('2026-03-01');
        $a->getPositionen()[0]->erstattungsbetrag = 5000;
        self::assertFalse($r->istEndgueltig($alle));

        $pkv->zustaendigAb = new \DateTimeImmutable('2026-01-16');
        self::assertTrue($r->istEndgueltig($alle), 'Die Rechnung ist älter als die Zuständigkeit.');
        $pkv->zustaendigAb = new \DateTimeImmutable('2026-01-15');
        self::assertFalse($r->istEndgueltig($alle));

        $v = new Verzicht($r, $pkv);
        $v->grund = 'unter Selbstbehalt';
        $r->getVerzichte()->add($v);
        self::assertTrue($r->istEndgueltig($alle));
        self::assertSame('Endgültig', $stand(), 'Der Verzicht hat kein Datum.');
        $u = new Jahresuebersicht(2026, [$r], $alle);
        self::assertSame('Beihilfe: 50,00 € bewilligt am 01.03.2026; PKV: nicht eingereicht, unter Selbstbehalt', $u->entscheidungen($r));

        $a->erklaerungsdatum = $a->datum = null;
        self::assertFalse($r->istEndgueltig($alle), 'Ein Entwurf ist noch nicht entschieden.');
        self::assertSame('Vorläufig, Antrag ist noch Entwurf', $stand());
    }

    public function testNurVerzichtIstEndgueltigOhneDatumUndOhneEntscheidungBleibtEsOffen(): void
    {
        $r = $this->rechnung(1000);
        $this->zahle($r, 1000, '2025-12-30');
        self::assertTrue($r->istInAnderemJahrBezahlt());
        self::assertFalse($r->istEndgueltig([]));
        $k = new Kostentraeger();
        $r->getVerzichte()->add(new Verzicht($r, $k));
        self::assertTrue($r->istEndgueltig([$k]));
        self::assertSame('Endgültig', (new Jahresuebersicht(2026, [$r], [$k]))->stand($r));
    }

    public function testOhneZustaendigenKostentraegerIstNichtsAbzuwarten(): void
    {
        $r = $this->rechnung(1000);
        $this->zahle($r, 1000);
        $k = new Kostentraeger();
        self::assertFalse($r->istEndgueltig([$k]));
        $k->zustaendigAb = new \DateTimeImmutable('2026-06-01');
        self::assertTrue($r->istEndgueltig([$k]));
    }

    public function testStichtagIstDieLetzteNoetigeZahlungWennSieNachDerErklaerungKommt(): void
    {
        $r = $this->rechnung(10000);
        $this->zahle($r, 6000, '2026-02-01');
        $a = $this->antrag($r);
        $a->datum = $a->erklaerungsdatum = new \DateTimeImmutable('2026-05-01');
        $a->getPositionen()[0]->erstattungsbetrag = 5000;
        $this->zahle($r, 4000, '2026-08-15');
        self::assertSame('Endgültig seit 15.08.2026', (new Jahresuebersicht(2026, [$r], [$a->kostentraeger]))->stand($r));
    }

    public function testNichtUebernommenWirdJeRechnungGerechnet(): void
    {
        $a = $this->antrag($this->rechnung(10000));
        $a->setRechnungen([...$a->getRechnungen(), $this->rechnung(10000)]);
        $a->erklaerungsdatum = new \DateTimeImmutable('2026-05-01');
        $a->getPositionen()[0]->erstattungsbetrag = 13000;
        $a->getPositionen()[1]->erstattungsbetrag = 5000;
        self::assertSame(5000, $a->getNichtUebernommen());
    }

    public function testUeberzahlungZaehltNichtAlsRestbetrag(): void
    {
        $r = $this->rechnung(10000);
        $this->zahle($r, 12000);
        self::assertSame(10000, $r->getRestbetrag());
        $this->antrag($r)->getPositionen()[0]->erstattungsbetrag = 10000;
        self::assertSame(0, $r->getRestbetrag());
    }

    public function testCsvEntschaerftFormeln(): void
    {
        $r = $this->rechnung(123456);
        $r->zahlungsempfaenger->name = '=1+1';
        $this->zahle($r, 123456);
        $csv = (new Jahresuebersicht(2026, [$r], []))->csv();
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

    private function zahle(Rechnung $r, int $betrag, string $datum = '2026-01-20'): void
    {
        $z = new Zahlung($r);
        $z->betrag = $betrag;
        $z->datum = new \DateTimeImmutable($datum);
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
