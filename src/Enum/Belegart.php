<?php

namespace App\Enum;

enum Belegart: string
{
    case Rechnung = 'rechnung';
    case Rezept = 'rezept';
    case Taxi = 'taxi';
    case Sonstiges = 'sonstiges';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Rechnung => 'Rechnung',
            self::Rezept => 'Rezept',
            self::Taxi => 'Taxibeleg',
            self::Sonstiges => 'Sonstiger Beleg',
        };
    }
}
