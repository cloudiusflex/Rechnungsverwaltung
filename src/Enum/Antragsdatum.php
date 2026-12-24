<?php

namespace App\Enum;

/** Die Daten eines Antrags, nach denen sich die Übersicht filtern lässt. Der Wert ist der Feldname in Antrag. */
enum Antragsdatum: string
{
    case Eingereicht = 'datum';
    case Erklaerung = 'erklaerungsdatum';
    case Eingang = 'eingangsdatum';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Eingereicht => 'Eingereicht am',
            self::Erklaerung => 'Erklärung vom',
            self::Eingang => 'Erstattung eingegangen am',
        };
    }
}
