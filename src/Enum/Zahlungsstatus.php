<?php

namespace App\Enum;

enum Zahlungsstatus: string
{
    case Offen = 'offen';
    case Teilbezahlt = 'teilbezahlt';
    case Bezahlt = 'bezahlt';
    case Ueberzahlt = 'überzahlt';
}
