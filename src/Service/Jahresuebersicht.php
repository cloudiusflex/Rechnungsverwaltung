<?php

namespace App\Service;

use App\Entity\Kostentraeger;
use App\Entity\Rechnung;
use App\Entity\Zahlung;
use App\Enum\Antragsphase;
use App\Enum\Zahlungsstatus;

/** Nicht erstattete Restbeträge aller Rechnungen eines Kalenderjahrs. */
final class Jahresuebersicht
{
    /** @var list<Rechnung> Rechnungen mit Restbetrag, älteste Fälligkeit zuerst */
    public readonly array $mitRest;

    /**
     * @param list<Rechnung>      $rechnungen    alle Rechnungen des Jahrs
     * @param list<Kostentraeger> $kostentraeger alle Kostenträger, deren Entscheidung abgewartet wird
     */
    public function __construct(public readonly int $jahr, public readonly array $rechnungen, private readonly array $kostentraeger)
    {
        $mitRest = array_filter($rechnungen, static fn (Rechnung $r) => $r->getRestbetrag() > 0);
        usort($mitRest, static fn (Rechnung $a, Rechnung $b) => [$a->faelligkeit, $a->getId()] <=> [$b->faelligkeit, $b->getId()]);
        $this->mitRest = $mitRest;
    }

    public function istAbgeschlossen(): bool
    {
        return $this->jahr < (int) date('Y');
    }

    /** @return array{betrag: int, bezahlt: int, bewilligt: int, eingegangen: int, rest: int} */
    public function summen(bool $nurMitRest = false): array
    {
        $summen = ['betrag' => 0, 'bezahlt' => 0, 'bewilligt' => 0, 'eingegangen' => 0, 'rest' => 0];
        foreach ($nurMitRest ? $this->mitRest : $this->rechnungen as $r) {
            $summen['betrag'] += $r->betrag;
            $summen['bezahlt'] += $r->getBezahlt();
            $summen['bewilligt'] += $r->getBewilligt();
            $summen['eingegangen'] += $r->getEingegangen();
            $summen['rest'] += $r->getRestbetrag();
        }

        return $summen;
    }

    /** @return array<string, array{rechnungen: int, bewilligt: int, eingegangen: int}> je Kostenträger, nach Namen sortiert */
    public function jeKostentraeger(): array
    {
        $summen = [];
        foreach ($this->rechnungen as $r) {
            $gezaehlt = [];
            foreach ($r->getPositionen() as $p) {
                $antrag = $p->getAntrag();
                if (Antragsphase::Entwurf === $antrag->getPhase()) {
                    continue;
                }
                $name = $antrag->kostentraeger->bezeichnung;
                $summen[$name] ??= ['rechnungen' => 0, 'bewilligt' => 0, 'eingegangen' => 0];
                // Erneut eingereichte Rechnungen nur einmal zählen.
                $summen[$name]['rechnungen'] += isset($gezaehlt[$name]) ? 0 : 1;
                $gezaehlt[$name] = true;
                $summen[$name]['bewilligt'] += (int) $p->erstattungsbetrag;
                $summen[$name]['eingegangen'] += null !== $antrag->eingangsdatum ? (int) $p->erstattungsbetrag : 0;
            }
        }
        ksort($summen);

        return $summen;
    }

    public function anzahlNichtBezahlt(): int
    {
        return \count(array_filter($this->rechnungen, static fn (Rechnung $r) => \in_array($r->getZahlungsstatus(), [Zahlungsstatus::Offen, Zahlungsstatus::Teilbezahlt], true)));
    }

    /** Teil der Restbeträge, der sich nach den vorliegenden Erklärungen nicht mehr ändert. */
    public function endgueltig(): int
    {
        return array_sum(array_map(fn (Rechnung $r) => $r->istEndgueltig($this->kostentraeger) ? $r->getRestbetrag() : 0, $this->mitRest));
    }

    public function vorlaeufig(): int
    {
        return $this->summen()['rest'] - $this->endgueltig();
    }

    public function anzahlLaufend(): int
    {
        return \count(array_filter($this->rechnungen, static fn (Rechnung $r) => $r->hatLaufendenAntrag()));
    }

    public function anzahlAnderesJahr(): int
    {
        return \count(array_filter($this->rechnungen, static fn (Rechnung $r) => $r->istInAnderemJahrBezahlt()));
    }

    public function stand(Rechnung $r): string
    {
        $namen = static fn (array $liste) => implode(', ', array_map(static fn (Kostentraeger $k) => $k->bezeichnung, $liste));

        return match (true) {
            $r->istEndgueltig($this->kostentraeger) => 'Endgültig'.($r->getStichtag() ? ' seit '.$r->getStichtag()->format('d.m.Y') : ''),
            $r->hatLaufendenAntrag() => 'Vorläufig, Erklärung fehlt',
            $r->getNochZuZahlen() > 0 => 'Vorläufig, nicht voll bezahlt',
            [] !== $offen = $r->nichtEingereichtBei($this->kostentraeger) => 'Vorläufig, nicht eingereicht bei '.$namen($offen),
            !$r->getPositionen()->isEmpty() => 'Vorläufig, Antrag ist noch Entwurf',
            default => 'Vorläufig, nicht eingereicht',
        };
    }

    /** Wann und wie bezahlt wurde. */
    public function zahlungsweg(Rechnung $r): string
    {
        return implode('; ', $r->getZahlungen()->map(static fn (Zahlung $z) => \sprintf(
            '%s %s € (%s)', $z->datum->format('d.m.Y'), Betrag::schreiben($z->betrag), $z->zahlungsart->bezeichnung(),
        ))->toArray());
    }

    /** Was jeder Kostenträger entschieden hat, samt Bearbeitungsnummer und Grund. */
    public function entscheidungen(Rechnung $r): string
    {
        $teile = [];
        foreach ($r->getPositionen() as $p) {
            $antrag = $p->getAntrag();
            $teile[] = $antrag->kostentraeger->bezeichnung
                .($antrag->bearbeitungsnummer ? " ({$antrag->bearbeitungsnummer})" : '').': '
                .match ($p->erstattungsbetrag) {
                    null => $antrag->getPhase()->bezeichnung(),
                    0 => 'abgewiesen',
                    default => Betrag::schreiben($p->erstattungsbetrag).' € bewilligt',
                }
                .($p->bemerkung ? ", {$p->bemerkung}" : '');
        }
        foreach ($r->getVerzichte() as $v) {
            $teile[] = $v->getKostentraeger()->bezeichnung.': nicht eingereicht'.($v->grund ? ", {$v->grund}" : '');
        }

        return implode('; ', $teile);
    }

    public function csv(): string
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\u{FEFF}"); // damit Excel die Umlaute erkennt
        $zeile = static fn (array $z) => fputcsv($h, array_map(self::csvFeld(...), $z), ';', '"', '');
        $zeile(['Fälligkeit', 'Zahlungsempfänger', 'Belegart', 'Rechnungsnummer', 'Rechnungsdatum', 'Rechnungsbetrag', 'Gezahlt', 'Bewilligt', 'Eingegangen', 'Restbetrag', 'Stand', 'Zahlungen', 'In anderem Jahr bezahlt', 'Entscheidungen', 'Datei']);
        $geld = static fn (int $c) => Betrag::schreiben($c, false);
        foreach ($this->mitRest as $r) {
            $zeile([
                $r->faelligkeit->format('d.m.Y'), $r->zahlungsempfaenger->name, $r->belegart->bezeichnung(), $r->rechnungsnummer ?? '', $r->rechnungsdatum->format('d.m.Y'),
                $geld($r->betrag), $geld($r->getBezahlt()), $geld($r->getBewilligt()), $geld($r->getEingegangen()), $geld($r->getRestbetrag()),
                $this->stand($r), $this->zahlungsweg($r), $r->istInAnderemJahrBezahlt() ? 'ja' : '', $this->entscheidungen($r), $r->dateipfad ?? '',
            ]);
        }
        $s = $this->summen(true);
        $zeile(['Summe', '', '', '', '', $geld($s['betrag']), $geld($s['bezahlt']), $geld($s['bewilligt']), $geld($s['eingegangen']), $geld($s['rest']), '', '', '', '', '']);
        rewind($h);

        return stream_get_contents($h);
    }

    /** Verhindert, dass Excel eingegebenen Text als Formel ausführt. */
    private static function csvFeld(string $wert): string
    {
        return preg_match('/^[=+\-@\t\r]/', $wert) ? "'".$wert : $wert;
    }
}
