<?php

namespace App\Enum;

enum Antragsphase: string
{
    case Entwurf = 'entwurf';
    case Eingereicht = 'eingereicht';
    /** Erklärung liegt vor, die Erstattung ist noch nicht eingegangen (Zahlung offen). */
    case ErklaerungErhalten = 'erklaerung';
    /** Erstattung ist auf dem Empfängerkonto (gezahlt). */
    case ErstattungEingegangen = 'eingegangen';
    /** Erklärung liegt vor, es wird aber nichts erstattet. */
    case Abgelehnt = 'abgelehnt';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Entwurf => 'Entwurf',
            self::Eingereicht => 'Eingereicht',
            self::ErklaerungErhalten => 'Erklärung erhalten',
            self::ErstattungEingegangen => 'Erstattung eingegangen',
            self::Abgelehnt => 'Abgelehnt',
        };
    }
}
