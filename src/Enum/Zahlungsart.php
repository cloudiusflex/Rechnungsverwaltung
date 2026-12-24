<?php

namespace App\Enum;

enum Zahlungsart: string
{
    case Ueberweisung = 'ueberweisung';
    case Lastschrift = 'lastschrift';
    case Karte = 'karte';
    case Bar = 'bar';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Ueberweisung => 'Überweisung',
            self::Lastschrift => 'Lastschrift',
            self::Karte => 'Karte',
            self::Bar => 'Bar',
        };
    }
}
